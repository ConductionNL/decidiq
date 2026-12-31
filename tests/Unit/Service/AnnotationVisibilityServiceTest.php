<?php

/**
 * The annotation visibility rules in isolation: who reads an annotation,
 * who may change it, which shares an author may choose, and how factions
 * are resolved from people and memberships (ended memberships and
 * faction-less memberships ignored, results cached per request).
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
 * @spec openspec/changes/archive/2026-11-29-document-annotations/specs/document-annotations/spec.md#requirement-req-ann-002-visibility-is-private-by-default-and-enforced-server-side
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTime;
use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Exception\AnnotationRefusedException;
use OCA\Decidiq\Kernel\Contracts\ParticipantResolverInterface;
use OCA\Decidiq\Service\AnnotationVisibilityService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Decidiq\Service\AnnotationVisibilityService::class)]
#[UsesClass(\OCA\Decidiq\Exception\AccessDeniedException::class)]
#[UsesClass(\OCA\Decidiq\Exception\AnnotationRefusedException::class)]
class AnnotationVisibilityServiceTest extends TestCase {

	private const MEETING = 'meeting-1';

	/**
	 * Objects by schema slug and uuid.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	private array $store = [];

	/**
	 * Every findAll config passed to OpenRegister.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $queries = [];

	/**
	 * How many participant lookups were made.
	 *
	 * @var integer
	 */
	private int $participantCalls = 0;

	/**
	 * Whether findAll wraps its rows in a results envelope.
	 *
	 * @var boolean
	 */
	private bool $envelope = false;

	/**
	 * Seed people and memberships.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->queries = [];
		$this->participantCalls = 0;
		$this->envelope = false;
		$this->store = [
			'person' => [
				'p-alice' => ['nextcloudUserId' => 'alice'],
				'p-bob' => ['nextcloudUserId' => 'bob'],
				'p-carol' => ['nextcloudUserId' => 'carol'],
				'p-dave' => ['nextcloudUserId' => 'dave'],
				'p-erin' => ['nextcloudUserId' => 'erin'],
			],
			'membership' => [
				'm-alice' => ['person' => 'p-alice', 'faction' => 'green', 'endDate' => '2027-01-01T00:00:00+00:00'],
				'm-alice-2' => ['person' => 'p-alice', 'faction' => 'green'],
				'm-bob' => ['person' => 'p-bob', 'faction' => 'green'],
				'm-carol' => ['person' => 'p-carol'],
				'm-dave' => ['person' => 'p-dave', 'faction' => 'green', 'endDate' => '2026-01-01'],
				'm-dave-now' => ['person' => 'p-dave', 'faction' => 'blue'],
				'm-erin-today' => ['person' => 'p-erin', 'faction' => 'blue', 'endDate' => '2026-11-14'],
			],
		];
	}//end setUp()

	/**
	 * The service over the in-memory register.
	 *
	 * @param list<mixed>|null $raw Raw findAll rows to return instead of the store
	 *
	 * @return AnnotationVisibilityService
	 */
	private function service(?array $raw = null): AnnotationVisibilityService {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config = [], bool $_rbac = true, bool $_multitenancy = true) use ($raw): array {
				$this->queries[] = ['config' => $config, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				if ($raw !== null) {
					return $raw;
				}

				$filters = $config['filters'];
				$schema = (string)$filters['schema'];
				unset($filters['register'], $filters['schema']);
				$found = [];
				foreach (($this->store[$schema] ?? []) as $id => $data) {
					foreach ($filters as $field => $value) {
						if (($data[$field] ?? null) !== $value) {
							continue 2;
						}
					}

					$entity = new ObjectEntity();
					$entity->setUuid((string)$id);
					$entity->setObject($data);
					$found[] = $entity;
				}

				return $this->envelope === true ? ['results' => $found] : $found;
			}
		);

		$participants = $this->createMock(ParticipantResolverInterface::class);
		$participants->method('isParticipant')->willReturnCallback(
			function (string $meetingId, string $nextcloudUid): bool {
				$this->participantCalls++;
				return $meetingId === self::MEETING && in_array($nextcloudUid, ['alice', 'bob'], true);
			}
		);

		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('getDateTime')->willReturn(new DateTime('2026-11-14T09:00:00+00:00'));

		return new AnnotationVisibilityService(objectService: $objects, participants: $participants, timeFactory: $clock);
	}//end service()

	/**
	 * An empty user or an author-less annotation reads nothing.
	 *
	 * @return void
	 */
	public function testEmptyUserOrAuthorReadsNothing(): void {
		$service = $this->service();
		$this->assertFalse($service->canRead(['author' => 'alice', 'visibility' => 'body', 'meeting' => self::MEETING], ''));
		$this->assertFalse($service->canRead(['visibility' => 'body', 'meeting' => self::MEETING], 'bob'));
		$this->assertSame([], $this->queries);
	}//end testEmptyUserOrAuthorReadsNothing()

	/**
	 * The author always reads, even a private one; nobody else does.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-annotations/spec.md#scenario-private-annotation-invisible-to-a-colleague
	 */
	public function testAuthorReadsPrivateOthersDoNot(): void {
		$service = $this->service();
		$this->assertTrue($service->canRead(['author' => 'alice', 'visibility' => 'private'], 'alice'));
		$this->assertFalse($service->canRead(['author' => 'alice', 'visibility' => 'private'], 'bob'));
		$this->assertFalse($service->canRead(['author' => 'alice'], 'bob'));
		$this->assertFalse($service->canRead(['author' => 'alice', 'visibility' => 'unknown'], 'bob'));
	}//end testAuthorReadsPrivateOthersDoNot()

	/**
	 * A faction note reaches the author's faction, not other or ended ones.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-annotations/spec.md#scenario-faction-shared-annotation-visible-to-faction-members-only
	 */
	public function testFactionNoteReachesSharedFactionOnly(): void {
		$service = $this->service();
		$note = ['author' => 'alice', 'visibility' => 'faction'];
		$this->assertTrue($service->canRead($note, 'bob'));
		$this->assertFalse($service->canRead($note, 'carol'));
		$this->assertFalse($service->canRead($note, 'dave'));
		$this->assertFalse($service->canRead($note, 'nobody'));
	}//end testFactionNoteReachesSharedFactionOnly()

	/**
	 * A body note reaches participants of its meeting and needs a meeting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-annotations/spec.md#scenario-body-shared-annotation-visible-to-the-whole-body
	 */
	public function testBodyNoteReachesParticipantsAndCaches(): void {
		$service = $this->service();
		$note = ['author' => 'alice', 'visibility' => 'body', 'meeting' => self::MEETING];
		$this->assertTrue($service->canRead($note, 'bob'));
		$this->assertTrue($service->canRead($note, 'bob'));
		$this->assertFalse($service->canRead($note, 'carol'));
		$this->assertSame(2, $this->participantCalls);

		$this->assertFalse($service->canRead(['author' => 'alice', 'visibility' => 'body'], 'bob'));
		$this->assertSame(2, $this->participantCalls);
	}//end testBodyNoteReachesParticipantsAndCaches()

	/**
	 * Only the author passes assertAuthor.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-annotations/spec.md#scenario-non-author-cannot-modify-a-shared-annotation
	 */
	public function testAssertAuthor(): void {
		$service = $this->service();
		$service->assertAuthor(['author' => 'alice'], 'alice');

		foreach ([[['author' => 'alice'], 'bob'], [['author' => ''], ''], [[], '']] as [$annotation, $user]) {
			try {
				$service->assertAuthor($annotation, $user);
				$this->fail('Expected a refusal.');
			} catch (AccessDeniedException $e) {
				$this->assertSame('Only the author can change this annotation.', $e->getMessage());
			}
		}
	}//end testAssertAuthor()

	/**
	 * Allowed shares pass; each impossible share is refused with its reason.
	 *
	 * @return void
	 */
	public function testAssertMayShare(): void {
		$service = $this->service();
		$service->assertMayShare('private', 'carol', '');
		$service->assertMayShare('faction', 'alice', '');
		$service->assertMayShare('body', 'carol', self::MEETING);

		$cases = [
			['public', 'alice', self::MEETING, 'Share it privately, with your faction or with the whole body.'],
			['faction', 'carol', self::MEETING, 'You are not a member of a faction, so you cannot share with one.'],
			['body', 'alice', '', 'To share with the whole body, the document must belong to a meeting.'],
		];
		foreach ($cases as [$visibility, $user, $meeting, $message]) {
			try {
				$service->assertMayShare($visibility, $user, $meeting);
				$this->fail('Expected a refusal for ' . $visibility);
			} catch (AnnotationRefusedException $e) {
				$this->assertSame($message, $e->getMessage());
			}
		}
	}//end testAssertMayShare()

	/**
	 * A user recorded as two persons sits in the factions of both.
	 *
	 * @return void
	 */
	public function testAUserWithTwoPersonsSitsInTheFactionsOfBoth(): void {
		$this->store['person']['p-frank-1'] = ['nextcloudUserId' => 'frank'];
		$this->store['person']['p-frank-2'] = ['nextcloudUserId' => 'frank'];
		$this->store['membership']['m-frank-1'] = ['person' => 'p-frank-1', 'faction' => 'green'];
		$this->store['membership']['m-frank-2'] = ['person' => 'p-frank-2', 'faction' => 'blue'];

		$this->assertSame(['green', 'blue'], $this->service()->factionsOf('frank'));
	}//end testAUserWithTwoPersonsSitsInTheFactionsOfBoth()

	/**
	 * Factions dedupe, skip ended and faction-less memberships, keep one
	 * ending today, and are cached per user; the lookups bypass RBAC.
	 *
	 * @return void
	 */
	public function testFactionsOfResolvesAndCaches(): void {
		$service = $this->service();
		$this->assertSame([], $service->factionsOf(''));
		$this->assertSame([], $this->queries);

		$this->assertSame(['green'], $service->factionsOf('alice'));
		$this->assertSame(['blue'], $service->factionsOf('dave'));
		$this->assertSame(['blue'], $service->factionsOf('erin'));
		$this->assertSame([], $service->factionsOf('carol'));
		$this->assertFalse($service->hasFaction('carol'));
		$this->assertTrue($service->hasFaction('alice'));

		$count = count($this->queries);
		$this->assertSame(['green'], $service->factionsOf('alice'));
		$this->assertCount($count, $this->queries);

		$first = $this->queries[0];
		$this->assertFalse($first['rbac']);
		$this->assertFalse($first['multitenancy']);
		$this->assertSame(500, $first['config']['limit']);
		$this->assertSame(
			['register' => 'decidiq', 'schema' => 'person', 'nextcloudUserId' => 'alice'],
			$first['config']['filters']
		);
		$this->assertSame(
			['register' => 'decidiq', 'schema' => 'membership', 'person' => 'p-alice'],
			$this->queries[1]['config']['filters']
		);
	}//end testFactionsOfResolvesAndCaches()

	/**
	 * A results envelope is unwrapped like a bare list.
	 *
	 * @return void
	 */
	public function testResultsEnvelopeIsUnwrapped(): void {
		$this->envelope = true;
		$this->assertSame(['green'], $this->service()->factionsOf('bob'));
	}//end testResultsEnvelopeIsUnwrapped()

	/**
	 * Rows that are not entities, and persons without an id, are ignored.
	 *
	 * @return void
	 */
	public function testNonEntityRowsAndIdlessPersonsAreSkipped(): void {
		$idless = new ObjectEntity();
		$idless->setObject(['nextcloudUserId' => 'zed']);
		$service = $this->service(raw: [['id' => 'p-raw'], 'string', $idless]);
		$this->assertSame([], $service->factionsOf('zed'));
		$this->assertCount(1, $this->queries);
	}//end testNonEntityRowsAndIdlessPersonsAreSkipped()
}//end class
