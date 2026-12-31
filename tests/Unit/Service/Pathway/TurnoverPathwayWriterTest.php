<?php

/**
 * Unit tests for TurnoverPathwayWriter: the onboarding, offboarding and Person
 * records a confirmed council-turnover batch writes.
 *
 * @spec openspec/changes/archive/2026-11-24-member-onboarding/specs/member-onboarding/spec.md#requirement-req-mob-009-raadswisseling-batch-orchestration-from-a-completed-member-import
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service\Pathway;

use OCA\Decidiq\Service\Pathway\TurnoverPathwayWriter;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Decidiq\Service\Pathway\TurnoverPathwayWriter::class)]
class TurnoverPathwayWriterTest extends TestCase {

	/**
	 * Every save the object service received: [schema, object].
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $saves = [];

	/**
	 * A writer whose object service answers each save with the next of $answers.
	 *
	 * @param list<ObjectEntityInterface> $answers The saved entities, in order.
	 *
	 * @return TurnoverPathwayWriter The writer.
	 */
	private function writer(array $answers): TurnoverPathwayWriter {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('saveObject')->willReturnCallback(function (array $object, ObjectSaveOptions $options) use (&$answers): ObjectEntityInterface {
			$this->assertSame('decidiq', $options->target->register);
			$this->saves[] = [(string) $options->target->schema, $object];
			return array_shift($answers);
		});

		return new TurnoverPathwayWriter($objects);
	}//end writer()

	/**
	 * A saved entity with a uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ObjectEntityInterface The entity.
	 */
	private function entity(string $uuid): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getUuid')->willReturn($uuid);
		return $entity;
	}//end entity()

	/**
	 * A joining suggestion.
	 *
	 * @param array<string, mixed> $overrides Field overrides.
	 *
	 * @return array<string, mixed> The suggestion.
	 */
	private static function joining(array $overrides = []): array {
		return $overrides + [
			'personId'        => 'person-1',
			'name'            => 'Anna de Vries',
			'email'           => '',
			'nextcloudUserId' => 'avries',
			'role'            => 'raadslid',
			'batch'           => 'Raadswisseling 2026',
		];
	}//end joining()

	public function testAnOnboardingForAKnownPersonOpensEveryStepAndLinksTheAccount(): void {
		$id = $this->writer([$this->entity('onb-1')])->createOnboarding('body-1', self::joining());

		$this->assertSame('onb-1', $id);
		$this->assertCount(1, $this->saves);
		[$schema, $record] = $this->saves[0];
		$this->assertSame('member-onboarding', $schema);
		$this->assertSame('person-1', $record['person']);
		$this->assertSame('body-1', $record['targetBody']);
		$this->assertSame('raadslid', $record['targetRole']);
		$this->assertSame('council-turnover-batch', $record['trigger']);
		$this->assertSame('Raadswisseling 2026', $record['batch']);
		$this->assertSame('started', $record['lifecycle']);
		$this->assertSame('avries', $record['ncAccount']);
		$this->assertSame(
			['installation', 'account-linking', 'assign-groups', 'induction-pack', 'ancillary-positions-intake'],
			array_column($record['steps'], 'stepType')
		);
		$this->assertSame(['open'], array_values(array_unique(array_column($record['steps'], 'status'))));
		$this->assertSame([true, true, true, false, false], array_column($record['steps'], 'mandatory'));
	}//end testAnOnboardingForAKnownPersonOpensEveryStepAndLinksTheAccount()

	public function testAJoiningPersonWithoutARecordGetsOneWithOnlyTheirFilledFields(): void {
		$person = new ObjectEntity();
		$person->setObject(['id' => 'person-new']);

		$id = $this->writer([$person, $this->entity('onb-2')])
			->createOnboarding('body-1', self::joining(['personId' => '', 'nextcloudUserId' => '']));

		$this->assertSame('onb-2', $id);
		$this->assertSame('person', $this->saves[0][0]);
		$this->assertSame(['name' => 'Anna de Vries'], $this->saves[0][1]);
		$this->assertSame('person-new', $this->saves[1][1]['person']);
		$this->assertArrayNotHasKey('ncAccount', $this->saves[1][1]);
	}//end testAJoiningPersonWithoutARecordGetsOneWithOnlyTheirFilledFields()

	public function testASerialisedSaveWithoutIdFallsBackToItsUuidKey(): void {
		$person = new ObjectEntity();
		$person->setObject(['uuid' => 'person-by-uuid']);

		$this->writer([$person, $this->entity('onb-3')])->createOnboarding('body-1', self::joining(['personId' => '']));

		$this->assertSame('person-by-uuid', $this->saves[1][1]['person']);
		$this->assertSame(['name' => 'Anna de Vries', 'nextcloudUserId' => 'avries'], $this->saves[0][1]);
	}//end testASerialisedSaveWithoutIdFallsBackToItsUuidKey()

	public function testASaveWithNoIdentifierAnswersAnEmptyId(): void {
		$blank = $this->entity('');

		$this->assertSame('', $this->writer([$blank])->createOnboarding('body-1', self::joining()));
	}//end testASaveWithNoIdentifierAnswersAnEmptyId()

	public function testAnOffboardingCarriesTheMembershipEndAndOpensEveryStep(): void {
		$id = $this->writer([$this->entity('off-1')])->createOffboarding('body-1', [
			'personId'     => 'person-9',
			'membershipId' => 'mem-9',
			'batch'        => 'Raadswisseling 2026',
			'endDate'      => '2026-12-31',
			'endReason'    => 'term-ended',
		]);

		$this->assertSame('off-1', $id);
		[$schema, $record] = $this->saves[0];
		$this->assertSame('member-offboarding', $schema);
		$this->assertSame(
			['person' => 'person-9', 'body' => 'body-1', 'membership' => 'mem-9', 'trigger' => 'council-turnover-batch', 'batch' => 'Raadswisseling 2026', 'endDate' => '2026-12-31', 'endReason' => 'term-ended', 'lifecycle' => 'started'],
			array_diff_key($record, ['steps' => true])
		);
		$this->assertSame(['end-membership', 'revoke-groups', 'personal-data-note', 'exit-confirmation'], array_column($record['steps'], 'stepType'));
		$this->assertSame(['open', 'open', 'open', 'open'], array_column($record['steps'], 'status'));
	}//end testAnOffboardingCarriesTheMembershipEndAndOpensEveryStep()
}//end class
