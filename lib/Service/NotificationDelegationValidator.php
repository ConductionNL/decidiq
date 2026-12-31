<?php

/**
 * Decidiq Notification Delegation Validator
 *
 * Reads the delegation fields (delegate, delegationFrom, delegationUntil) of
 * the notification-preference update request and validates them: an empty
 * delegate clears the delegation, a set delegate needs an ISO expiry date, and
 * the period must not run backwards.
 *
 * Split out of NotificationPreferenceRequestValidator, which carries the other
 * field categories.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/user-settings/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCP\IRequest;

/**
 * Validates and collects the delegation part of the notification-preference payload.
 *
 * @spec openspec/specs/user-settings/spec.md
 */
class NotificationDelegationValidator {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request HTTP request
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 */
	public function __construct(
		private readonly IRequest $request,
	) {

	}//end __construct()

	/**
	 * Validate + collect the delegation fields (delegate, delegationFrom, delegationUntil).
	 *
	 * An empty-string delegate clears the delegation (and its period). A set
	 * delegate requires an expiry date — the spec mandates automatic expiry,
	 * so an unbounded delegation is rejected.
	 *
	 * @param array<string, mixed> $changes Accumulated validated changes (by reference)
	 *
	 * @return string|null An error message, or null when valid/absent
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 */
	public function validateDelegation(array &$changes): ?string {
		$request = $this->delegationRequest();
		if ($request->isAbsent() === true) {
			return null;
		}

		if ($request->clears() === true) {
			$this->clearDelegation(changes: $changes);
			return null;
		}

		return $this->collectDelegation(changes: $changes, request: $request);
	}//end validateDelegation()

	/**
	 * Read the three raw delegation fields from the request.
	 *
	 * @return DelegationRequest
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 */
	private function delegationRequest(): DelegationRequest {
		return new DelegationRequest(
			delegate: $this->request->getParam('delegate'),
			from: $this->request->getParam('delegationFrom'),
			until: $this->request->getParam('delegationUntil'),
		);
	}//end delegationRequest()

	/**
	 * Clear the delegation entirely: delegate and both period bounds.
	 *
	 * @param array<string, mixed> $changes Accumulated validated changes (by reference)
	 *
	 * @return void
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 */
	private function clearDelegation(array &$changes): void {
		$changes['delegate'] = null;
		$changes['delegationFrom'] = null;
		$changes['delegationUntil'] = null;
	}//end clearDelegation()

	/**
	 * Validate a set delegation and collect its delegate and bounds.
	 *
	 * @param array<string, mixed> $changes Accumulated validated changes (by reference)
	 * @param DelegationRequest    $request The raw delegation fields
	 *
	 * @return string|null An error message, or null when valid
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 */
	private function collectDelegation(array &$changes, DelegationRequest $request): ?string {
		$error = $this->delegationError(request: $request);
		if ($error !== null) {
			return $error;
		}

		if ($request->delegate !== null) {
			$changes['delegate'] = $request->delegate;
		}

		$this->collectDelegationBound(changes: $changes, field: 'delegationFrom', value: $request->from);
		$this->collectDelegationBound(changes: $changes, field: 'delegationUntil', value: $request->until);

		return null;
	}//end collectDelegation()

	/**
	 * The first error of a set delegation: its period first, then its delegate.
	 *
	 * @param DelegationRequest $request The raw delegation fields
	 *
	 * @return string|null An error message, or null when valid
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 */
	private function delegationError(DelegationRequest $request): ?string {
		$error = $this->validateDelegationPeriod(from: $request->from, until: $request->until);
		if ($error !== null || $request->delegate === null) {
			return $error;
		}

		return $this->validateDelegate(delegate: $request->delegate, until: $request->until);
	}//end delegationError()

	/**
	 * Validate the shape and ordering of the delegation period bounds.
	 *
	 * @param mixed $from Raw delegationFrom request value
	 * @param mixed $until Raw delegationUntil request value
	 *
	 * @return string|null An error message, or null when valid/absent
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 */
	private function validateDelegationPeriod(mixed $from, mixed $until): ?string {
		$bounds = [
			'delegationFrom' => $this->periodBound(value: $from),
			'delegationUntil' => $this->periodBound(value: $until),
		];

		$error = $this->periodShapeError(bounds: $bounds);
		if ($error !== null) {
			return $error;
		}

		if ($this->periodIsReversed(bounds: $bounds) === true) {
			return 'Invalid delegation period: delegationUntil must not be before delegationFrom.';
		}

		return null;
	}//end validateDelegationPeriod()

	/**
	 * The error for the first period bound that is not an ISO date.
	 *
	 * @param array<string, string|null> $bounds Normalised bounds by field
	 *
	 * @return string|null An error message, or null when both are absent or ISO dates
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 */
	private function periodShapeError(array $bounds): ?string {
		foreach ($bounds as $field => $value) {
			if ($value !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
				return "Invalid {$field}. Expected an ISO date (YYYY-MM-DD).";
			}
		}

		return null;
	}//end periodShapeError()

	/**
	 * Whether both bounds are set and the end lies before the start.
	 *
	 * @param array<string, string|null> $bounds Normalised bounds by field
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 */
	private function periodIsReversed(array $bounds): bool {
		$start = $bounds['delegationFrom'];
		$end = $bounds['delegationUntil'];

		return $start !== null && $end !== null && $end < $start;
	}//end periodIsReversed()

	/**
	 * Normalise one raw period bound: absent/empty becomes null, anything else a string.
	 *
	 * @param mixed $value Raw request value
	 *
	 * @return string|null The bound as a string, or null when absent/empty
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 */
	private function periodBound(mixed $value): ?string {
		if ($value === null || $value === '') {
			return null;
		}

		return (string)$value;
	}//end periodBound()

	/**
	 * Validate the delegate user id and its mandatory expiry.
	 *
	 * The spec mandates automatic expiry, so an unbounded delegation is rejected.
	 *
	 * @param mixed $delegate Raw delegate request value (known to be non-empty)
	 * @param mixed $until Raw delegationUntil request value
	 *
	 * @return string|null An error message, or null when valid
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 */
	private function validateDelegate(mixed $delegate, mixed $until): ?string {
		if ($this->isUserId(value: $delegate) === false) {
			return 'Invalid delegate. Expected a Nextcloud user id.';
		}

		if ($until === null || (string)$until === '') {
			return 'A delegation requires an expiry date (delegationUntil) — delegations expire automatically.';
		}

		return null;
	}//end validateDelegate()

	/**
	 * Whether a raw value has the shape of a Nextcloud user id.
	 *
	 * @param mixed $value Raw request value
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 */
	private function isUserId(mixed $value): bool {
		return is_string($value) === true && preg_match('/^[a-zA-Z0-9_.@\- ]{1,64}$/', $value) === 1;
	}//end isUserId()

	/**
	 * Record one delegation period bound, mapping an empty string onto an explicit null.
	 *
	 * Normalisation is shared with periodBound(): by the time this runs the
	 * bound has already been accepted by validateDelegationPeriod(), so it is
	 * either absent, empty (clear), or a valid ISO date.
	 *
	 * @param array<string, mixed> $changes Accumulated validated changes (by reference)
	 * @param string $field Change key to write
	 * @param mixed $value Raw request value; null leaves $changes untouched
	 *
	 * @return void
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 */
	private function collectDelegationBound(array &$changes, string $field, mixed $value): void {
		if ($value === null) {
			return;
		}

		$changes[$field] = $this->periodBound(value: $value);

	}//end collectDelegationBound()
}//end class
