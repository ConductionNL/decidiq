<?php

/**
 * Decidiq Recording Controller
 *
 * Plays the meeting recording a transcript was made from, seekable, so a
 * member can jump to the moment an agenda item started.
 *
 * @category Controller
 * @package  OCA\Decidiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/meeting-transcription/spec.md#requirement-req-lrj-001-jump-to-an-item-in-the-recording
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Exception\MissingObjectException;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\RecordingRangeInterface;
use OCA\Decidiq\Kernel\Contracts\TranscriptionStaffGuardInterface;
use OCA\Decidiq\Kernel\Contracts\TranscriptRepositoryInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\StreamResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Streams a meeting recording with byte ranges.
 *
 * @spec openspec/specs/meeting-transcription/spec.md#requirement-req-lrj-001-jump-to-an-item-in-the-recording
 */
class RecordingController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request
	 * @param TranscriptionStaffGuardInterface $guard Who may listen
	 * @param TranscriptRepositoryInterface $repository Transcripts and their source files
	 * @param RecordingRangeInterface $range Byte ranges for the player
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 *
	 * @spec openspec/specs/meeting-transcription/spec.md#requirement-req-lrj-001-jump-to-an-item-in-the-recording
	 */
	public function __construct(
		IRequest $request,
		private readonly TranscriptionStaffGuardInterface $guard,
		private readonly TranscriptRepositoryInterface $repository,
		private readonly RecordingRangeInterface $range,
		private readonly ?IL10N $l10n=null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * A refusal in the reader's language.
	 *
	 * @param string $text The English source.
	 *
	 * @return string The translated text, or the source without a translator.
	 */
	private function translate(string $text): string {
		return ($this->l10n?->t($text) ?? $text);
	}//end translate()

	/**
	 * Play the recording a transcript was made from.
	 *
	 * GET /api/transcripts/{transcriptId}/recording
	 *
	 * Any participant of the meeting may listen. Answers a Range request with
	 * 206 and those bytes, so the player can jump to the moment an agenda item
	 * started.
	 *
	 * @param string $transcriptId Transcript UUID.
	 *
	 * @return Response
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/meeting-transcription/spec.md#requirement-req-lrj-001-jump-to-an-item-in-the-recording
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function play(string $transcriptId): Response {
		$denied = $this->guard->forTranscriptListener(transcriptId: $transcriptId);
		if ($denied !== null) {
			return $denied;
		}

		try {
			$transcript = $this->repository->fetchTranscript(transcriptId: $transcriptId);
			$file = $this->repository->resolveSourceNode(path: (string)($transcript['sourceFilePath'] ?? ''));
			$size = (int)$file->getSize();
			$range = $this->range->parse(header: $this->request->getHeader('Range'), size: $size);
			if ($range === false) {
				return new Response(Http::STATUS_REQUEST_RANGE_NOT_SATISFIABLE, ['Content-Range' => 'bytes */'.$size]);
			}

			return $this->streamed(file: $file, range: $range);
		} catch (MissingObjectException | \RuntimeException | \OCP\Files\NotFoundException $e) {
			return new JSONResponse(['message' => $this->translate(text: 'The recording could not be found.')], Http::STATUS_NOT_FOUND);
		}//end try
	}//end play()

	/**
	 * The recording, whole (200) or the requested byte range (206).
	 *
	 * @param \OCP\Files\File      $file  The recording file
	 * @param array{int, int}|null $range The first and last byte asked for, or null for all
	 *
	 * @return StreamResponse
	 *
	 * @spec openspec/specs/meeting-transcription/spec.md#requirement-req-lrj-001-jump-to-an-item-in-the-recording
	 */
	private function streamed($file, ?array $range): StreamResponse {
		$size = (int)$file->getSize();
		[$first, $last] = ($range ?? [0, ($size - 1)]);
		$headers = [
			'Content-Type' => $file->getMimeType(),
			'Content-Length' => (string)($last - $first + 1),
			'Accept-Ranges' => 'bytes',
		];
		$status = Http::STATUS_OK;
		if ($range !== null) {
			$status = Http::STATUS_PARTIAL_CONTENT;
			$headers['Content-Range'] = 'bytes '.$first.'-'.$last.'/'.$size;
		}

		return new StreamResponse($this->bytes(file: $file, span: [$first, $last]), $status, $headers);
	}//end streamed()

	/**
	 * A seekable copy of the bytes first..last of the recording.
	 *
	 * @param \OCP\Files\File $file The recording file
	 * @param array{int, int}  $span The first and last byte
	 *
	 * @return resource|false
	 *
	 * @spec openspec/specs/meeting-transcription/spec.md#requirement-req-lrj-001-jump-to-an-item-in-the-recording
	 */
	private function bytes($file, array $span) {
		[$first, $last] = $span;
		$stream = $file->fopen('r');
		if ($first > 0) {
			fseek($stream, $first);
		}

		$body = fopen('php://temp', 'w+');
		stream_copy_to_stream($stream, $body, ($last - $first + 1));
		rewind($body);
		return $body;
	}//end bytes()
}//end class
