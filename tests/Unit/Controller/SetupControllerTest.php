<?php

namespace Unit\Controller;

use OCA\Decidiq\Controller\SetupController;
use OCA\Decidiq\Service\SeedProfileService;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * ADR-042 / ADR-111 setup contract.
 *
 * The assertions here are about what the wizard can OBSERVE. A step the status
 * document never mentions resolves to `done: false` forever, and an optional
 * step that can never be marked done keeps the wizard open over every page —
 * so "the step is reported" and "a decision closes it" are the contract, not
 * incidental detail.
 *
 * Since wizard-dataset-card-load the question is one cards step again: each
 * card's Load button posts `{ dataset }` to `load-example-set`.
 */
class SetupControllerTest extends TestCase {
	private IAppConfig $appConfig;
	private LoggerInterface $logger;
	private SeedProfileService $seedProfiles;
	private IRequest $request;
	private SetupController $controller;

	protected function setUp(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->seedProfiles = $this->createMock(SeedProfileService::class);
		$this->request = $this->createMock(IRequest::class);

		$this->controller = new SetupController(
			$this->request,
			$this->appConfig,
			$this->logger,
			$this->seedProfiles
		);
	}

	public function testStatusReportsEveryManifestStepId(): void {
		$this->appConfig->method('getValueString')->willReturn('');
		$this->seedProfiles->method('listChoices')->willReturn([]);

		$data = $this->controller->status()->getData();

		// Absence is the defect this guards: a step the wizard is never told
		// about stays open and reopens the wizard. Read from the manifest.
		$manifest = json_decode((string)file_get_contents(__DIR__ . '/../../../src/manifest.json'), true);
		$declared = array_column($manifest['setup']['steps'], 'id');
		$reported = array_keys($data['steps']);
		sort($declared);
		sort($reported);
		$this->assertSame($declared, $reported);
		$this->assertSame('load-example-set', array_column($manifest['setup']['steps'], null, 'id')['example-set']['loadAction'] ?? null);
		$this->assertFalse($data['steps']['example-set']['done']);
		// This app declares no REQUIRED step, so setup must never gate the app.
		$this->assertTrue($data['completed']);
		$this->assertSame(1, $data['version']);
	}

	public function testStatusOffersTheSetsTheAppShips(): void {
		// 🔴 THE STATUS DOCUMENT IS THE OPTION LIST NOW. The manifest names
		// `optionsSource: profiles` and declares no options of its own, so a set
		// missing from this response is a set nobody can pick.
		$this->appConfig->method('getValueString')->willReturn('');
		$this->seedProfiles->method('listChoices')->willReturn([
			['id' => 'none', 'label' => 'None', 'description' => 'Nothing.', 'objectCount' => 0, 'icon' => 'CloseCircleOutline'],
			['id' => 'municipality', 'label' => 'Municipality', 'description' => 'A council.', 'objectCount' => 199, 'icon' => 'Domain'],
		]);

		$data = $this->controller->status()->getData();

		$this->assertSame(['none', 'municipality'], array_column($data['profiles'], 'id'));
		// The card renders these three, so an entry without them is a blank card.
		$this->assertSame('A council.', $data['profiles'][1]['description']);
		$this->assertSame(199, $data['profiles'][1]['objectCount']);
		$this->assertSame('Domain', $data['profiles'][1]['icon']);
	}

	public function testChoosingNoneClosesTheStepWithoutRunningAnything(): void {
		// 🔴 THE POINT OF THIS TEST. "None" is an ANSWER, not the absence of
		// one. If picking it left the load step outstanding, the wizard would
		// reopen over every page for an operator who has already said no.
		$this->appConfig->method('getValueString')
			->willReturnCallback(static fn (string $app, string $key): string
				=> ($key === 'example_profile' ? 'none' : ''));
		$this->seedProfiles->method('listChoices')->willReturn([]);

		$data = $this->controller->status()->getData();

		$this->assertTrue($data['steps']['example-set']['done']);
		$this->assertArrayNotHasKey('load-example-set', $data['steps']);
	}

	public function testTheChoiceIsPersisted(): void {
		$this->request->method('getParam')->willReturn('municipality');
		$this->seedProfiles->method('isKnown')->with('municipality')->willReturn(true);

		$this->appConfig->expects($this->once())
			->method('setValueString')
			->with('decidiq', 'example_profile', 'municipality');

		$data = $this->controller->saveConfig()->getData();

		$this->assertTrue($data['success']);
		$this->assertSame('municipality', $data['config']['example_profile']);
	}

