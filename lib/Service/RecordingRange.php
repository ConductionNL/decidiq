<?php

/**
 * Decidiq Recording Range
 *
 * Reads an HTTP Range header for the meeting recording, so the browser's
 * player can seek to the moment an agenda item started.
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
 * @spec openspec/specs/meeting-transcription/spec.md#requirement-req-lrj-001-jump-to-an-item-in-the-recording
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\RecordingRangeInterface;
use Override;

/**
 * One byte range of a file, as a player asks for it.
 *
 * @spec openspec/specs/meeting-transcription/spec.md#requirement-req-lrj-001-jump-to-an-item-in-the-recording
 *
 * @psalm-api Reached through RecordingRangeInterface, so psalm sees no caller of its public methods.
 */
class RecordingRange implements RecordingRangeInterface {
	/**
	 * The byte range a Range header asks for.
	 *
	 * Serves one range: "bytes=a-", "bytes=a-b" or "bytes=-n". Anything else,
	 * several ranges included, is answered with the whole file.
	 *
	 * @param string|null $header The Range header, or null when absent
	 * @param int         $size   The file size in bytes
	 *
	 * @return array{0: int, 1: int}|null|false The first and last byte; null for the whole file; false when the range cannot be served
	 *
	 * @spec openspec/specs/meeting-transcription/spec.md#requirement-req-lrj-001-jump-to-an-item-in-the-recording
	 */
	#[Override]
	public function parse(?string $header, int $size): array|null|false {
		if ($header === null) {
			return null;
		}

		$bounds = self::boundsOf(header: $header);
		if ($bounds === null) {
			return null;
		}

		return self::rangeFor(bounds: $bounds, size: $size);
	}//end parse()

	/**
	 * The from and to of a single "bytes=a-b" range, or null for anything else.
	 *
	 * @param string $header The Range header
	 *
	 * @return array{0: string, 1: string}|null Both may be empty, never both
	 */
	private static function boundsOf(string $header): ?array {
		$matches = [];
		if (preg_match('/^bytes=(\d*)-(\d*)$/', trim($header), $matches) !== 1) {
			return null;
		}

		if ($matches[1] === '' && $matches[2] === '') {
			return null;
		}

		return [$matches[1], $matches[2]];
	}//end boundsOf()

	/**
	 * The first and last byte a range's bounds name in a file of this size.
	 *
	 * @param array{0: string, 1: string} $bounds The from and to
	 * @param int                         $size   The file size in bytes
	 *
	 * @return array{0: int, 1: int}|false False when the range starts past the end
	 */
	private static function rangeFor(array $bounds, int $size): array|false {
		[$from, $to] = $bounds;
		$last = ($size - 1);
		if ($from === '') {
			return [max(0, ($size - (int)$to)), $last];
		}

		if ((int)$from > $last) {
			return false;
		}

		$end = $last;
		if ($to !== '') {
			$end = min((int)$to, $last);
		}

		return [(int)$from, $end];
	}//end rangeFor()
}//end class
