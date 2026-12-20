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
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\StreamResponse;
use OCP\IL10N;
use OCP\IRequest;
use RuntimeException;

/**
 * Streams a meeting recording with byte ranges.
 *
 * @spec openspec/specs/meeting-transcription/spec.md#requirement-req-lrj-001-jump-to-an-item-in-the-recording
 */
class RecordingController extends Controller {
	use HttpStatuses;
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
			$slice = $this->withBody(slice: $this->slice(transcriptId: $transcriptId));
		} catch (MissingObjectException | RuntimeException | \OCP\Files\NotFoundException $e) {
			return new JSONResponse(['message' => $this->translate(text: 'The recording could not be found.')], self::STATUS_NOT_FOUND);
		}

		if ($slice instanceof Response) {
			return $slice;
		}

		return $this->respond(slice: $slice);
	}//end play()

	/**
	 * The requested byte span of the transcript's recording, or a 416
	 * response when the range cannot be satisfied.
	 *
	 * @param string $transcriptId UUID of the transcript
	 *
	 * @return Response|array{file: mixed, size: int, partial: bool, span: array{0: int, 1: int}}
	 */
	private function slice(string $transcriptId): Response|array {
		$transcript = $this->repository->fetchTranscript(transcriptId: $transcriptId);
		$file = $this->repository->resolveSourceNode(path: (string)($transcript['sourceFilePath'] ?? ''));
		$size = (int)$file->getSize();
		$range = $this->range->parse(header: $this->request->getHeader('Range'), size: $size);
		if ($range === false) {
			return new Response(self::STATUS_REQUEST_RANGE_NOT_SATISFIABLE, ['Content-Range' => 'bytes */'.$size]);
		}

		return [
			'file' => $file,
			'size' => $size,
			'partial' => ($range !== null),
			'span' => ($range ?? [0, ($size - 1)]),
		];
	}//end slice()

	/**
	 * A slice with its bytes copied into a stream; a response passes through.
	 *
	 * @param Response|array{file: mixed, size: int, partial: bool, span: array{0: int, 1: int}} $slice The slice
	 *
	 * @return Response|array{file: mixed, size: int, partial: bool, span: array{0: int, 1: int}, body: mixed}
	 */
	private function withBody(Response|array $slice): Response|array {
		if ($slice instanceof Response) {
			return $slice;
		}

		$slice['body'] = $this->copyRange(file: $slice['file'], span: $slice['span']);
		return $slice;
	}//end withBody()

	/**
	 * Copy a byte span of a file into a rewound temporary stream.
	 *
	 * @param \OCP\Files\File $file The recording
	 * @param array{0: int, 1: int} $span The first and last byte
	 *
	 * @return mixed The stream
	 */
	private function copyRange($file, array $span) {
		[$first, $last] = $span;
		$stream = $file->fopen('r');
		if ($first > 0) {
			fseek($stream, $first);
		}

		$body = fopen('php://temp', 'w+');
		stream_copy_to_stream($stream, $body, ($last - $first + 1));
		rewind($body);

		return $body;
	}//end copyRange()

	/**
	 * Stream a slice: the whole recording (200) or a range of it (206).
	 *
	 * @param array{file: mixed, size: int, partial: bool, span: array{0: int, 1: int}, body: mixed} $slice The slice
	 *
	 * @return StreamResponse
	 */
	private function respond(array $slice): StreamResponse {
		[$first, $last] = $slice['span'];
		$headers = [
			'Content-Type' => $slice['file']->getMimeType(),
			'Content-Length' => (string)($last - $first + 1),
			'Accept-Ranges' => 'bytes',
		];
		$status = self::STATUS_OK;
		if ($slice['partial'] === true) {
			$status = self::STATUS_PARTIAL_CONTENT;
			$headers['Content-Range'] = 'bytes '.$first.'-'.$last.'/'.$slice['size'];
		}

		return new StreamResponse($slice['body'], $status, $headers);
	}//end respond()
}//end class
