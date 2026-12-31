<?php

/**
 * Unit tests for NotificationDelegationValidator: the delegation fields of a
 * notification preference update (absent, cleared, set, refused).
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
 * @spec openspec/specs/user-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\NotificationDelegationValidator;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

final class NotificationDelegationValidatorTest extends TestCase {

	/**
	 * No delegation fields in the request: nothing changes, no error.
	 *
	 * @return void
	 */
	public function testAbsentLeavesChangesAlone(): void {
		$changes = ['taskAssigned' => false];
		$this->assertNull($this->validator(params: [])->validateDelegation($changes));
		$this->assertSame(['taskAssigned' => false], $changes);
	}//end testAbsentLeavesChangesAlone()

	/**
	 * An empty delegate clears all three fields, whatever the dates say.
	 *
	 * @return void
	 */
	public function testEmptyDelegateClearsTheDelegation(): void {
		$changes = [];
		$error = $this->validator(params: ['delegate' => '', 'delegationFrom' => 'not-a-date'])->validateDelegation($changes);
		$this->assertNull($error);
		$this->assertSame(['delegate' => null, 'delegationFrom' => null, 'delegationUntil' => null], $changes);
	}//end testEmptyDelegateClearsTheDelegation()

	/**
	 * A valid delegate with a period is collected.
	 *
	 * @return void
	 */
	public function testValidDelegationIsCollected(): void {
		$changes = [];
		$error = $this->validator(
			params: ['delegate' => 'jan.de-vries@gemeente', 'delegationFrom' => '2026-12-20', 'delegationUntil' => '2027-01-10']
		)->validateDelegation($changes);
		$this->assertNull($error);
		$this->assertSame(['delegate' => 'jan.de-vries@gemeente', 'delegationFrom' => '2026-12-20', 'delegationUntil' => '2027-01-10'], $changes);
	}//end testValidDelegationIsCollected()

	/**
	 * Only a period (no delegate) is collected without requiring an expiry; an empty bound becomes null.
	 *
	 * @return void
	 */
	public function testPeriodWithoutDelegate(): void {
		$changes = [];
		$this->assertNull($this->validator(params: ['delegationFrom' => '2026-12-20', 'delegationUntil' => ''])->validateDelegation($changes));
		$this->assertSame(['delegationFrom' => '2026-12-20', 'delegationUntil' => null], $changes);
	}//end testPeriodWithoutDelegate()

	/**
	 * Every refusal, with its message, and the changes left untouched.
	 *
	 * @return void
	 */
	public function testRefusals(): void {
		$cases = [
			'bad from'       => [['delegationFrom' => '20-12-2026'], 'Invalid delegationFrom. Expected an ISO date (YYYY-MM-DD).'],
			'bad until'      => [['delegate' => 'bob', 'delegationUntil' => '2027-1-1'], 'Invalid delegationUntil. Expected an ISO date (YYYY-MM-DD).'],
			'reversed'       => [['delegationFrom' => '2027-01-10', 'delegationUntil' => '2027-01-09'], 'Invalid delegation period: delegationUntil must not be before delegationFrom.'],
			'bad delegate'   => [['delegate' => 'bob/../x', 'delegationUntil' => '2027-01-09'], 'Invalid delegate. Expected a Nextcloud user id.'],
			'long delegate'  => [['delegate' => str_repeat('a', 65), 'delegationUntil' => '2027-01-09'], 'Invalid delegate. Expected a Nextcloud user id.'],
			'no expiry'      => [['delegate' => 'bob'], 'A delegation requires an expiry date (delegationUntil) — delegations expire automatically.'],
			'empty expiry'   => [['delegate' => 'bob', 'delegationUntil' => ''], 'A delegation requires an expiry date (delegationUntil) — delegations expire automatically.'],
		];
		foreach ($cases as $name => [$params, $message]) {
			$changes = ['kept' => true];
			$this->assertSame($message, $this->validator(params: $params)->validateDelegation($changes), $name);
			$this->assertSame(['kept' => true], $changes, $name);
		}
	}//end testRefusals()

	/**
	 * A same-day period is allowed.
	 *
	 * @return void
	 */
	public function testSameDayPeriodIsAllowed(): void {
		$changes = [];
		$this->assertNull($this->validator(params: ['delegate' => 'bob', 'delegationFrom' => '2027-01-09', 'delegationUntil' => '2027-01-09'])->validateDelegation($changes));
		$this->assertSame('2027-01-09', $changes['delegationUntil']);
	}//end testSameDayPeriodIsAllowed()

	/**
	 * A validator over a request that answers the given params (null for the rest).
	 *
	 * @param array<string, mixed> $params Request params
	 *
	 * @return NotificationDelegationValidator
	 */
	private function validator(array $params): NotificationDelegationValidator {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key): mixed => ($params[$key] ?? null));
		return new NotificationDelegationValidator(request: $request);
	}//end validator()
}//end class
