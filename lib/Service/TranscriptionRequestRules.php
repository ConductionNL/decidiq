<?php

/**
 * Decidiq Transcription Request Rules
 *
 * The preconditions a transcription request must meet.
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
 * @spec openspec/specs/meeting-transcription/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DomainException;
use InvalidArgumentException;
use OCP\IL10N;

/**
 * Server-side refusals for attaching a transcription source and for submitting
 * a transcript; TranscriptionService calls them before it touches anything.
 *
 * @spec openspec/specs/meeting-transcription/spec.md
 */
class TranscriptionRequestRules {

	/**
	 * Constructor.
	 *
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @spec openspec/specs/meeting-transcription/spec.md
	 */
	public function __construct(
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * Refuse an attach request whose source type, path or consent is invalid.
	 *
	 * @param string $sourceType   Source type (`talk-recording`|`uploaded-file`).
	 * @param string $sourcePath   Path of the source file in the meeting folder.
	 * @param string $confirmedBy  Nextcloud UID confirming consent.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When source type/path or consent is invalid (code 422).
	 *
	 * @spec openspec/specs/meeting-transcription/spec.md
	 */
	public function assertAttachable(string $sourceType, string $sourcePath, string $confirmedBy): void {
		if (in_array($sourceType, ['talk-recording', 'uploaded-file'], true) === false) {
			throw new InvalidArgumentException('Invalid source type.', 422);
		}

		if (trim($sourcePath) === '') {
			throw new InvalidArgumentException($this->translate(text: 'A source file path is required.'), 422);
		}

		if (trim($confirmedBy) === '') {
			throw new InvalidArgumentException($this->translate(text: 'A consent confirmation is required.'), 422);
		}
	}//end assertAttachable()

	/**
	 * Refuse a submit without a recorded consent or without a provider.
	 *
	 * @param array<string,mixed> $transcript        The Transcript object.
	 * @param callable            $providerAvailable Answers whether a speech-to-text provider is available; only asked once consent is recorded.
	 *
	 * @return void
	 *
	 * @throws DomainException When consent is missing (code 422) or no provider (code 503).
	 *
	 * @spec openspec/specs/meeting-transcription/spec.md
	 */
	public function assertSubmittable(array $transcript, callable $providerAvailable): void {
		$consent = ($transcript['consent'] ?? null);
		if (is_array($consent) === false || trim((string)($consent['confirmedBy'] ?? '')) === '') {
			throw new DomainException($this->translate(text: 'Consent is required before a transcription can be requested.'), 422);
		}

		if ($providerAvailable() === false) {
			throw new DomainException($this->translate(text: 'No speech-to-text provider is available on this server.'), 503);
		}
	}//end assertSubmittable()

	/**
	 * Translate a refusal, falling back to the English source.
	 *
	 * @param string $text The English source string.
	 *
	 * @return string The refusal in the reader's language.
	 */
	private function translate(string $text): string {
		return ($this->l10n?->t($text) ?? $text);
	}//end translate()
}//end class