	/**
	 * Without a posted choice nothing is written and the answer is an empty success.
	 *
	 * @return void
	 */
	public function testNoChoiceWritesNothing(): void {
		$this->appConfig->expects($this->never())->method('setValueString');

		$response = $this->controllerPosting([])->saveConfig();

		$this->assertSame(['success' => true, 'config' => []], $response->getData());
	}

	public function testSeveralSetsArePersistedAsAList(): void {
		// The choice step is `multiple`, so the browser posts an array. Stored
		// comma-separated rather than as JSON so `occ config:app:get` stays
		// readable.
		$this->request->method('getParam')->willReturn(['municipality', 'works-council']);
		$this->seedProfiles->method('isKnown')->willReturn(true);

		$this->appConfig->expects($this->once())
			->method('setValueString')
			->with('decidiq', 'example_profile', 'municipality,works-council');

		$data = $this->controller->saveConfig()->getData();

		$this->assertTrue($data['success']);
		$this->assertSame('municipality,works-council', $data['config']['example_profile']);
	}

	public function testOneBadSetRejectsTheWholePickRatherThanStoringTheRest(): void {
		// Storing the good half would import something the operator did not
		// confirm, and would report success for a pick that was refused.
		$this->request->method('getParam')->willReturn(['municipality', 'atlantis']);
		$this->seedProfiles->method('isKnown')
			->willReturnCallback(static fn (string $id): bool => $id === 'municipality');

		$this->appConfig->expects($this->never())->method('setValueString');

		$response = $this->controller->saveConfig();

		$this->assertSame(400, $response->getStatus());
		$this->assertStringContainsString('atlantis', $response->getData()['message']);
	}

	public function testPickingNoneAlongsideASetKeepsTheSet(): void {
		// 🔴 THE CARDS ARE CHECKBOXES, so "None" and a set can both be ticked.
		// Storing both would leave the load step reading "import nothing" and
		// "import the municipality" from one value.
		$this->request->method('getParam')->willReturn(['none', 'municipality']);
		$this->seedProfiles->method('isKnown')->willReturn(true);

		$this->appConfig->expects($this->once())
			->method('setValueString')
			->with('decidiq', 'example_profile', 'municipality');

		$this->assertTrue($this->controller->saveConfig()->getData()['success']);
	}

	public function testTheSameSetTickedTwiceIsImportedOnce(): void {
		$this->request->method('getParam')->willReturn(['municipality', 'municipality']);
		$this->seedProfiles->method('isKnown')->willReturn(true);

		$this->appConfig->expects($this->once())
			->method('setValueString')
			->with('decidiq', 'example_profile', 'municipality');

		$this->assertTrue($this->controller->saveConfig()->getData()['success']);
	}

	public function testAValueThatIsNotAStringIsRefused(): void {
		// The body is whatever the browser posted. An array nested inside the
		// list would otherwise reach `(string)` and raise a fatal.
		$this->request->method('getParam')->willReturn([['municipality']]);
		$this->appConfig->expects($this->never())->method('setValueString');

		$this->assertSame(400, $this->controller->saveConfig()->getStatus());
	}

	public function testAnUnknownSetIsRejectedRatherThanStored(): void {
		// Storing it would leave the load step pointing at a set that does not
		// exist, so the failure would surface one step later with no clue why.
		$this->request->method('getParam')->willReturn('atlantis');
		$this->seedProfiles->method('isKnown')->with('atlantis')->willReturn(false);

		$this->appConfig->expects($this->never())->method('setValueString');

		$response = $this->controller->saveConfig();

		$this->assertSame(400, $response->getStatus());
		$this->assertFalse($response->getData()['success']);
	}

	public function testLoadingWithoutAChoiceRefusesRatherThanGuessing(): void {
		// 🔴 NO SILENT DEFAULT. Guessing a set here would plant a municipality
		// into an operator's register because they clicked Run one step early,
		// which is the exact failure this change exists to remove.
		$this->appConfig->method('getValueString')->willReturn('');
		$this->seedProfiles->expects($this->never())->method('install');

		$response = $this->controller->runAction('load-example-set');

		$this->assertSame(400, $response->getStatus());
		$this->assertFalse($response->getData()['success']);
	}

