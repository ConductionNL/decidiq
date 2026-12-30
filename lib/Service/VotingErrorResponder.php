<?php

/**
 * Decidiq Voting Error Responder
 *
 * Maps the exceptions the voting services raise onto the HTTP responses the
 * voting endpoints return. Each endpoint declares which mapping it wants by
 * choosing a method, so the controller carries no catch clauses of its own and
 * the status-code contract of every endpoint lives in one place.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/voting-system/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use InvalidArgumentException;
use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Exception\NotFoundException;
use OCA\Decidiq\Kernel\Contracts\VotingErrorResponderInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use Override;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Exception-to-JSONResponse mapping for the voting endpoints.
 *
 * @spec openspec/specs/voting-system/spec.md
 *
 * @psalm-api Reached through VotingErrorResponderInterface, so psalm sees no caller of its public methods.
 */
class VotingErrorResponder implements VotingErrorResponderInterface {
	/**
	 * Constructor for VotingErrorResponder.
	 *
	 * @param LoggerInterface $logger The logger
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @return void
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly ?IL10N $l10n=null,
	) {

	}//end __construct()

	/**
	 * A refusal in the reader's language. A sentence without a catalogue entry
	 * stays English.
	 *
	 * @param Throwable $e The refusal.
	 *
	 * @return string
	 */
	private function refusal(Throwable $e): string {
		$text = $e->getMessage();
		return ($this->l10n?->t($text) ?? $text);
	}//end refusal()

	/**
	 * Run the operation, turning a refusal into a 400.
	 *
	 * @param callable(): JSONResponse $operation The endpoint body
	 *
	 * @return JSONResponse The operation's response, or a 400 carrying the refusal message
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	#[Override]
	public function badRequest(callable $operation): JSONResponse {
		try {
			return $operation();
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $this->refusal(e: $e)], Http::STATUS_BAD_REQUEST);
		} catch (RuntimeException $e) {
			return new JSONResponse(['message' => $this->refusal(e: $e)], Http::STATUS_BAD_REQUEST);
		}

	}//end badRequest()

	/**
	 * Run the operation, distinguishing an unknown round from a refusal.
	 *
	 * A refusal whose message names a missing object is a 404; every other
	 * refusal is a client error.
	 *
	 * @param callable(): JSONResponse $operation The endpoint body
	 *
	 * @return JSONResponse The operation's response, or a 404 / 400
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	#[Override]
	public function badRequestOrNotFound(callable $operation): JSONResponse {
		try {
			return $operation();
		} catch (RuntimeException $e) {
			if (str_contains($e->getMessage(), 'not found') === true) {
				return new JSONResponse(['message' => $this->refusal(e: $e)], Http::STATUS_NOT_FOUND);
			}

			return new JSONResponse(['message' => $this->refusal(e: $e)], Http::STATUS_BAD_REQUEST);
		}

	}//end badRequestOrNotFound()

	/**
	 * Run the operation, mapping a validation error to 400 and a missing target to 404.
	 *
	 * @param callable(): JSONResponse $operation The endpoint body
	 *
	 * @return JSONResponse The operation's response, or a 400 / 404
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	#[Override]
	public function invalidOrMissing(callable $operation): JSONResponse {
		try {
			return $operation();
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['message' => $this->refusal(e: $e)], Http::STATUS_BAD_REQUEST);
		} catch (RuntimeException $e) {
			return new JSONResponse(['message' => $this->refusal(e: $e)], Http::STATUS_NOT_FOUND);
		}

	}//end invalidOrMissing()

	/**
	 * Run the operation, logging any failure and returning an opaque 500.
	 *
	 * The exception message is deliberately not surfaced to the caller — it is
	 * written to the log with the supplied context instead.
	 *
	 * @param callable(): JSONResponse $operation The endpoint body
	 * @param string $logMessage The message to log on failure
	 * @param array<string, mixed> $context The log context
	 * @param string $response The message to return to the caller
	 *
	 * @return JSONResponse The operation's response, or an opaque 500
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	#[Override]
	public function internalError(callable $operation, string $logMessage, array $context, string $response): JSONResponse {
		try {
			return $operation();
		} catch (Throwable $e) {
			$this->logger->error($logMessage, array_merge($context, ['error' => $e->getMessage()]));

			return new JSONResponse(['message' => $response], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

	}//end internalError()
	/**
	 * Run the operation, mapping an access refusal to 403, a missing object to
	 * 404 and any other refusal to 400, each with the exception's own message.
	 *
	 * @param callable(): JSONResponse $operation The endpoint body
	 *
	 * @return JSONResponse The operation's response, or a 403 / 404 / 400
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-002-each-entitled-member-answers-from-the-decision-page
	 */
	#[Override]
	public function forbiddenMissingOrRefused(callable $operation): JSONResponse {
		try {
			return $operation();
		} catch (AccessDeniedException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (NotFoundException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		} catch (InvalidArgumentException | RuntimeException $e) {
			return new JSONResponse(['message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

	}//end forbiddenMissingOrRefused()

	/**
	 * The 403 for a signed-in user without a participant profile, in the reader's language.
	 *
	 * @return JSONResponse The 403 refusal
	 *
	 * @spec openspec/specs/voting-system/spec.md
	 */
	#[Override]
	public function noParticipant(): JSONResponse {
		$message = ($this->l10n?->t('No participant profile was found for you.') ?? 'No participant profile was found for you.');
		return new JSONResponse(['message' => $message], Http::STATUS_FORBIDDEN);
	}//end noParticipant()
}//end class
