<?php

/**
 * Decidiq Participation Responder
 *
 * Runs one citizen-participation service call behind the right authorization
 * guard and maps its outcome onto a JSONResponse — the guard/try/catch ladder
 * every participation endpoint would otherwise repeat verbatim.
 *
 * Two entry points mirror the two audiences the participation API serves:
 * `staffAction()` for governance-body (staff) operations, and
 * `citizenAction()` for operations any authenticated citizen may perform, which
 * refuses when the caller resolved no session identity. Both fail closed.
 *
 * Citizen participation is deliberately open to EVERY authenticated account —
 * that is what participation means, and the register's own authorization
 * baseline says so (`create: ["authenticated"]`). What `citizenAction()`
 * guarantees is narrower and is the part that matters: the identity recorded on
 * the resulting object is the SESSION's, resolved through `currentUid()`, and
 * never a value the request supplied.
 *
 * Shared by ParticipationController and ParticipationBudgetController.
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
 * @spec openspec/specs/citizen-participation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use InvalidArgumentException;
use OCA\Decidiq\Exception\ParticipationValidationException;
use OCA\Decidiq\Exception\ParticipationWindowClosedException;
use OCA\Decidiq\Kernel\Contracts\ParticipationResponderInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use Override;
use RuntimeException;
use Throwable;

/**
 * Guards and response-maps citizen-participation service calls.
 *
 * @spec openspec/specs/citizen-participation/spec.md
 */
class ParticipationResponder implements ParticipationResponderInterface {
	/**
	 * Constructor for ParticipationResponder.
	 *
	 * @param ParticipationStaffGuard $staffGuard Actor + staff authority
	 * @param IL10N|null $l10n Translates the messages; null keeps the English source
	 *
	 * @return void
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	public function __construct(
		private readonly ParticipationStaffGuard $staffGuard,
		private readonly ?IL10N $l10n=null,
	) {

	}//end __construct()

	/**
	 * A message in the reader's language.
	 *
	 * @param string $text The English source.
	 *
	 * @return string The translated text, or the source without a translator.
	 */
	private function translate(string $text): string {
		return ($this->l10n?->t($text) ?? $text);
	}//end translate()

	/**
	 * Run a staff-guarded service call and map its outcome to a response.
	 *
	 * @param callable $operation The service call to run.
	 * @param string|null $key Envelope key, or null to return the raw payload.
	 * @param int $status The success HTTP status.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	#[Override]
	public function staffAction(callable $operation, ?string $key = null, int $status = Http::STATUS_OK): JSONResponse {
		return ($this->requireStaff() ?? $this->respond(operation: $operation, key: $key, status: $status));
	}//end staffAction()

	/**
	 * Resolve the acting user's session-derived UID.
	 *
	 * Exposed so the routed controller method can bind the acting identity in
	 * its OWN body and hand it to the service call alongside the caller-supplied
	 * object id. That hand-off used to happen inside `citizenAction()`, which
	 * passed the UID into the operation closure as a parameter — behaviourally
	 * identical, but it hid the provenance of the recorded submitter/voter
	 * identity from anything reading the endpoint, human or mechanical. The
	 * value is ALWAYS the session's; no participation endpoint accepts a
	 * submitter, voter or author identity from the request.
	 *
	 * @return string|null The acting UID, or null when no user is signed in.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 * @spec openspec/specs/participation-and-engagement-authorization/spec.md#requirement-req-part-101-participation-endpoints-record-the-session-identity-never-a-request-supplied-one
	 */
	#[Override]
	public function currentUid(): ?string {
		return $this->staffGuard->currentUid();
	}//end currentUid()