	public function testSkippingClosesBOTHStepsOrTheWizardNeverCloses(): void {
		// 🔴 THE POINT OF THIS TEST. Declining must be persisted, or the wizard
		// re-offers on every visit and "no thanks" is impossible to express.
		//
		// AND IT MUST ANSWER BOTH STEPS. Splitting the old single `demo-data`
		// step into a `choice` plus a `run-action` gave the wizard two
		// outstanding steps, and this action first closed only the second.
		// CnAppRoot opens the wizard while ANY optional step is outstanding, so
		// skipping returned 200 and left the wizard covering every page — the
		// e2e suite then failed on the progress list intercepting clicks
		// Playwright had already resolved.
		$written = [];
		$this->appConfig->method('setValueString')
			->willReturnCallback(static function (string $app, string $key, string $value) use (&$written): bool {
				$written[$key] = $value;

				return true;
			});

		$response = $this->controller->runAction('skip-example-set');

		$this->assertTrue($response->getData()['success']);
		$this->assertSame('skipped', $written['demo_data_decided'] ?? null);
		$this->assertSame('none', $written['example_profile'] ?? null, 'skipping IS choosing none');
	}

	public function testUnknownActionIs404(): void {
		$response = $this->controller->runAction('not-an-action');

		$this->assertSame(404, $response->getStatus());
		$this->assertFalse($response->getData()['success']);
	}

	public function testLoadReportsHowMuchLanded(): void {
		$this->appConfig->method('getValueString')->willReturn('municipality');
		$this->seedProfiles->method('install')->with('municipality')
			->willReturn(['objects' => 199, 'profile' => 'municipality']);

		$written = [];
		$this->appConfig->method('setValueString')
			->willReturnCallback(static function (string $app, string $key, string $value) use (&$written): bool {
				$written[$key] = $value;

				return true;
			});

		$data = $this->controller->runAction('load-example-set')->getData();

		$this->assertSame(['example_profile' => 'municipality', 'demo_data_decided' => 'installed'], $written);

		$this->assertTrue($data['success']);
		// A success message that names no count cannot be told apart from an
		// import that wrote nothing — the defect this programme already shipped.
		$this->assertStringContainsString('199', $data['message']);
	}

	public function testEverySetPickedIsImported(): void {
		$this->appConfig->method('getValueString')->willReturn('municipality,works-council');
		$this->seedProfiles->method('install')
			->willReturnCallback(static fn (string $id): array => [
				'objects' => ($id === 'municipality' ? 199 : 45),
				'profile' => $id,
			]);

		$data = $this->controller->runAction('load-example-set')->getData();

		$this->assertTrue($data['success']);
		// 244, not 199: a message naming only the first set's count is how a
		// half-finished import reads as a whole one.
		$this->assertStringContainsString('244', $data['message']);
		$this->assertStringContainsString('Example sets: 2.', $data['message']);
	}

	public function testAFailureHalfwayThroughSaysWhatAlreadyLanded(): void {
		// 🔴 A PARTIAL IMPORT REPORTED AS A SUCCESS IS THE WORST OUTCOME: the
		// operator has one set in their register and no reason to think so.
		$this->appConfig->method('getValueString')->willReturn('municipality,works-council');
		$this->seedProfiles->method('install')
			->willReturnCallback(static function (string $id): array {
				if ($id === 'works-council') {
					throw new RuntimeException('OpenRegister is not installed.');
				}

				return ['objects' => 199, 'profile' => $id];
			});

		$this->appConfig->expects($this->never())->method('setValueString');

		$response = $this->controller->runAction('load-example-set');

		$this->assertSame(500, $response->getStatus());
		$this->assertStringContainsString('municipality', $response->getData()['message']);
	}

	public function testAFailedLoadIsReportedAndLeavesTheStepUNDECIDED(): void {
		$this->appConfig->method('getValueString')->willReturn('municipality');
		$this->seedProfiles->method('install')
			->willThrowException(new RuntimeException('OpenRegister is not installed.'));

		// 🔴 THE POINT OF THIS TEST. Recording the decision here would close the
		// step for an operator who asked for example data and received none: the
		// wizard would never offer it again, and nothing would have been
		// imported.
		$this->appConfig->expects($this->never())->method('setValueString');
		$this->logger->expects($this->once())->method('error');

		$response = $this->controller->runAction('load-example-set');

		$this->assertSame(500, $response->getStatus());
		$this->assertFalse($response->getData()['success']);
		$this->assertStringContainsString('OpenRegister is not installed.', $response->getData()['message']);
	}

	/**
	 * Build a controller whose request carries the given body params.
	 *
	 * @param array<string, mixed> $params The posted body.
	 *
	 * @return SetupController
	 */
	private function controllerPosting(array $params): SetupController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')
			->willReturnCallback(static fn (string $key) => ($params[$key] ?? null));

