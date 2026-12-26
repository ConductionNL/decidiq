<?php

/**
 * Tests for StepDownSchedule and StepDownScheduleExport.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service\StepDown
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service\StepDown;

use DateTime;
use DateTimeImmutable;
use OCA\Decidiq\Exception\ExportBundleException;
use OCA\Decidiq\Service\StepDown\StepDownSchedule;
use OCA\Decidiq\Service\StepDown\StepDownScheduleExport;
use OCA\Decidiq\Support\FilinqPdf;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The server lines equal the fixture the Vitest spec reads; the export prints
 * its dates, keeps the line order, refuses bad dates and stores nothing.
 *
 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
 */
class StepDownScheduleTest extends TestCase {
	/**
	 * The shared parity fixture.
	 *
	 * @return array<string, mixed>
	 */
	private static function fixture(): array {
		return json_decode((string) file_get_contents(__DIR__ . '/../../../fixtures/step-down-schedule.json'), true, 512, JSON_THROW_ON_ERROR);
	}//end fixture()

	/**
	 * One case per window in the fixture.
	 *
	 * @return array<string, array{string}>
	 */
	public static function windows(): array {
		$cases = [];
		foreach (array_keys(self::fixture()['expected']) as $window) {
			$cases[$window] = [$window];
		}

		return $cases;
	}//end windows()

	/**
	 * The PHP lines equal the fixture (and so the JS lines).
	 *
	 * @param string $window The window.
	 *
	 * @return void
	 */
	#[DataProvider('windows')]
	public function testLinesMatchTheSharedFixture(string $window): void {
		$fixture = self::fixture();
		$now     = new DateTimeImmutable($fixture['now']);
		$schedule = new StepDownSchedule();
		$lines   = $schedule->lines(
			source: [
				'memberships'   => $fixture['memberships'],
				'holds'         => $fixture['holds'],
				'persons'       => $fixture['personsById'],
				'positionTypes' => $fixture['positionTypesById'],
			],
			until: $schedule->windowUntil(window: $window, body: $fixture['body'], now: $now),
			now: $now,
		);

		$picked = array_map(
			static fn (array $line): array => [
				'id'            => $line['id'],
				'name'          => $line['name'],
				'position'      => $line['position'],
				'termNumber'    => $line['termNumber'],
				'reappointable' => $line['reappointable'],
			],
			$lines
		);
		self::assertSame($fixture['expected'][$window], $picked);
	}//end testLinesMatchTheSharedFixture()

