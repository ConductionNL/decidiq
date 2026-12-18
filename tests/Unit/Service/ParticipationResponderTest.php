<?php

/**
 * Unit tests for how ParticipationResponder maps a refusal to a status.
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
 * @spec openspec/specs/p3-citizen-participation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\ParticipationValidationException;
use OCA\Decidiq\Exception\ParticipationWindowClosedException;
use OCA\Decidiq\Service\ParticipationResponder;
use OCA\Decidiq\Service\ParticipationStaffGuard;
use OCP\AppFramework\Http;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * The p3-citizen-participation scenarios fix two statuses: a value that fails
 * validation (a proposal larger than its round) is 422, and an action outside
 * its window (a deadline passed, a round not voting) is 400. Everything else
 * keeps the mapping it had.
 *
 * @spec openspec/specs/p3-citizen-participation/spec.md
 */
class ParticipationResponderTest extends TestCase {

	/**
	 * Each refusal and the status it must produce.
	 *
	 * @return array<string, array{0: \Throwable, 1: int}>
	 */
	public static function refusalProvider(): array {
		return [
			'a value failing validation is 422' => [
				new ParticipationValidationException('requestedAmount exceeds the round total amount'),
				Http::STATUS_UNPROCESSABLE_ENTITY,
			],
			'an action outside its window is 400' => [
				new ParticipationWindowClosedException('Voting is closed for this budget round'),
				Http::STATUS_BAD_REQUEST,
			],
			'any other invalid argument stays 400' => [
				new \InvalidArgumentException('Proposal title must not be empty'),
				Http::STATUS_BAD_REQUEST,
			],
			'any other refusal stays 409' => [
				new \RuntimeException('Citizen has already voted on this proposal'),
				Http::STATUS_CONFLICT,
			],
		];
	}//end refusalProvider()

	/**
	 * A refusal thrown inside a citizen action becomes the status it names,
	 * with the service's message as the body.
	 *
	 * @dataProvider refusalProvider
	 *
	 * @param \Throwable $refusal The exception the service throws.
	 * @param int $status The status the response must carry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p3-citizen-participation/spec.md
	 */
	public function testCitizenActionMapsTheRefusal(\Throwable $refusal, int $status): void {
		$responder = new ParticipationResponder(staffGuard: $this->createMock(ParticipationStaffGuard::class));

		$response = $responder->citizenAction(
			operation: static function () use ($refusal): array {
				throw $refusal;
			},
			uid: 'alice'
		);

		self::assertSame($status, $response->getStatus());
		self::assertSame(['message' => $refusal->getMessage()], $response->getData());
	}//end testCitizenActionMapsTheRefusal()

	/**
	 * A staff action is refused 401 without a user and 403 for a non-staff
	 * user, translated, and the operation never runs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	public function testAStaffActionIsRefusedWithoutStaffAuthority(): void {
		$guard = $this->createMock(originalClassName: ParticipationStaffGuard::class);
		$guard->method('currentUid')->willReturnOnConsecutiveCalls(null, 'bob');
		$guard->method('isStaff')->willReturn(false);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL:'.$text);
		$responder = new ParticipationResponder(staffGuard: $guard, l10n: $l10n);
		$operation = static function (): array {
			throw new \LogicException('The operation ran without staff authority');
		};

		$anonymous = $responder->staffAction(operation: $operation);
		self::assertSame(Http::STATUS_UNAUTHORIZED, $anonymous->getStatus());
		self::assertSame(['message' => 'Unauthorized'], $anonymous->getData());

		$citizen = $responder->staffAction(operation: $operation);
		self::assertSame(Http::STATUS_FORBIDDEN, $citizen->getStatus());
		self::assertSame(['message' => 'NL:Governance-body authority required'], $citizen->getData());
	}//end testAStaffActionIsRefusedWithoutStaffAuthority()

	/**
	 * A failure that is not a refusal never relays its own text: a staff
	 * action whose service hits an unexpected error answers 409 with a fixed
	 * sentence in the reader's language.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	public function testAnUnexpectedFailureRelaysNoInternals(): void {
		$guard = $this->createMock(originalClassName: ParticipationStaffGuard::class);
		$guard->method('currentUid')->willReturn('alice');
		$guard->method('isStaff')->willReturn(true);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL:'.$text);
		$responder = new ParticipationResponder(staffGuard: $guard, l10n: $l10n);

		$response = $responder->staffAction(
			operation: static function (): array {
				throw new \TypeError(message: 'Argument #1 ($id) must be of type string, null given in /var/www/lib/Service/X.php');
			}
		);

		self::assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		self::assertSame(expected: ['message' => 'NL:The action could not be completed.'], actual: $response->getData());
	}//end testAnUnexpectedFailureRelaysNoInternals()

	/**
	 * OpenRegister throws DoesNotExistException for an unknown id: the
	 * action answers 404 with a translated sentence, not the 409 of a
	 * failed action, and relays none of the exception's own text.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	public function testAnUnknownRecordIsNotFound(): void {
		$guard = $this->createMock(originalClassName: ParticipationStaffGuard::class);
		$guard->method('currentUid')->willReturn('alice');
		$guard->method('isStaff')->willReturn(true);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL:'.$text);
		$responder = new ParticipationResponder(staffGuard: $guard, l10n: $l10n);
		$operation = static function (): array {
			throw new \OCP\AppFramework\Db\DoesNotExistException('Object not found in magic table');
		};

		$staff = $responder->staffAction(operation: $operation, key: 'consultation');
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $staff->getStatus());
		self::assertSame(expected: ['message' => 'NL:Not found.'], actual: $staff->getData());

		$citizen = $responder->citizenAction(operation: $operation, uid: 'bob');
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $citizen->getStatus());
		self::assertSame(expected: ['message' => 'NL:Not found.'], actual: $citizen->getData());
	}//end testAnUnknownRecordIsNotFound()
}//end class