		return new SetupController($request, $this->appConfig, $this->logger, $this->seedProfiles);
	}

	/**
	 * @return \ArrayObject<string, string> Writes, by key, as they happen.
	 */
	private function recordWrites(): \ArrayObject {
		$written = new \ArrayObject();
		$this->appConfig->method('setValueString')
			->willReturnCallback(static function (string $app, string $key, string $value) use ($written): bool {
				$written[$key] = $value;

				return true;
			});

		return $written;
	}

	public function testTheCardLoadsOnlyItsOwnSetAndAddsItToThePicks(): void {
		// The step is `multiple`: a second card adds its set to the first one
		// rather than replacing it, and only the posted set is imported.
		$this->appConfig->method('getValueString')
			->willReturnCallback(static fn (string $app, string $key): string
				=> ($key === 'example_profile' ? 'municipality' : ''));
		$this->seedProfiles->method('isKnown')->willReturn(true);
		$this->seedProfiles->expects($this->once())->method('install')->with('works-council')
			->willReturn(['objects' => 45, 'profile' => 'works-council']);
		$written = $this->recordWrites();

		$data = $this->controllerPosting(['dataset' => 'works-council'])->runAction('load-example-set')->getData();

		$this->assertTrue($data['success']);
		$this->assertStringContainsString('45', $data['message']);
		$this->assertSame(
			['example_profile' => 'municipality,works-council', 'demo_data_decided' => 'installed'],
			$written->getArrayCopy()
		);
	}

	public function testALoadedSetReplacesAnEarlierNone(): void {
		$this->appConfig->method('getValueString')
			->willReturnCallback(static fn (string $app, string $key): string
				=> ($key === 'example_profile' ? 'none' : ''));
		$this->seedProfiles->method('isKnown')->willReturn(true);
		$this->seedProfiles->method('install')->willReturn(['objects' => 199, 'profile' => 'municipality']);
		$written = $this->recordWrites();

		$this->controllerPosting(['dataset' => 'municipality'])->runAction('load-example-set');

		$this->assertSame('municipality', $written['example_profile'] ?? null);
	}

	public function testAnUnknownPostedSetIsRefusedAndNothingLoads(): void {
		$this->appConfig->method('getValueString')->willReturn('municipality');
		$this->seedProfiles->method('isKnown')->willReturn(false);
		$this->seedProfiles->expects($this->never())->method('install');
		$written = $this->recordWrites();

		$response = $this->controllerPosting(['dataset' => 'atlantis'])->runAction('load-example-set');

		$this->assertSame(400, $response->getStatus());
		$this->assertStringContainsString('atlantis', $response->getData()['message']);
		$this->assertSame([], $written->getArrayCopy());
	}

	public function testAFailedCardLoadStoresNothing(): void {
		$this->appConfig->method('getValueString')->willReturn('');
		$this->seedProfiles->method('isKnown')->willReturn(true);
		$this->seedProfiles->method('install')->willThrowException(new RuntimeException('OpenRegister is not installed.'));
		$written = $this->recordWrites();

		$response = $this->controllerPosting(['dataset' => 'municipality'])->runAction('load-example-set');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame([], $written->getArrayCopy());
	}

	public function testTheNoneCardRecordsTheAnswerAndImportsNothing(): void {
		// "None" is a card too. Loading it is the answer: both keys say so and
		// nothing is imported.
		$this->appConfig->method('getValueString')->willReturn('');
		$this->seedProfiles->expects($this->never())->method('install');
		$written = $this->recordWrites();

		$response = $this->controllerPosting(['dataset' => 'none'])->runAction('load-example-set');

		$this->assertSame(200, $response->getStatus());
		$this->assertTrue($response->getData()['success']);
		$this->assertSame(
			['example_profile' => 'none', 'demo_data_decided' => 'skipped'],
			$written->getArrayCopy()
		);
	}

	public function testAPostedValueThatIsNotAStringIsRefused(): void {
		$this->appConfig->method('getValueString')->willReturn('municipality');
		$this->seedProfiles->method('isKnown')->willReturn(true);
		$this->seedProfiles->expects($this->never())->method('install');
		$written = $this->recordWrites();

		$response = $this->controllerPosting(['dataset' => ['municipality']])->runAction('load-example-set');

		$this->assertSame(400, $response->getStatus());
		$this->assertStringContainsString('No example set is called "that"', $response->getData()['message']);
		$this->assertSame([], $written->getArrayCopy());
	}
}
