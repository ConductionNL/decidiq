<?php

/**
 * Unit tests for the remaining RosterTurnoverService paths.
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
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-009-raadswisseling-batch-orchestration-from-a-completed-member-import
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTime;
use OCA\Decidiq\Service\Pathway\PathwaySteps;
use OCA\Decidiq\Service\Pathway\RosterMatcher;
use OCA\Decidiq\Service\Pathway\TurnoverPathwayWriter;
use OCA\Decidiq\Service\RosterTurnoverService;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Body existence, memberships of other bodies, unidentified persons, entity rows and date formats.
 *
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-009-raadswisseling-batch-orchestration-from-a-completed-member-import
 */
#[CoversClass(RosterTurnoverService::class)]
#[UsesClass(PathwaySteps::class)]
#[UsesClass(RosterMatcher::class)]
#[UsesClass(TurnoverPathwayWriter::class)]
class RosterTurnoverServiceCoverageTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * Rows per schema served by findAll.
	 *
	 * @var array<string, list<mixed>>
	 */
	private array $data = [];

	/**
	 * Schemas read through findAll.
	 *
	 * @var list<string>
	 */
	private array $reads = [];

	/**
	 * Service under test.
	 *
	 * @var RosterTurnoverService
	 */
	private RosterTurnoverService $service;

	/**
	 * Build the service with a marking l10n.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->objects->method('findAll')->willReturnCallback(
			function (array $config): array {
				$this->reads[] = $config['filters']['schema'];
				return ($this->data[$config['filters']['schema']] ?? []);
			}
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-11-14T10:00:00+00:00'));
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => '[' . $text . ']');
		$this->service = new RosterTurnoverService(objectService: $this->objects, time: $time, l10n: $l10n);
	}//end setUp()

	/**
	 * A blank id is no body; a found one is; a missing or unreadable one is not.
	 *
	 * @return void
	 */
	public function testBodyExists(): void {
		$this->objects->method('find')->willReturnCallback(
			function (string $id): ?ObjectEntityInterface {
				if ($id === 'broken') {
					throw new \RuntimeException('db down');
				}

				return $id === 'body-1' ? $this->createMock(ObjectEntityInterface::class) : null;
			}
		);

		$this->assertFalse($this->service->bodyExists('  '));
		$this->assertTrue($this->service->bodyExists('body-1'));
		$this->assertFalse($this->service->bodyExists('body-2'));
		$this->assertFalse($this->service->bodyExists('broken'));
	}//end testBodyExists()

	/**
	 * A body without current members reads no persons by id; a membership of another body is skipped.
	 *
	 * @return void
	 */
	public function testNoCurrentMembersReadsNoPersons(): void {
		$this->data['membership'] = [['id' => 'm-x', 'person' => 'p-x', 'governanceBody' => 'body-2']];

		$result = $this->service->suggest(bodyId: 'body-1', rows: []);

		$this->assertSame([], $result['leaving']);
		$this->assertNotContains('person', $this->reads, 'No person lookup without members or roster');
	}//end testNoCurrentMembersReadsNoPersons()

	/**
	 * Entity rows are serialized, junk rows dropped, and persons without an id do not match.
	 *
	 * @return void
	 */
	public function testEntityRowsAndPersonsWithoutId(): void {
		$membership = new ObjectEntity();
		$membership->setObject(['id' => 'm-1', 'person' => 'p-1', 'governanceBody' => 'body-1', 'role' => 'member']);
		$this->data['membership'] = [$membership, 'junk'];
		$this->data['person']     = [
			['id' => 'p-1', 'name' => 'Anna', 'email' => 'anna@example.org'],
			['name' => 'Ghost', 'email' => 'eva@example.org'],
			['id' => 'p-eva', 'name' => 'Eva', 'email' => 'eva@example.org'],
		];

		$result = $this->service->suggest(bodyId: 'body-1', rows: [['name' => 'Eva', 'email' => 'eva@example.org']]);

		$this->assertSame([['membershipId' => 'm-1', 'personId' => 'p-1', 'name' => 'Anna', 'role' => 'member']], $result['leaving']);
		$this->assertCount(1, $result['joining']);
		$this->assertSame('p-eva', $result['joining'][0]['personId'], 'A person row without id does not claim the match');
	}//end testEntityRowsAndPersonsWithoutId()

	/**
	 * An end date not in YYYY-MM-DD form is refused, translated.
	 *
	 * @return void
	 */
	public function testEndDateMustBeIsoDate(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('[An end date (YYYY-MM-DD) is required for leaving members.]');

		$this->service->confirm(bodyId: 'body-1', request: ['batch' => 'b', 'leaving' => ['m-1'], 'endDate' => '01-12-2026']);
	}//end testEndDateMustBeIsoDate()

}//end class
