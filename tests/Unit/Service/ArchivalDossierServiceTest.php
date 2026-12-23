<?php

/**
 * Unit tests for ArchivalDossierService and DossierMemberCollector: forming a
 * meeting's archival dossier, gathering its records, and closing it.
 *
 * The OpenRegister fake follows the store's contract: find() by uuid, findAll()
 * with property filters, saveObject() with the system-context flags. The role
 * check runs through the real ParticipantResolver, and every dossier the
 * service writes is validated with Opis against the real register fragment.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-001-archival-dossier-assembly
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Exception\DossierRefusedException;
use OCA\Decidiq\Exception\MissingObjectException;
use OCA\Decidiq\Service\ArchivalDossierService;
use OCA\Decidiq\Service\DossierMemberCollector;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\Records\OpenRegisterArchive;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for the archival dossier of a meeting.
 */
#[CoversClass(\OCA\Decidiq\Service\ArchivalDossierService::class)]
#[CoversClass(\OCA\Decidiq\Service\DossierMemberCollector::class)]
#[CoversClass(\OCA\Decidiq\Exception\DossierRefusedException::class)]
#[CoversClass(\OCA\Decidiq\Service\Records\OpenRegisterArchive::class)]
#[CoversClass(\OCA\Decidiq\Service\Records\MeetingDossierLink::class)]
#[UsesClass(\OCA\Decidiq\Service\ParticipantResolver::class)]
#[UsesClass(\OCA\Decidiq\Service\Records\SecurityClassification::class)]
#[UsesClass(\OCA\Decidiq\Service\SystemObjectStore::class)]
class ArchivalDossierServiceTest extends TestCase {

	private const MEETING = '5d1f0a10-0000-4000-8000-000000000001';

	private const BODY = '5d1f0a10-0000-4000-8000-0000000000b0';

	/**
	 * Objects by schema and uuid.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	private array $store = [];

	/**
	 * Every write: [schema, object, uuid, rbac, multitenancy].
	 *
	 * @var list<array{0: string, 1: array<string, mixed>, 2: ?string, 3: bool, 4: bool}>
	 */
	private array $saves = [];

	/**
	 * Every meeting write (the dossier link), kept apart from the dossier writes: [object, uuid, rbac].
	 *
	 * @var list<array{0: array<string, mixed>, 1: ?string, 2: bool}>
	 */
	private array $meetingSaves = [];

	/**
	 * The schema the last setSchema() call chose (ParticipantResolver's read).
	 *
	 * @var string
	 */
	private string $schema = '';

	/**
	 * The signed-in account.
	 *
	 * @var string
	 */
	private string $uid = 'griffier';

	/**
	 * Whether anyone is signed in.
	 *
	 * @var bool
	 */
	private bool $signedIn = true;

	/**
	 * Whether the signed-in account is an administrator.
	 *
	 * @var bool
	 */
	private bool $admin = false;

	/**
	 * The decidiq register's tmloEnabled in OpenRegister; null when
	 * OpenRegister's RegisterMapper cannot be resolved.
	 *
	 * @var bool|null
	 */
	private ?bool $tmlo = null;

	/**
	 * A stable uuid for a fixture name, so the written dossier is checked
	 * with the schema's uuid format in force.
	 *
	 * @param string $name The fixture name
	 *
	 * @return string
	 */
	private static function u(string $name): string {
		$hash = md5($name);
		return sprintf('%s-%s-4%s-8%s-%s', substr($hash, 0, 8), substr($hash, 8, 4), substr($hash, 13, 3), substr($hash, 17, 3), substr($hash, 20, 12));
	}//end u()

	/**
	 * Store an object.
	 *
	 * @param string               $schema The schema slug
	 * @param string               $id     The uuid
	 * @param array<string, mixed> $data   The object
	 *
	 * @return void
	 */
	private function put(string $schema, string $id, array $data): void {
		$this->store[$schema][$id] = $data;
	}//end put()