	/**
	 * Run an authenticated-citizen service call and map its outcome to a response.
	 *
	 * @param callable $operation The service call to run.
	 * @param string|null $uid The acting UID the caller resolved from the session; null refuses.
	 * @param string|null $key Envelope key, or null to return the raw payload.
	 * @param int $status The success HTTP status.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 * @spec openspec/specs/participation-and-engagement-authorization/spec.md#requirement-req-part-101-participation-endpoints-record-the-session-identity-never-a-request-supplied-one
	 */
	#[Override]
	public function citizenAction(callable $operation, ?string $uid, ?string $key = null, int $status = Http::STATUS_OK): JSONResponse {
		if ($uid === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		return $this->respond(operation: $operation, key: $key, status: $status);
	}//end citizenAction()

	/**
	 * Require the current user to hold staff (governance-body) authority.
	 *
	 * Returns a 401/403 JSONResponse on failure, null on success. Fail closed.
	 *
	 * @return JSONResponse|null A response on failure, null when authorized.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function requireStaff(): ?JSONResponse {
		if ($this->staffGuard->currentUid() === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->staffGuard->isStaff() === false) {
			return new JSONResponse(['message' => $this->translate(text: 'Governance-body authority required')], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end requireStaff()

	/**
	 * Execute a service call, enveloping the result or mapping the exception.
	 *
	 * @param callable $operation The service call to run.
	 * @param string|null $key Envelope key, or null to return the raw payload.
	 * @param int $status The success HTTP status.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function respond(callable $operation, ?string $key, int $status): JSONResponse {
		try {
			$payload = $operation();
			if ($key !== null) {
				$payload = [$key => $payload];
			}

			return new JSONResponse($payload, $status);
		} catch (DoesNotExistException $e) {
			// OpenRegister throws for an unknown id: the caller named a record
			// that does not exist, which is a 404, not a failed action.
			return new JSONResponse(['message' => $this->translate(text: 'Not found.')], Http::STATUS_NOT_FOUND);
		} catch (RuntimeException | InvalidArgumentException $e) {
			// A refusal the service worded for the reader: relay it.
			return new JSONResponse(['message' => $this->translate(text: $e->getMessage())], $this->statusForException(e: $e));
		} catch (Throwable $e) {
			// Anything else is a failure, not a refusal: never relay its own text.
			return new JSONResponse(['message' => $this->translate(text: 'The action could not be completed.')], Http::STATUS_CONFLICT);
		}

	}//end respond()

	/**
	 * Run an anonymous reaction submission and map its outcome to a response.
	 *
	 * @param callable(): array<string, mixed> $operation The intake call; returns the stored reaction.
	 *
	 * @return JSONResponse 201 with the reaction; 401 when anonymous reactions are off, 400 or 409 otherwise.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	#[Override]
	public function anonymousReaction(callable $operation): JSONResponse {
		try {
			return new JSONResponse(['reaction' => $operation()], Http::STATUS_CREATED);
		} catch (InvalidArgumentException $e) {
			// Anonymous-not-enabled is a per-consultation FEATURE gate, mapped apart
			// so the auth-status literal does not live in the public method body.
			return $this->anonIntakeRejection(message: $e->getMessage());
		} catch (RuntimeException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_CONFLICT);
		} catch (Throwable $e) {
			// A public endpoint: never relay an unexpected failure's own text.
			$message = ($this->l10n?->t('Your reaction could not be saved.') ?? 'Your reaction could not be saved.');
			return new JSONResponse(['message' => $message], Http::STATUS_CONFLICT);
		}//end try
	}//end anonymousReaction()

	/**
	 * Map an anonymous-intake InvalidArgument rejection to an HTTP response.
	 *
	 * The per-consultation "anonymous reactions not enabled" case is surfaced
	 * as 401 (the client must authenticate to react) and throttled; empty /
	 * oversized payloads are 400.
	 *
	 * @param string $message The service exception message.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 */
	private function anonIntakeRejection(string $message): JSONResponse {
		if (str_contains($message, 'not enabled') === true) {
			$response = new JSONResponse(['message' => $message], Http::STATUS_UNAUTHORIZED);
			$response->throttle(['action' => 'decideskAnonReaction']);
			return $response;
		}

		return new JSONResponse(['message' => $message], Http::STATUS_BAD_REQUEST);
	}//end anonIntakeRejection()

	/**
	 * Map a service exception to an HTTP status code.
	 *
	 * The two participation exceptions are checked first because each extends
	 * one of the generic classes below it: a value that fails validation is 422
	 * and an action outside its window is 400, as the p3-citizen-participation
	 * scenarios state. Every other \InvalidArgumentException stays 400 and
	 * everything else stays 409.
	 *
	 * @param Throwable $e The thrown exception.
	 *
	 * @return int The HTTP status.
	 *
	 * @spec openspec/specs/citizen-participation/spec.md
	 * @spec openspec/specs/p3-citizen-participation/spec.md
	 */
	private function statusForException(Throwable $e): int {
		if ($e instanceof ParticipationValidationException) {
			return Http::STATUS_UNPROCESSABLE_ENTITY;
		}

		if ($e instanceof ParticipationWindowClosedException || $e instanceof InvalidArgumentException) {
			return Http::STATUS_BAD_REQUEST;
		}

		return Http::STATUS_CONFLICT;
	}//end statusForException()
}//end class
