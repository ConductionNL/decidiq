<?php

/**
 * Unit tests for the small request value objects: AuthorityRequest,
 * DecisionWithdrawalRequest and RosterSeat.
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
 * @spec openspec/specs/decision-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Decidiq\Service\AuthorityRequest;
use OCA\Decidiq\Service\DecisionWithdrawalRequest;
use OCA\Decidiq\Service\RosterSeat;
use PHPUnit\Framework\TestCase;

final class ServiceRequestValueObjectsTest extends TestCase {

	/**
	 * AuthorityRequest carries what it was given, a null amount included.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-delegated-authority-check/specs/delegatie-mandaatregister/spec.md
	 */
	public function testAuthorityRequestCarriesItsFields(): void {
		$moment = new DateTimeImmutable('2026-12-19T10:00:00Z');
		$request = new AuthorityRequest(actor: 'alice', act: 'sign-contract', amount: 2500.5, moment: $moment);
		$this->assertSame('alice', $request->actor);
		$this->assertSame('sign-contract', $request->act);
		$this->assertSame(2500.5, $request->amount);
		$this->assertSame($moment, $request->moment);

		$this->assertNull((new AuthorityRequest(actor: 'bob', act: 'approve', amount: null, moment: $moment))->amount);
	}//end testAuthorityRequestCarriesItsFields()

	/**
	 * DecisionWithdrawalRequest carries what it was given, without a user included.
	 *
	 * @return void
	 */
	public function testDecisionWithdrawalRequestCarriesItsFields(): void {
		$request = new DecisionWithdrawalRequest(decisionId: 'd-1', withdrawnBy: 'chair', reason: 'Superseded', currentUserId: 'alice');
		$this->assertSame('d-1', $request->decisionId);
		$this->assertSame('chair', $request->withdrawnBy);
		$this->assertSame('Superseded', $request->reason);
		$this->assertSame('alice', $request->currentUserId);

		$this->assertNull((new DecisionWithdrawalRequest(decisionId: 'd-2', withdrawnBy: 'x', reason: 'r', currentUserId: null))->currentUserId);
	}//end testDecisionWithdrawalRequestCarriesItsFields()

	/**
	 * A RosterSeat defaults to the member role and keeps a role set later.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governance-body-events/spec.md
	 */
	public function testRosterSeatDefaultsToMember(): void {
		$seat = new RosterSeat(bodyId: 'board', personId: 'p-1');
		$this->assertSame('board', $seat->bodyId);
		$this->assertSame('p-1', $seat->personId);
		$this->assertSame('member', $seat->role);

		$seat->role = 'chair';
		$this->assertSame('chair', $seat->role);
	}//end testRosterSeatDefaultsToMember()
}//end class
