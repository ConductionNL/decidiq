<?php

/**
 * Tests for BudgetProposalTallyGuardListener and ProposalTallyWriteScope.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/citizen-participation/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Listener;

use OCA\Decidiq\Listener\BudgetProposalTallyGuardListener;
use OCA\Decidiq\Service\ProposalTallyWriteScope;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A submitter cannot rewrite a proposal's tally or status; Decidiq's own
 * services, an administrator and a background save can.
 */
class BudgetProposalTallyGuardListenerTest extends TestCase {

	/**
	 * The stored proposal.
	 *
	 * @var array<string, mixed>
	 */
	private const STORED = [
		'title'           => 'Speeltuin',
		'submitter'       => 'resident-1',
		'requestedAmount' => 5000,
		'status'          => 'validated',
		'votesFor'        => 3,
		'votesAgainst'    => 1,
	];

	/**
	 * The listener, acting as the given user.
	 *
	 * @param string|null $uid     The signed-in user, null for none
	 * @param bool        $isAdmin Whether that user is an administrator
	 *
	 * @return BudgetProposalTallyGuardListener
	 */
	private function listener(?string $uid='resident-1', bool $isAdmin=false): BudgetProposalTallyGuardListener {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($isAdmin);

		return new BudgetProposalTallyGuardListener(userSession: $session, groupManager: $groups);

	}//end listener()

	/**
	 * An entity carrying the row.
	 *
	 * @param array<string, mixed> $row The row
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $row): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willReturn($row);
		$entity->method('jsonSerialize')->willReturn($row);
		return $entity;

	}//end entity()

	/**
	 * An update of the stored proposal to the given values.
	 *
	 * @param array<string, mixed> $changes The new values
	 *
	 * @return ObjectUpdatingEvent
	 */
	private function update(array $changes): ObjectUpdatingEvent {
		return new ObjectUpdatingEvent($this->entity(row: array_merge(self::STORED, $changes)), $this->entity(row: self::STORED));

	}//end update()

	/**
	 * The submitter raising their own votes is refused, naming the field.
	 *
	 * @return void
	 */
	public function testSubmitterCannotRewriteVotes(): void {
		$event = $this->update(changes: ['votesFor' => 999]);
		$this->listener()->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertStringContainsString('votesFor', $event->getErrors()['message']);

	}//end testSubmitterCannotRewriteVotes()

	/**
	 * The submitter awarding their own proposal is refused.
	 *
	 * @return void
	 */
	public function testSubmitterCannotRewriteStatus(): void {
		$event = $this->update(changes: ['status' => 'awarded']);
		$this->listener()->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertStringContainsString('status', $event->getErrors()['message']);

	}//end testSubmitterCannotRewriteStatus()

	/**
	 * Editing the text, or sending the same tally back, passes.
	 *
	 * @return void
	 */
	public function testOtherFieldsAndUnchangedTallyPass(): void {
		$event = $this->update(changes: ['title' => 'Speeltuin aan de Dorpsstraat', 'votesFor' => '3']);
		$this->listener()->handle($event);

		$this->assertFalse($event->isPropagationStopped());

	}//end testOtherFieldsAndUnchangedTallyPass()

	/**
	 * A row that leaves the tally out keeps the stored one, so it passes.
	 *
	 * @return void
	 */
	public function testOmittedTallyPasses(): void {
		$row = self::STORED;
		unset($row['votesFor'], $row['votesAgainst']);
		$event = new ObjectUpdatingEvent($this->entity(row: $row), $this->entity(row: self::STORED));
		$this->listener()->handle($event);

		$this->assertFalse($event->isPropagationStopped());

	}//end testOmittedTallyPasses()

	/**
	 * The services' own writes run inside the scope and pass.
	 *
	 * @return void
	 */
	public function testWriteInsideTheScopePasses(): void {
		$event    = $this->update(changes: ['votesFor' => 4, 'status' => 'awarded']);
		$listener = $this->listener();
		(new ProposalTallyWriteScope())->run(write: fn () => $listener->handle($event));

		$this->assertFalse($event->isPropagationStopped());
		$this->assertFalse((new ProposalTallyWriteScope())->isOpen());

	}//end testWriteInsideTheScopePasses()

	/**
	 * The scope closes again when the save throws.
	 *
	 * @return void
	 */
	public function testScopeClosesWhenTheWriteThrows(): void {
		try {
			(new ProposalTallyWriteScope())->run(write: function (): void {
				throw new RuntimeException('save failed');
			});
		} catch (RuntimeException) {
			// Expected.
		}

		$this->assertFalse((new ProposalTallyWriteScope())->isOpen());
		$event = $this->update(changes: ['votesFor' => 999]);
		$this->listener()->handle($event);
		$this->assertTrue($event->isPropagationStopped());

	}//end testScopeClosesWhenTheWriteThrows()

	/**
	 * An administrator and a background save (no user) may correct the tally.
	 *
	 * @return void
	 */
	public function testAdministratorAndBackgroundSavePass(): void {
		$admin = $this->update(changes: ['votesFor' => 0]);
		$this->listener(uid: 'admin', isAdmin: true)->handle($admin);
		$this->assertFalse($admin->isPropagationStopped());

		$background = $this->update(changes: ['votesFor' => 0]);
		$this->listener(uid: null)->handle($background);
		$this->assertFalse($background->isPropagationStopped());

	}//end testAdministratorAndBackgroundSavePass()

	/**
	 * Another schema, a create and an update without a stored row pass.
	 *
	 * @return void
	 */
	public function testOutOfScopeEventsPass(): void {
		$other = new ObjectUpdatingEvent(
			$this->entity(row: ['_schemaSlug' => 'decision', 'status' => 'adopted']),
			$this->entity(row: ['_schemaSlug' => 'decision', 'status' => 'draft'])
		);
		$this->listener()->handle($other);
		$this->assertFalse($other->isPropagationStopped());

		$create = new ObjectCreatingEvent($this->entity(row: array_merge(self::STORED, ['votesFor' => 999])));
		$this->listener()->handle($create);
		$this->assertFalse($create->isPropagationStopped());

		$noOld = new ObjectUpdatingEvent($this->entity(row: array_merge(self::STORED, ['votesFor' => 999])), null);
		$this->listener()->handle($noOld);
		$this->assertFalse($noOld->isPropagationStopped());

	}//end testOutOfScopeEventsPass()
}//end class