	/**
	 * An entity as OpenRegister returns it.
	 *
	 * @param string               $schema The schema slug
	 * @param string               $id     The uuid
	 * @param array<string, mixed> $data   The object
	 *
	 * @return ObjectEntity
	 */
	private static function entity(string $schema, string $id, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($id);
		$entity->setSchema($schema);
		$entity->setObject($data);
		// The real entity serialises its own relations, so hand them over too.
		if (is_array($data['relations'] ?? null) === true) {
			$entity->setRelations($data['relations']);
		}

		return $entity;
	}//end entity()

	/**
	 * Whether a stored object meets every property filter.
	 *
	 * @param array<string, mixed> $data    The object
	 * @param array<string, mixed> $filters The filters
	 *
	 * @return bool
	 */
	private static function meets(array $data, array $filters): bool {
		foreach ($filters as $field => $value) {
			if (($data[$field] ?? null) !== $value) {
				return false;
			}
		}

		return true;
	}//end meets()

	/**
	 * The OpenRegister fake.
	 *
	 * @return ObjectServiceInterface
	 */
	private function objectService(): ObjectServiceInterface {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('setRegister')->willReturnSelf();
		$objectService->method('setSchema')->willReturnCallback(
			function (string|int $schema) use ($objectService) {
				$this->schema = (string)$schema;
				return $objectService;
			}
		);
		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null): ?ObjectEntity {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				$data = ($this->store[(string)$schema][(string)$id] ?? null);
				if ($data === null) {
					return null;
				}

				return self::entity(schema: (string)$schema, id: (string)$id, data: $data);
			}
		);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config = []): array {
				$filters = ($config['filters'] ?? []);
				$schema = (string)($filters['schema'] ?? $this->schema);
				unset($filters['schema'], $filters['register']);
				$found = [];
				foreach (($this->store[$schema] ?? []) as $id => $data) {
					if (self::meets(data: $data, filters: $filters) === true) {
						$found[] = self::entity(schema: $schema, id: (string)$id, data: $data);
					}
				}

				return $found;
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				if ((string)$schema === 'meeting') {
					$this->meetingSaves[] = [$object, $uuid, $_rbac];
					$this->store['meeting'][(string)$uuid] = $object;
					return self::entity(schema: 'meeting', id: (string)$uuid, data: $object);
				}

				$this->saves[] = [(string)$schema, $object, $uuid, $_rbac, $_multitenancy];
				$id = ($uuid ?? sprintf('5d1f0a10-0000-4000-8000-%012d', count($this->saves)));
				$this->store[(string)$schema][$id] = $object;
				return self::entity(schema: (string)$schema, id: $id, data: $object);
			}
		);
		return $objectService;
	}//end objectService()

	/**
	 * The service under test, with its real siblings.
	 *
	 * @return ArchivalDossierService
	 */
	private function service(): ArchivalDossierService {
		$objectService = $this->objectService();
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturnCallback(fn (): string => $this->uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn (): ?IUser => ($this->signedIn === true ? $user : null));
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(fn (): bool => $this->admin);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		// OpenRegister's RegisterMapper::find(slug) answers the Register entity;
		// its getConfiguration() holds tmloEnabled (TmloService::isTmloEnabled).
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id): object {
				if ($id !== 'OCA\OpenRegister\Db\RegisterMapper' || $this->tmlo === null) {
					throw new class('not here') extends RuntimeException implements NotFoundExceptionInterface {
					};
				}

				$tmlo = $this->tmlo;
				return new class($tmlo) {
					public function __construct(private bool $tmlo) {
					}

					public function find(int|string $id): object {
						$tmlo = $this->tmlo;
						return new class($id, $tmlo) {
							public function __construct(public int|string $slug, private bool $tmlo) {
							}

							public function getConfiguration(): ?array {
								return ['tmloEnabled' => $this->tmlo];
							}
						};
					}
				};
			}
		);

		return new ArchivalDossierService(
			objectService: $objectService,
			members: new DossierMemberCollector(objectService: $objectService),
			participants: new ParticipantResolver(logger: new NullLogger(), objectService: $objectService),
			userSession: $session,
			groupManager: $groups,
			l10n: $l10n,
			archive: new OpenRegisterArchive(container: $container, logger: new NullLogger()),
		);
	}//end service()

	/**
	 * The archival-dossier schema as the merged register declares it.
	 *
	 * @return array<string, mixed>
	 */
	private static function dossierSchema(): array {
		$settings = __DIR__ . '/../../../lib/Settings/';
		$files = array_merge([$settings . 'decidesk_register.json'], (glob($settings . 'register.d/*.json') ?: []));
		$schema = [];
		foreach ($files as $file) {
			$doc = json_decode((string)file_get_contents($file), true);
			foreach (($doc['components']['schemas'] ?? []) as $name => $fragment) {
				if (($fragment['slug'] ?? $name) === 'archival-dossier') {
					$schema = array_replace_recursive($schema, $fragment);
				}
			}
		}

		return $schema;
	}//end dossierSchema()

	/**
	 * Assert a written dossier validates against the real fragment.
	 *
	 * @param array<string, mixed> $dossier The dossier as written
	 *
	 * @return void
	 */
	private static function assertValidDossier(array $dossier): void {
		unset($dossier['@self']);
		$schema = self::dossierSchema();
		self::assertNotSame([], $schema, 'archival-dossier is declared');
		$properties = $schema['properties'];
		foreach (array_keys($properties) as $key) {
			unset($properties[$key]['$ref'], $properties[$key]['facetable'], $properties[$key]['items']['$ref']);
		}

		$result = (new Validator())->validate(
			json_decode((string)json_encode($dossier)),
			json_decode((string)json_encode(['type' => 'object', 'required' => ($schema['required'] ?? []), 'properties' => $properties, 'additionalProperties' => false]))
		);
		self::assertTrue($result->isValid(), 'The dossier the service writes validates: ' . json_encode($dossier));
	}//end assertValidDossier()

	/**
	 * A council meeting with its records: approved minutes, a decision taken
	 * in the meeting, a motion on one of its agenda items with a voting round
	 * through its decisive stage, and documents on the meeting and the item.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = [];
		$this->saves = [];
		$this->meetingSaves = [];
		$this->uid = 'griffier';
		$this->admin = false;
		$this->tmlo = null;
		$this->put('meeting', self::MEETING, ['title' => 'Raadsvergadering 10 april 2025', 'lifecycle' => 'closed', 'governanceBody' => self::BODY, 'relations' => [['schema' => 'governance-body', 'id' => self::BODY]]]);
		$this->put('participant', 'p-griffier', ['displayName' => 'De griffier', 'role' => 'secretary', 'nextcloudUserId' => 'griffier', 'relations' => ['governanceBody' => self::BODY]]);
		$this->put('participant', 'p-lid', ['displayName' => 'Een raadslid', 'role' => 'member', 'nextcloudUserId' => 'raadslid', 'relations' => ['governanceBody' => self::BODY]]);
		$this->put('agenda-item', self::u('ai-begroting'), ['title' => 'Begroting', 'meeting' => self::MEETING]);
		$this->put('agenda-item', self::u('ai-other'), ['title' => 'Elders', 'meeting' => self::u('another-meeting')]);
		$this->put('minutes', self::u('min-approved'), ['title' => 'Notulen', 'lifecycle' => 'approved', 'meeting' => self::MEETING]);
		$this->put('minutes', self::u('min-draft'), ['title' => 'Concept', 'lifecycle' => 'draft', 'meeting' => self::MEETING]);
		$this->put('decision', self::u('dec-meeting'), ['title' => 'Vaststelling begroting', 'decisionType' => 'resolution', 'meeting' => self::MEETING]);
		$this->put('decision', self::u('dec-item'), ['title' => 'Motie groen dak', 'decisionType' => 'motion', 'agendaItem' => self::u('ai-begroting')]);
		$this->put('decision', self::u('dec-elsewhere'), ['title' => 'Elders besloten', 'decisionType' => 'motion', 'agendaItem' => self::u('ai-other')]);
		$this->put('decision-stage', self::u('st-item'), ['decision' => self::u('dec-item'), 'votingRound' => self::u('vr-item'), 'stageType' => 'decisive']);
		$this->put('decision-stage', self::u('st-meeting'), ['decision' => self::u('dec-meeting'), 'stageType' => 'decisive']);
		$this->put('voting-round', self::u('vr-item'), ['votingMethod' => 'for-against-abstain', 'isSecret' => false, 'decisionStage' => self::u('st-item')]);
		$this->put('voting-round', self::u('vr-meeting'), ['votingMethod' => 'for-against-abstain', 'isSecret' => false, 'decisionStage' => self::u('st-meeting')]);
		$this->put('digital-document', self::u('doc-meeting'), ['name' => 'Raadsvoorstel.pdf', 'documentType' => 'proposal', 'meeting' => self::MEETING]);
		$this->put('digital-document', self::u('doc-item'), ['name' => 'Bijlage.pdf', 'documentType' => 'annex', 'agendaItem' => self::u('ai-begroting')]);
		$this->put('digital-document', self::u('doc-elsewhere'), ['name' => 'Elders.pdf', 'documentType' => 'annex', 'agendaItem' => self::u('ai-other')]);
	}//end setUp()

	/**
	 * Forming a dossier gathers the meeting's records by uuid, decisions found
	 * through the meeting and through its agenda items, voting rounds through
	 * the decision stages, and writes it in system context as forming.
	 *
	 * @return void
	 */
	public function testFormingGathersTheMeetingsRecords(): void {
		$dossier = $this->service()->formForMeeting(meetingId: self::MEETING);

		self::assertSame('forming', $dossier['lifecycle']);
		self::assertSame(self::MEETING, $dossier['meeting']);
		self::assertSame(self::BODY, $dossier['governanceBody']);
		self::assertSame([self::u('min-approved')], $dossier['minutes']);
		self::assertEqualsCanonicalizing([self::u('dec-meeting'), self::u('dec-item')], $dossier['decisions']);
		self::assertEqualsCanonicalizing([self::u('vr-item'), self::u('vr-meeting')], $dossier['votingRounds']);
		self::assertEqualsCanonicalizing([self::u('doc-meeting'), self::u('doc-item')], $dossier['documents']);
		self::assertSame([], $dossier['gaps']);
		self::assertNotEmpty($dossier['id']);

		self::assertCount(1, $this->saves);
		[$schema, $written, $uuid, $rbac, $multitenancy] = $this->saves[0];
		self::assertSame('archival-dossier', $schema);
		self::assertNull($uuid);
		self::assertFalse($rbac, 'the dossier is written in system context, its writes are service-owned');
		self::assertFalse($multitenancy);
		self::assertValidDossier(dossier: $written);
	}//end testFormingGathersTheMeetingsRecords()

	/**
	 * A meeting has one dossier: forming it again answers the existing one.
	 *
	 * @return void
	 */
	public function testFormingTwiceAnswersTheSameDossier(): void {
		$service = $this->service();
		$first = $service->formForMeeting(meetingId: self::MEETING);
		$second = $service->formForMeeting(meetingId: self::MEETING);

		self::assertSame($first['id'], $second['id']);
		self::assertCount(1, $this->saves);
	}//end testFormingTwiceAnswersTheSameDossier()

	/**
	 * Forming the dossier points the meeting at it, in system context, and
	 * keeps the rest of the meeting as it was; forming again writes nothing.
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-007-archive-completeness-and-compliance-dashboard
	 *
	 * @return void
	 */
	public function testFormingPointsTheMeetingAtItsDossier(): void {
		$service = $this->service();
		$dossier = $service->formForMeeting(meetingId: self::MEETING);
		$service->formForMeeting(meetingId: self::MEETING);

		self::assertCount(expectedCount: 1, haystack: $this->meetingSaves, message: 'the meeting is written once');
		[$meeting, $uuid, $rbac] = $this->meetingSaves[0];
		self::assertSame(expected: self::MEETING, actual: $uuid);
		self::assertFalse(condition: $rbac);
		self::assertSame(expected: $dossier['id'], actual: $meeting['archivalDossier']);
		self::assertSame(expected: 'Raadsvergadering 10 april 2025', actual: $meeting['title']);
		self::assertSame(expected: 'closed', actual: $meeting['lifecycle']);
		self::assertArrayNotHasKey(key: 'id', array: $meeting);
		self::assertArrayNotHasKey(key: '@self', array: $meeting);
	}//end testFormingPointsTheMeetingAtItsDossier()

	/**
	 * A dossier formed before meetings named their dossier gets the link the
	 * next time the meeting's dossier is asked for.
	 *
	 * @spec openspec/changes/archive/2026-11-29-records-management-archiving/specs/records-management-archiving/spec.md#requirement-req-rma-007-archive-completeness-and-compliance-dashboard
	 *
	 * @return void
	 */
	public function testAnEarlierDossierLinksItsMeetingWhenAskedFor(): void {
		$earlier = self::u(name: 'old-dossier');
		$this->put(schema: 'archival-dossier', id: $earlier, data: ['title' => 'Eerder', 'meeting' => self::MEETING, 'lifecycle' => 'closed']);

		$dossier = $this->service()->formForMeeting(meetingId: self::MEETING);

		self::assertSame(expected: $earlier, actual: $dossier['id']);
		self::assertSame(expected: [], actual: $this->saves, message: 'the dossier itself is not written');
		self::assertSame(expected: $earlier, actual: $this->store['meeting'][self::MEETING]['archivalDossier']);
	}//end testAnEarlierDossierLinksItsMeetingWhenAskedFor()

	/**
	 * Closing a dossier whose minutes are not approved is refused naming the
	 * gap; with a reason it closes, freezes, and keeps the reason.
	 *
	 * @return void
	 */
	public function testClosingWithGapsNeedsAReason(): void {
		$this->put('minutes', self::u('min-approved'), ['title' => 'Notulen', 'lifecycle' => 'review', 'meeting' => self::MEETING]);
		$service = $this->service();
		$dossier = $service->formForMeeting(meetingId: self::MEETING);
		self::assertSame(['minutes-not-approved'], $dossier['gaps']);
		self::assertSame([], $dossier['minutes']);

		try {
			$service->close(dossierId: $dossier['id'], overrideReason: null);
			self::fail('closing with gaps and no reason must be refused');
		} catch (DossierRefusedException $refused) {
			self::assertSame(DossierRefusedException::GAPS, $refused->getReason());
			self::assertSame(['minutes-not-approved'], $refused->getGaps());
			self::assertStringContainsString('minutes are not approved', $refused->getMessage());
		}

		$closed = $service->close(dossierId: $dossier['id'], overrideReason: 'Notulen worden apart nagezonden');
		self::assertSame('closed', $closed['lifecycle']);
		self::assertSame('Notulen worden apart nagezonden', $closed['closeOverrideReason']);
		self::assertSame('griffier', $closed['closedBy']);
		self::assertNotEmpty($closed['closedAt']);
		[$schema, $written, $uuid, $rbac] = $this->saves[1];
		self::assertSame('archival-dossier', $schema);
		self::assertSame($dossier['id'], $uuid);
		self::assertFalse($rbac);
		self::assertValidDossier(dossier: $written);
	}//end testClosingWithGapsNeedsAReason()

	/**
	 * A complete dossier closes without a reason, and a closed dossier is
	 * frozen: gathering again or closing again is refused naming the state.
	 *
	 * @return void
	 */
	public function testAClosedDossierIsFrozen(): void {
		$service = $this->service();
		$dossier = $service->formForMeeting(meetingId: self::MEETING);
		$closed = $service->close(dossierId: $dossier['id'], overrideReason: null);
		self::assertSame('closed', $closed['lifecycle']);
		self::assertArrayNotHasKey('closeOverrideReason', $closed);

		$this->put('decision', self::u('dec-late'), ['title' => 'Later toegevoegd', 'decisionType' => 'motion', 'meeting' => self::MEETING]);
		foreach (['assemble', 'close'] as $action) {
			try {
				if ($action === 'assemble') {
					$service->assemble(dossierId: $dossier['id']);
				} else {
					$service->close(dossierId: $dossier['id'], overrideReason: 'nogmaals');
				}

				self::fail($action . ' on a closed dossier must be refused');
			} catch (DossierRefusedException $refused) {
				self::assertSame(DossierRefusedException::FROZEN, $refused->getReason());
				self::assertStringContainsString('closed', $refused->getMessage());
			}
		}

		self::assertNotContains(self::u('dec-late'), $this->store['archival-dossier'][$dossier['id']]['decisions']);
		self::assertCount(2, $this->saves);
	}//end testAClosedDossierIsFrozen()

	/**
	 * Closing marks the dossier semi-static in OpenRegister's TMLO block, on
	 * the update and only when the register keeps TMLO; forming (a create,
	 * where OpenRegister strips @self.tmlo) never sends it.
	 *
	 * @return void
	 */
	public function testClosingMarksTheDossierSemiStaticWhereTheRegisterKeepsTmlo(): void {
		foreach ([true, false, null] as $tmlo) {
			$this->setUp();
			$this->tmlo = $tmlo;
			$service = $this->service();
			$dossier = $service->formForMeeting(meetingId: self::MEETING);
			$service->close(dossierId: $dossier['id'], overrideReason: null);

			self::assertArrayNotHasKey('@self', $this->saves[0][1], 'no tmlo on the create');
			$closing = $this->saves[1][1];
			self::assertValidDossier(dossier: $closing);
			if ($tmlo !== true) {
				self::assertArrayNotHasKey('@self', $closing, 'no tmlo without tmloEnabled: ' . var_export($tmlo, true));
				continue;
			}

			self::assertSame(['tmlo' => ['archiefstatus' => 'semi_statisch']], $closing['@self']);
			// TmloService: archiefstatus actief -> semi_statisch is the one move a close makes.
			self::assertContains($closing['@self']['tmlo']['archiefstatus'], ['actief', 'semi_statisch', 'overgebracht', 'vernietigd']);
		}
	}//end testClosingMarksTheDossierSemiStaticWhereTheRegisterKeepsTmlo()

	/**
	 * A dossier less restrictive than one of its records carries the
	 * computed-classification warning naming that record; a dossier at least
	 * as restrictive carries none (REQ-RMA-008).
	 *
	 * @return void
	 */
	public function testALessRestrictiveDossierWarnsNamingTheMember(): void {
		$this->put('decision', self::u('dec-item'), ['title' => 'Motie groen dak', 'decisionType' => 'motion', 'agendaItem' => self::u('ai-begroting'), 'securityClassification' => 'vertrouwelijk']);
		$this->put('digital-document', self::u('doc-item'), ['name' => 'Bijlage.pdf', 'documentType' => 'annex', 'agendaItem' => self::u('ai-begroting'), 'securityClassification' => 'intern']);
		$dossier = $this->service()->formForMeeting(meetingId: self::MEETING);

		self::assertSame('openbaar', $dossier['securityClassification']);
		self::assertSame(['member' => self::u('dec-item'), 'kind' => 'decisions', 'level' => 'vertrouwelijk'], $dossier['classificationWarning']);
		self::assertValidDossier(dossier: $this->saves[0][1]);

		$this->setUp();
		$this->put('meeting', self::MEETING, ['title' => 'Besloten vergadering', 'lifecycle' => 'closed', 'governanceBody' => self::BODY, 'relations' => [['schema' => 'governance-body', 'id' => self::BODY]], 'securityClassification' => 'geheim']);
		$this->put('decision', self::u('dec-item'), ['title' => 'Motie groen dak', 'decisionType' => 'motion', 'agendaItem' => self::u('ai-begroting'), 'securityClassification' => 'vertrouwelijk']);
		$secret = $this->service()->formForMeeting(meetingId: self::MEETING);
		self::assertSame('geheim', $secret['securityClassification']);
		self::assertArrayNotHasKey('classificationWarning', $secret);
	}//end testALessRestrictiveDossierWarnsNamingTheMember()

	/**
	 * Gathering a forming dossier again picks up records added since.
	 *
	 * @return void
	 */
	public function testAssemblingAFormingDossierPicksUpNewRecords(): void {
		$service = $this->service();
		$dossier = $service->formForMeeting(meetingId: self::MEETING);
		$this->put('decision', self::u('dec-late'), ['title' => 'Later toegevoegd', 'decisionType' => 'amendment', 'meeting' => self::MEETING]);

		$again = $service->assemble(dossierId: $dossier['id']);

		self::assertContains(self::u('dec-late'), $again['decisions']);
		self::assertSame('forming', $again['lifecycle']);
		self::assertValidDossier(dossier: $this->saves[1][1]);
	}//end testAssemblingAFormingDossierPicksUpNewRecords()

	/**
	 * Only the meeting's chair or secretary, or an administrator, forms or
	 * closes its dossier.
	 *
	 * @return void
	 */
	public function testOnlyTheMeetingsStaffOrAnAdminActs(): void {
		$this->uid = 'raadslid';
		$service = $this->service();
		try {
			$service->formForMeeting(meetingId: self::MEETING);
			self::fail('a member who is not chair or secretary must be refused');
		} catch (AccessDeniedException) {
			self::assertSame([], $this->saves);
		}

		$this->admin = true;
		$dossier = $service->formForMeeting(meetingId: self::MEETING);
		$this->admin = false;
		$this->expectException(AccessDeniedException::class);
		$service->close(dossierId: $dossier['id'], overrideReason: null);
	}//end testOnlyTheMeetingsStaffOrAnAdminActs()

	/**
	 * An unknown meeting or dossier is a missing object, not an empty dossier.
	 *
	 * @return void
	 */
	public function testAnUnknownMeetingOrDossierIsMissing(): void {
		$service = $this->service();
		try {
			$service->formForMeeting(meetingId: 'no-such-meeting');
			self::fail('an unknown meeting must be missing');
		} catch (MissingObjectException) {
			self::assertSame([], $this->saves);
		}

		$this->expectException(MissingObjectException::class);
		$service->close(dossierId: 'no-such-dossier', overrideReason: null);
	}//end testAnUnknownMeetingOrDossierIsMissing()

	/**
	 * Nobody signed in is refused before anything is read or written.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsRefused(): void {
		$this->signedIn = false;
		$this->admin    = true;

		try {
			$this->service()->formForMeeting(meetingId: self::MEETING);
			self::fail('an anonymous caller must be refused');
		} catch (AccessDeniedException $e) {
			self::assertSame('Not signed in.', $e->getMessage());
			self::assertSame([], $this->saves);
		}
	}//end testNobodySignedInIsRefused()

	/**
	 * A meeting that is still open is a gap the refusal names.
	 *
	 * @return void
	 */
	public function testAnOpenMeetingIsAGap(): void {
		$this->store['meeting'][self::MEETING]['lifecycle'] = 'in-progress';
		$service = $this->service();
		$dossier = $service->formForMeeting(meetingId: self::MEETING);
		self::assertSame(['meeting-not-closed'], $dossier['gaps']);

		try {
			$service->close(dossierId: $dossier['id'], overrideReason: null);
			self::fail('closing with gaps and no reason must be refused');
		} catch (DossierRefusedException $refused) {
			self::assertSame(DossierRefusedException::GAPS, $refused->getReason());
			self::assertStringContainsString('the meeting is not closed', $refused->getMessage());
		}
	}//end testAnOpenMeetingIsAGap()

	/**
	 * A forming dossier whose meeting has gone is missing that meeting.
	 *
	 * @return void
	 */
	public function testAFormingDossierWhoseMeetingIsGoneIsMissing(): void {
		$this->admin = true;
		$service = $this->service();
		$dossier = $service->formForMeeting(meetingId: self::MEETING);
		unset($this->store['meeting'][self::MEETING]);

		try {
			$service->assemble(dossierId: $dossier['id']);
			self::fail('a dossier without its meeting must be missing');
		} catch (MissingObjectException $e) {
			self::assertSame('Meeting not found.', $e->getMessage());
			self::assertCount(1, $this->saves, 'nothing is written after forming');
		}
	}//end testAFormingDossierWhoseMeetingIsGoneIsMissing()
}//end class
