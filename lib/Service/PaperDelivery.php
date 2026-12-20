<?php

/**
 * Decidiq Paper Delivery
 *
 * Serves a located paper for PaperController: as it is when the meeting's
 * watermark policy does not apply, otherwise only stamped with the reader's
 * name and the date. A paper that cannot be stamped is refused with the
 * reason, and no file is sent.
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
 * @spec openspec/changes/archive/2026-11-24-agenda-paper-watermark/specs/agenda-paper-watermark/spec.md#requirement-req-wmk-002-a-paper-opened-through-decidiq-carries-the-readers-name-and-the-date
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Exception\PaperStampRefusedException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Serves a paper, stamped when the meeting asks for it.
 *
 * @spec openspec/changes/archive/2026-11-24-agenda-paper-watermark/specs/agenda-paper-watermark/spec.md#requirement-req-wmk-002-a-paper-opened-through-decidiq-carries-the-readers-name-and-the-date
 */
class PaperDelivery {

	/**
	 * Constructor.
	 *
	 * @param PaperLocator    $locator Finds the paper and its meeting
	 * @param PaperStamper    $stamper The watermark policy and stamp
	 * @param LoggerInterface $logger  Logger
	 * @param RestrictedPaperViews $views Records the opening of a paper under an active restriction
	 * @param ClosedPaperReads     $reads Records the read of a paper of a non-public item
	 *
	 * @spec openspec/changes/archive/2026-11-24-agenda-paper-watermark/specs/agenda-paper-watermark/spec.md#requirement-req-wmk-002-a-paper-opened-through-decidiq-carries-the-readers-name-and-the-date
	 */
	public function __construct(
		private readonly PaperLocator $locator,
		private readonly PaperStamper $stamper,
		private readonly LoggerInterface $logger,
		private readonly RestrictedPaperViews $views,
		private readonly ClosedPaperReads $reads,
	) {
	}//end __construct()

	/**
	 * The bytes to send, or the refusal to answer with.
	 *
	 * The object was already read under the caller's own rights; a file that
	 * is not one of its papers, or is gone, is refused as not found.
	 *
	 * @param array{schema: string, objectId: string, data: array<string, mixed>, fileId: int} $located The object read, and the file
	 * @param array{uid: string, displayName: string}                                        $reader  The reader
	 *
	 * @return array{content: string, name: string, mimeType: string}|array{refusal: string, status: int}
	 *
	 * @spec openspec/changes/archive/2026-11-24-agenda-paper-watermark/specs/agenda-paper-watermark/spec.md#requirement-req-wmk-002-a-paper-opened-through-decidiq-carries-the-readers-name-and-the-date
	 * @spec openspec/specs/embargo-geheimhouding/spec.md#requirement-req-emb-007-view-audit-trail-for-stukken-under-geheimhouding
	 * @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers/specs/agenda-item-confidentiality/spec.md#requirement-req-acp-006-every-read-of-a-closed-paper-is-logged
	 */
	public function deliver(array $located, array $reader): array {
		$paper = $this->locator->locate(schema: $located['schema'], objectId: $located['objectId'], data: $located['data'], fileId: $located['fileId']);
		if ($paper === null) {
			return ['refusal' => 'Not found.', 'status' => 404];
		}

		// The opening of a paper under an active restriction is recorded
		// before a byte is read; when it cannot be, nothing is sent.
		$refused = $this->refusedOpening(paper: $paper, opening: ['reader' => $reader['uid'], 'schema' => $located['schema'], 'item' => $located['data']]);
		if ($refused !== null) {
			return ['refusal' => $refused, 'status' => 503];
		}

		return $this->contentOf(paper: $paper, reader: $reader);
	}//end deliver()

	/**
	 * Record the opening of a paper: under an active restriction, and for a
	 * closed agenda item's paper. Null when it may go ahead, else the refusal.
	 *
	 * @param array<string, mixed>                                            $paper   The located paper
	 * @param array{reader: string, schema: string, item: array<string, mixed>} $opening Who opens it, from which object
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/embargo-geheimhouding/spec.md#requirement-req-emb-007-view-audit-trail-for-stukken-under-geheimhouding
	 * @spec openspec/changes/archive/2026-11-26-agenda-item-confidential-papers/specs/agenda-item-confidentiality/spec.md#requirement-req-acp-006-every-read-of-a-closed-paper-is-logged
	 */
	private function refusedOpening(array $paper, array $opening): ?string {
		$refused = $this->views->record(readerUid: $opening['reader'], agendaItemId: $paper['agendaItemId'], fileId: $paper['fileId']);
		if ($refused !== null || $opening['schema'] !== 'agenda-item') {
			return $refused;
		}

		return $this->reads->record(
			readerUid: $opening['reader'],
			paper: ['agendaItemId' => $paper['agendaItemId'], 'item' => $opening['item'], 'fileId' => $paper['fileId'], 'name' => $paper['file']->getName()]
		);
	}//end refusedOpening()

	/**
	 * The paper's bytes: as stored, or stamped with the reader's name when the
	 * meeting asks for it.
	 *
	 * @param array<string, mixed>                    $paper  The located paper
	 * @param array{uid: string, displayName: string} $reader The reader
	 *
	 * @return array{content: string, name: string, mimeType: string}|array{refusal: string, status: int}
	 *
	 * @spec openspec/changes/archive/2026-11-24-agenda-paper-watermark/specs/agenda-paper-watermark/spec.md#requirement-req-wmk-002-a-paper-opened-through-decidiq-carries-the-readers-name-and-the-date
	 */
	private function contentOf(array $paper, array $reader): array {
		try {
			if ($this->stamper->mustStamp(meeting: $paper['meeting'], agendaItemId: $paper['agendaItemId']) === false) {
				return ['content' => $paper['file']->getContent(), 'name' => $paper['file']->getName(), 'mimeType' => $paper['file']->getMimetype()];
			}

			$input   = ['fileId' => $paper['fileId'], 'etag' => (string)$paper['file']->getEtag(), 'content' => $paper['file']->getContent()];
			$stamped = $this->stamper->stamped(meeting: $paper['meeting'], paper: $input, reader: $reader);
		} catch (PaperStampRefusedException $e) {
			return ['refusal' => $e->getMessage(), 'status' => $e->getStatus()];
		} catch (Throwable $e) {
			$this->logger->error('Decidiq: a paper could not be opened', ['fileId' => $paper['fileId'], 'exception' => $e->getMessage()]);
			return ['refusal' => 'The paper could not be opened.', 'status' => 500];
		}

		return ['content' => $stamped, 'name' => $paper['file']->getName(), 'mimeType' => 'application/pdf'];
	}//end contentOf()
}//end class
