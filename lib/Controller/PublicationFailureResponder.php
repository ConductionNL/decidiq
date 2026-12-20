<?php

/**
 * Decidiq Publication Failure Responder
 *
 * Turns a failed publish, withdraw or rectify call into the answer
 * PublicationController gives: a status of its own for a known failure,
 * else a 500 that leaks no detail.
 *
 * @category Controller
 * @package  OCA\Decidiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/public-publication/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use InvalidArgumentException;
use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Exception\ConfidentialityUnreadableException;
use OCA\Decidiq\Exception\MissingObjectException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use Throwable;

/**
 * The answer for a failed publication service call.
 *
 * @spec openspec/specs/public-publication/spec.md
 */
final class PublicationFailureResponder {

	/**
	 * Publish and rectify failures with a status of their own, checked in order.
	 *
	 * @var array<class-string<Throwable>, int>
	 */
	public const PUBLISH = [
		AccessDeniedException::class => Http::STATUS_UNPROCESSABLE_ENTITY,
		MissingObjectException::class => Http::STATUS_NOT_FOUND,
		ConfidentialityUnreadableException::class => Http::STATUS_SERVICE_UNAVAILABLE,
	];

	/**
	 * Withdraw failures with a status of their own, checked in order.
	 *
	 * @var array<class-string<Throwable>, int>
	 */
	public const WITHDRAW = [
		MissingObjectException::class => Http::STATUS_NOT_FOUND,
		InvalidArgumentException::class => Http::STATUS_UNPROCESSABLE_ENTITY,
	];

	/**
	 * Constructor.
	 *
	 * @param IL10N|null $l10n Translates the messages; null keeps the English source.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	public function __construct(
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * The first matching failure class's status with the failure's message,
	 * else a 500 that leaks no detail.
	 *
	 * @param Throwable                           $failure  The failure.
	 * @param array<class-string<Throwable>, int> $statuses Statuses by failure class, checked in order.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	public function respond(Throwable $failure, array $statuses): JSONResponse {
		foreach ($statuses as $class => $status) {
			if ($failure instanceof $class) {
				$message = $failure->getMessage();
				if ($failure instanceof ConfidentialityUnreadableException
					|| $failure instanceof AccessDeniedException
					|| $failure instanceof MissingObjectException
				) {
					// Literal sentences from AgendaPapers, ConfidentialityRestrictions and
					// PublicationEligibilityService; a runtime-built one stays English.
					$message = $this->translate(text: $message);
				}

				return new JSONResponse(['message' => $message], $status);
			}
		}

		return new JSONResponse(['message' => $this->translate(text: 'Internal server error.')], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end respond()

	/**
	 * A message in the reader's language.
	 *
	 * @param string $text The English source.
	 *
	 * @return string The translated text, or the source without a translator.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	private function translate(string $text): string {
		return ($this->l10n?->t($text) ?? $text);
	}//end translate()
}//end class