	/**
	 * An export service over the fixture's objects.
	 *
	 * @param ObjectServiceInterface $objects The object service double.
	 * @param string|null            $pdf     What filinq answers.
	 * @param string|null            $html    Receives the rendered HTML.
	 *
	 * @return StepDownScheduleExport
	 */
	private function exporter(ObjectServiceInterface $objects, ?string $pdf, ?string &$html=null): StepDownScheduleExport {
		$filinq = $this->createMock(FilinqPdf::class);
		$filinq->method('fromHtml')->willReturnCallback(
			static function (string $rendered) use ($pdf, &$html): ?string {
				$html = $rendered;
				return $pdf;
			}
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime(self::fixture()['now']));
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $p=[]): string => vsprintf($text, $p));

		return new StepDownScheduleExport(objectService: $objects, pdf: $filinq, time: $time, l10n: $l10n);
	}//end exporter()

	/**
	 * A body the caller cannot read answers 404 and no document.
	 *
	 * @return void
	 */
	public function testUnreadableBodyIsNotFound(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn(null);
		$objects->expects(self::never())->method('findAll');

		$this->expectException(ExportBundleException::class);
		$this->expectExceptionCode(404);
		$this->exporter(objects: $objects, pdf: '%PDF')->export(bodyId: 'body-1', window: 'all', publicationDate: '2027-01-15', depublicationDate: null);
	}//end testUnreadableBodyIsNotFound()

	/**
	 * A depublication date before the publication date is refused, naming both.
	 *
	 * @return void
	 */
	public function testDepublicationBeforePublicationIsRefused(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects(self::never())->method('find');

		try {
			$this->exporter(objects: $objects, pdf: '%PDF')->export(bodyId: 'body-1', window: 'all', publicationDate: '2027-01-15', depublicationDate: '2027-01-01');
			self::fail('expected a refusal');
		} catch (ExportBundleException $e) {
			self::assertSame(400, $e->getStatus());
			self::assertStringContainsString('2027-01-01', $e->getMessage());
			self::assertStringContainsString('2027-01-15', $e->getMessage());
		}
	}//end testDepublicationBeforePublicationIsRefused()

	/**
	 * A missing or unreadable publication date is refused.
	 *
	 * @return void
	 */
	public function testUnreadablePublicationDateIsRefused(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		foreach (['', '15-01-2027', '2027-02-30'] as $value) {
			try {
				$this->exporter(objects: $objects, pdf: '%PDF')->export(bodyId: 'body-1', window: 'all', publicationDate: $value, depublicationDate: null);
				self::fail('expected a refusal for ' . $value);
			} catch (ExportBundleException $e) {
				self::assertSame(400, $e->getStatus());
			}
		}
	}//end testUnreadablePublicationDateIsRefused()

	/**
	 * An entity double whose serialisation is the given row.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(array $row): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('jsonSerialize')->willReturn($row);
		return $entity;
	}//end entity()

	/**
	 * The export prints both dates in the header, lists the schedule's lines
	 * in its order, and writes no object.
	 *
	 * @return void
	 */
	public function testExportCarriesDatesAndLinesAndStoresNothing(): void {
		$fixture = self::fixture();
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id) use ($fixture): ?ObjectEntityInterface {
				if ($id === 'body-1') {
					return $this->entity(row: $fixture['body'] + ['name' => 'Commissie Ruimte']);
				}

				$person = ($fixture['personsById'][$id] ?? null);
				return $person === null ? null : $this->entity(row: $person);
			}
		);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use ($fixture): array {
				return match ($config['filters']['schema']) {
					'membership'    => $fixture['memberships'],
					'position-hold' => $fixture['holds'],
					'position-type' => array_values($fixture['positionTypesById']),
					default         => [],
				};
			}
		);
		$objects->expects(self::never())->method('saveObject');
		$objects->expects(self::never())->method('saveObjects');

		$html   = null;
		$result = $this->exporter(objects: $objects, pdf: '%PDF-1.7', html: $html)->export(
			bodyId: 'body-1',
			window: 'next-12-months',
			publicationDate: '2027-01-15',
			depublicationDate: '2027-12-31'
		);

		self::assertSame('%PDF-1.7', $result['pdf']);
		self::assertSame('step-down-schedule-commissie-ruimte-2027-01-15.pdf', $result['name']);
		self::assertStringContainsString('Commissie Ruimte', (string) $html);
		self::assertStringContainsString('<dd data-fact>2027-01-15</dd>', (string) $html);
		self::assertStringContainsString('<dd data-fact>2027-12-31</dd>', (string) $html);
		self::assertStringContainsString('Next 12 months', (string) $html);

		preg_match_all('#<tr><td>([^<]*)</td><td>([^<]*)</td>#', (string) $html, $rows, PREG_SET_ORDER);
		$expected = array_map(
			static fn (array $line): array => [$line['name'], $line['position'] === '' ? 'Member' : $line['position']],
			$fixture['expected']['next-12-months']
		);
		self::assertSame($expected, array_map(static fn (array $row): array => [$row[1], $row[2]], $rows));
	}//end testExportCarriesDatesAndLinesAndStoresNothing()

	/**
	 * Without a PDF renderer the export answers 503.
	 *
	 * @return void
	 */
	public function testNoPdfRendererIsUnavailable(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($this->entity(row: ['id' => 'body-1', 'name' => 'Raad']));
		$objects->method('findAll')->willReturn([]);

		$this->expectException(ExportBundleException::class);
		$this->expectExceptionCode(503);
		$this->exporter(objects: $objects, pdf: null)->export(bodyId: 'body-1', window: 'all', publicationDate: '2027-01-15', depublicationDate: '');
	}//end testNoPdfRendererIsUnavailable()
	/**
	 * A body whose read throws is not found, just as an absent one.
	 *
	 * @return void
	 */
	public function testBodyReadThatThrowsIsNotFound(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willThrowException(new \RuntimeException('forbidden'));
		$objects->expects(self::never())->method('findAll');

		$this->expectException(ExportBundleException::class);
		$this->expectExceptionCode(404);
		$this->exporter(objects: $objects, pdf: '%PDF')->export(bodyId: 'body-1', window: 'all', publicationDate: '2027-01-15', depublicationDate: null);
	}//end testBodyReadThatThrowsIsNotFound()

	/**
	 * An unknown window falls back to the next 12 months; each person is read
	 * once, a membership without a person reads nobody, an unreadable person
	 * prints as unknown, a relation given as an object counts by its id, and a
	 * body name without letters names the file "body".
	 *
	 * @return void
	 */
	public function testExportReadsEachPersonOnceAndFallsBack(): void {
		$read    = [];
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id) use (&$read): ?ObjectEntityInterface {
				$read[] = $id;
				if ($id === 'body-1') {
					return $this->entity(row: ['id' => 'body-1', 'name' => '***']);
				}

				if ($id === 'p-anna') {
					return $this->entity(row: ['id' => 'p-anna', 'name' => 'Anna Jansen']);
				}

				throw new \RuntimeException('not readable');
			}
		);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config): array {
				return match ($config['filters']['schema']) {
					'membership' => [
						['id' => 'm-1', 'person' => ['id' => 'p-anna'], 'endDate' => '2027-02-01'],
						['id' => 'm-2', 'person' => 'p-anna', 'endDate' => '2027-03-01'],
						['id' => 'm-3', 'person' => '', 'endDate' => '2030-01-01'],
						['id' => 'm-4', 'person' => 'p-gone', 'endDate' => '2027-04-01'],
						['id' => 'm-5', 'person' => ['@self' => ['id' => 'p-anna']], 'endDate' => '2027-05-01'],
					],
					default => [],
				};
			}
		);

		$html   = null;
		$result = $this->exporter(objects: $objects, pdf: '%PDF', html: $html)->export(
			bodyId: 'body-1',
			window: 'no-such-window',
			publicationDate: '2027-01-15',
			depublicationDate: null
		);

		self::assertSame(['body-1', 'p-anna', 'p-gone'], $read);
		self::assertSame('step-down-schedule-body-2027-01-15.pdf', $result['name']);
		self::assertStringContainsString('Next 12 months', (string) $html);
		preg_match_all('#<tr><td>([^<]*)</td>#', (string) $html, $rows);
		self::assertSame(['Anna Jansen', 'Anna Jansen', 'Unknown person', 'Anna Jansen'], $rows[1]);
	}//end testExportReadsEachPersonOnceAndFallsBack()

	/**
	 * A hold that is not reappointable, by its own flag or its position's,
	 * answers no; a line with an unreadable end date is left out.
	 *
	 * @return void
	 */
	public function testNotReappointableAndUnreadableEndDates(): void {
		$schedule = new StepDownSchedule();
		self::assertSame('no', $schedule->holdReappointable(hold: ['reappointable' => false], positionType: null));
		self::assertSame('no', $schedule->holdReappointable(hold: [], positionType: ['reappointable' => false]));
		self::assertSame('yes', $schedule->holdReappointable(hold: [], positionType: null));

		$lines = $schedule->lines(
			source: [
				'memberships'   => [
				['id' => 'm-1', 'person' => 'p-1', 'endDate' => 'not a date at all'],
				['id' => 'm-2', 'person' => 'p-1', 'endDate' => '2027-02-01'],
			],
				'holds'         => [],
				'persons'       => ['p-1' => ['name' => 'Piet']],
				'positionTypes' => [],
			],
			until: null,
			now: new DateTimeImmutable('2027-01-10T12:00:00Z'),
		);
		self::assertSame(['membership:m-2'], array_column($lines, 'id'));
	}//end testNotReappointableAndUnreadableEndDates()

	/**
	 * A term ending today and one ending on the window's last moment both
	 * count; one ended yesterday or ending a second later does not.
	 *
	 * @return void
	 */
	public function testWindowEdgesAreInclusive(): void {
		$now   = new DateTimeImmutable('2027-01-10T12:00:00Z');
		$until = (new DateTimeImmutable('2027-03-01T00:00:00Z'))->getTimestamp();
		$lines = (new StepDownSchedule())->lines(
			source: [
				'memberships'   => [
				['id' => 'yesterday', 'person' => 'p-1', 'endDate' => '2027-01-09'],
				['id' => 'today', 'person' => 'p-1', 'endDate' => '2027-01-10'],
				['id' => 'last', 'person' => 'p-1', 'endDate' => '2027-03-01'],
				['id' => 'after', 'person' => 'p-1', 'endDate' => '2027-03-02'],
			],
				'holds'         => [],
				'persons'       => ['p-1' => ['name' => 'Piet']],
				'positionTypes' => [],
			],
			until: $until,
			now: $now,
		);
		self::assertSame(['membership:today', 'membership:last'], array_column($lines, 'id'));
	}//end testWindowEdgesAreInclusive()

	/**
	 * A hold takes its person from its membership and its name from its position.
	 *
	 * @return void
	 */
	public function testHoldLineCarriesPersonAndPosition(): void {
		$lines = (new StepDownSchedule())->lines(
			source: [
				'memberships'   => [['id' => 'm-1', 'person' => 'p-1', 'endDate' => '2030-01-01']],
				'holds'         => [['id' => 'h-1', 'membership' => 'm-1', 'position' => 't-1', 'termNumber' => 2, 'endDate' => '2027-02-01']],
				'persons'       => ['p-1' => ['name' => 'Piet']],
				'positionTypes' => ['t-1' => ['name' => 'Voorzitter', 'maxConsecutiveTerms' => 2]],
			],
			until: null,
			now: new DateTimeImmutable('2027-01-10T12:00:00Z'),
		);
		self::assertSame('position-hold:h-1', $lines[0]['id']);
		self::assertSame('p-1', $lines[0]['person']);
		self::assertSame('Piet', $lines[0]['name']);
		self::assertSame('Voorzitter', $lines[0]['position']);
		self::assertSame('last-term', $lines[0]['reappointable']);
	}//end testHoldLineCarriesPersonAndPosition()
}//end class
