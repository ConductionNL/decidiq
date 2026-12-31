<?php

/**
 * Decidiq Board Book Renderer
 *
 * Turns a meeting's agenda into the pack PDF through filinq: the cover and
 * table of contents, one section per agenda item with its PDF attachments
 * merged in place and a bookmark per section. An attachment that cannot be
 * merged gets a placeholder page in its place and a line in the skip report;
 * it never fails the pack. When filinq can render but not merge, every
 * attachment is a placeholder and the report says why.
 *
 * @category Service
 * @package  OCA\Decidiq\Service\BoardBook
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-meeting-pack-board-book/specs/meeting-pack-board-book/spec.md#requirement-req-002-defensive-attachment-merging-with-placeholder-pages
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service\BoardBook;

use OCA\Decidiq\Support\FilinqPdf;
use Throwable;

/**
 * Renders the pack PDF, or answers null when filinq cannot render at all.
 *
 * @spec openspec/changes/archive/2026-11-29-meeting-pack-board-book/specs/meeting-pack-board-book/spec.md#requirement-req-002-defensive-attachment-merging-with-placeholder-pages
 */
class BoardBookRenderer {

	/**
	 * The largest attachment merged into a pack.
	 *
	 * @var int
	 */
	public const MAX_ATTACHMENT_BYTES = 26214400;

	/**
	 * The most attachment bytes merged into one pack.
	 *
	 * @var int
	 */
	public const MAX_PACK_BYTES = 104857600;

	/**
	 * The skip reason of every attachment when filinq cannot merge.
	 *
	 * @var string
	 */
	public const NOT_MERGED = 'merging is not available on this instance';

	/**
	 * The skip reason of a PDF that cannot be imported.
	 *
	 * @var string
	 */
	public const UNPARSABLE = 'unparsable or encrypted PDF';

	/**
	 * Constructor.
	 *
	 * @param FilinqPdf         $pdf      Renders and merges through filinq.
	 * @param BoardBookComposer $composer Composes the pages.
	 */
	public function __construct(
		private readonly FilinqPdf $pdf,
		private readonly BoardBookComposer $composer,
	) {
	}//end __construct()

	/**
	 * Render the pack.
	 *
	 * @param array<string, mixed> $meeting The meeting.
	 * @param string $bodyName The governance body's name.
	 * @param array<int, array<string, mixed>> $items The agenda items in orderNumber order.
	 * @param array<string, mixed> $attachments The attachments per item: `rows` and `nodes`, both keyed by item id.
	 *
	 * @return array{pdf: string, skipped: array<int, string>}|null Null when filinq cannot render a PDF.
	 *
	 * @spec openspec/changes/archive/2026-11-29-meeting-pack-board-book/specs/meeting-pack-board-book/spec.md#requirement-req-001-one-click-compilation-of-a-complete-meeting-pack
	 */
	public function render(array $meeting, string $bodyName, array $items, array $attachments): ?array {
		$title = 'Vergaderbundel ' . (string)($meeting['title'] ?? '');
		$agenda = ['meeting' => $meeting, 'bodyName' => $bodyName, 'items' => $items, 'attachments' => $attachments];
		[$flat, $merged] = $this->mergedPack(agenda: $agenda, title: $title);
		if ($merged !== null) {
			return ['pdf' => $merged, 'skipped' => $flat['skipped']];
		}

		$html = [];
		foreach ($flat['parts'] as $part) {
			$html[] = $part['html'];
		}

		$pdf = $this->pdf->fromHtml(html: $this->composer->document(title: $title, fragments: $html), title: $title, context: 'the meeting pack');
		if ($pdf === null) {
			return null;
		}

		return ['pdf' => $pdf, 'skipped' => $flat['skipped']];
	}//end render()

	/**
	 * The pack's plan and its merged PDF, or the plan to render as one
	 * document (merged null).
	 *
	 * One PDF the merge engine cannot import fails the whole merge. Then each
	 * attachment is tried on its own: the ones that fail are skipped with a
	 * placeholder and the rest are merged. When none merges on its own, the
	 * engine itself is unavailable and every attachment becomes a placeholder.
	 *
	 * @param array<string, mixed> $agenda The meeting, bodyName, items and attachments.
	 * @param string               $title  The document title.
	 *
	 * @return array{0: array{parts: array<int, array<string, string>>, skipped: array<int, string>, pdfs: int}, 1: string|null}
	 *
	 * @spec openspec/changes/archive/2026-11-29-meeting-pack-board-book/specs/meeting-pack-board-book/spec.md#requirement-req-001-one-click-compilation-of-a-complete-meeting-pack
	 */
	private function mergedPack(array $agenda, string $title): array {
		$flat = $this->plan(agenda: $agenda);
		if ($flat['pdfs'] === 0) {
			return [$flat, null];
		}

		$merged = $this->merged(parts: $flat['parts'], title: $title);
		if ($merged !== null) {
			return [$flat, $merged];
		}

		$unmergeable = $this->unmergeable(parts: $flat['parts']);
		if (count($unmergeable) < $flat['pdfs']) {
			$retry = $this->mergedWithout(agenda: $agenda, title: $title, unmergeable: $unmergeable);
			if ($retry !== null) {
				return $retry;
			}
		}

		// The engine cannot merge: one document with a placeholder for every attachment.
		return [$this->plan(agenda: $agenda, limits: ['notMerged' => self::NOT_MERGED]), null];
	}//end mergedPack()

	/**
	 * Plan again without the PDFs the engine cannot import, and merge that.
	 *
	 * @param array<string, mixed> $agenda      The meeting, bodyName, items and attachments.
	 * @param string               $title       The document title.
	 * @param array<string, true>  $unmergeable The PDFs to leave out, by sha1.
	 *
	 * @return array|null The plan and the merged PDF, or null when that did not work either.
	 *
	 * @spec openspec/changes/archive/2026-11-29-meeting-pack-board-book/specs/meeting-pack-board-book/spec.md#requirement-req-001-one-click-compilation-of-a-complete-meeting-pack
	 */
	private function mergedWithout(array $agenda, string $title, array $unmergeable): ?array {
		$flat   = $this->plan(agenda: $agenda, limits: ['unmergeable' => $unmergeable]);
		$merged = $this->merged(parts: $flat['parts'], title: $title);
		if ($merged !== null || $flat['pdfs'] === 0) {
			return [$flat, $merged];
		}

		return null;
	}//end mergedWithout()

	/**
	 * The attachment PDFs the merge engine cannot import on their own, by sha1.
	 *
	 * @param array<int, array<string, string>> $parts The parts in order.
	 *
	 * @return array<string, true>
	 *
	 * @spec openspec/changes/archive/2026-11-29-meeting-pack-board-book/specs/meeting-pack-board-book/spec.md#requirement-req-001-one-click-compilation-of-a-complete-meeting-pack
	 */
	private function unmergeable(array $parts): array {
		$refused = [];
		foreach ($parts as $part) {
			if (isset($part['pdf']) === false) {
				continue;
			}

			if ($this->pdf->merge(pdfs: [$part['pdf']], bookmarks: [], context: 'one meeting pack paper') === null) {
				$refused[sha1($part['pdf'])] = true;
			}
		}

		return $refused;
	}//end unmergeable()

	/**
	 * The pack as parts in order: HTML fragments (with the section's bookmark
	 * on the part that opens it) and attachment PDFs, and the skip report.
	 *
	 * @param array<string, mixed> $agenda The meeting, its body's name (bodyName), the agenda items and
	 *                                     their attachments (`rows` and `nodes`, keyed by item id).
	 * @param array<string, mixed> $limits notMerged: every attachment becomes a placeholder for this
	 *                                     reason; unmergeable: the sha1 of PDFs the engine cannot import.
	 *
	 * @return array{parts: array<int, array<string, string>>, skipped: array<int, string>, pdfs: int}
	 */
	private function plan(array $agenda, array $limits=[]): array {
		$items = $agenda['items'];
		$attachments = $agenda['attachments'];
		$frontMatter = $this->composer->frontMatter(meeting: $agenda['meeting'], bodyName: $agenda['bodyName'], items: $items);
		$run = new BoardBookPlan(frontMatter: $frontMatter);
		$bookmarks = $this->composer->bookmarks(items: $items);
		foreach ($items as $index => $item) {
			$run->openSection(html: $this->composer->section(item: $item), bookmark: $bookmarks[$index]);
			if ($this->composer->isConfidential(item: $item) === true) {
				continue;
			}

			$itemId = (string)($item['id'] ?? '');
			foreach (($attachments['rows'][$itemId] ?? []) as $position => $file) {
				$node = ($attachments['nodes'][$itemId][$position] ?? null);
				$this->place(run: $run, item: $item, attachment: ['file' => $file, 'node' => $node], limits: $limits);
			}
		}

		return $run->result();
	}//end plan()

	/**
	 * Put one attachment in the pack: its PDF, or a placeholder and a skip line.
	 *
	 * @param BoardBookPlan        $run     The pack being planned.
	 * @param array<string, mixed> $item    The agenda item.
	 * @param array<string, mixed> $attachment The attachment: its `file` row and the `node` it was read from (or null).
	 * @param array<string, mixed> $limits Why nothing is merged, and the PDFs the engine cannot import.
	 *
	 * @return void
	 */
	private function place(BoardBookPlan $run, array $item, array $attachment, array $limits): void {
		['file' => $file, 'node' => $node] = $attachment;
		$name = (string)($file['name'] ?? '');
		[$reason, $content] = $this->screen(run: $run, file: $file, node: $node, limits: $limits);

		if ($reason !== null || $content === null) {
			$line = sprintf('%02d - %s/%s (%s)', (int)($item['orderNumber'] ?? 0), (string)($item['title'] ?? ''), $name, ($reason ?? 'unreadable'));
			$run->addPlaceholder(html: $this->composer->placeholder(fileName: $name), skipped: $line);
			return;
		}

		$run->addPdf(pdf: $content);
	}//end place()

	/**
	 * Whether an attachment can go into the pack: the reason it cannot (or null) and its bytes.
	 *
	 * @param BoardBookPlan        $run    The pack being planned.
	 * @param array<string, mixed> $file   The attachment row.
	 * @param object|null          $node   The file node it was read from.
	 * @param array<string, mixed> $limits Why nothing is merged, and the PDFs the engine cannot import.
	 *
	 * @return array{0: string|null, 1: string|null}
	 */
	private function screen(BoardBookPlan $run, array $file, ?object $node, array $limits): array {
		$reason = $this->attachmentRefusal(file: $file, limits: $limits);
		if ($reason !== null) {
			return [$reason, null];
		}

		$content = $this->pdfContent(node: $node);
		$reason  = $this->contentRefusal(content: $content, run: $run);
		if ($reason === null && isset($limits['unmergeable'][sha1((string)$content)]) === true) {
			$reason = self::UNPARSABLE;
		}

		return [$reason, $content];
	}//end screen()

	/**
	 * Why an attachment cannot be merged before its bytes are read, or null when it can.
	 *
	 * @param array<string, mixed> $file   The attachment row.
	 * @param array<string, mixed> $limits Why nothing is merged, and the PDFs the engine cannot import.
	 *
	 * @return string|null
	 */
	private function attachmentRefusal(array $file, array $limits): ?string {
		$reason = ($limits['notMerged'] ?? null);
		if ($reason === null) {
			$reason = $this->composer->unmergeableReason(file: $file, maxBytes: self::MAX_ATTACHMENT_BYTES);
		}

		return $reason;
	}//end attachmentRefusal()

	/**
	 * Why read content cannot go into the pack, or null when it can.
	 *
	 * @param string|null   $content The attachment's bytes.
	 * @param BoardBookPlan $run     The pack being planned.
	 *
	 * @return string|null
	 */
	private function contentRefusal(?string $content, BoardBookPlan $run): ?string {
		if ($content === null) {
			return 'unreadable';
		}

		if (self::isReadablePdf(content: $content) === false) {
			return self::UNPARSABLE;
		}

		return $this->sizeRefusal(run: $run, length: strlen($content));
	}//end contentRefusal()

	/**
	 * Why a PDF of this length no longer fits in the pack, or null when it does.
	 *
	 * @param BoardBookPlan $run    The pack being planned.
	 * @param int           $length The attachment's size in bytes.
	 *
	 * @return string|null
	 */
	private function sizeRefusal(BoardBookPlan $run, int $length): ?string {
		if ($run->pdfBytes() + $length > self::MAX_PACK_BYTES) {
			return 'the pack size limit is reached';
		}

		return null;
	}//end sizeRefusal()

	/**
	 * Whether the bytes are a PDF that is not encrypted.
	 *
	 * @param string $content The attachment's bytes.
	 *
	 * @return bool
	 */
	private static function isReadablePdf(string $content): bool {
		return str_starts_with(ltrim($content), '%PDF') === true && str_contains($content, '/Encrypt') === false;
	}//end isReadablePdf()

	/**
	 * An attachment's bytes, or null when they cannot be read.
	 *
	 * @param object|null $node The file node.
	 *
	 * @return string|null
	 */
	private function pdfContent(?object $node): ?string {
		if ($node === null || method_exists($node, 'getContent') === false) {
			return null;
		}

		return $this->contentOf(node: $node);
	}//end pdfContent()

	/**
	 * The node's content as a string, or null when reading it fails.
	 *
	 * @param object $node A file node with getContent()
	 *
	 * @return string|null
	 */
	private function contentOf(object $node): ?string {
		try {
			return (string)$node->getContent();
		} catch (Throwable) {
			return null;
		}
	}//end contentOf()

	/**
	 * Render each HTML part and merge every part into one PDF; null when any step fails.
	 *
	 * @param array<int, array<string, string>> $parts The parts in order.
	 * @param string                            $title The document title.
	 *
	 * @return string|null
	 */
	private function merged(array $parts, string $title): ?string {
		$streams = [];
		$bookmarks = [];
		foreach ($parts as $part) {
			$stream = $this->partStream(part: $part, title: $title);
			if ($stream === null) {
				return null;
			}

			if (($part['bookmark'] ?? '') !== '') {
				$bookmarks[count($streams)] = $part['bookmark'];
			}

			$streams[] = $stream;
		}

		return $this->pdf->merge(pdfs: $streams, bookmarks: $bookmarks, context: 'the meeting pack');
	}//end merged()

	/**
	 * One part as PDF bytes: its own PDF, or its HTML rendered; null when rendering fails.
	 *
	 * @param array<string, string> $part  The part.
	 * @param string                $title The document title.
	 *
	 * @return string|null
	 */
	private function partStream(array $part, string $title): ?string {
		$stream = ($part['pdf'] ?? null);
		if ($stream !== null) {
			return $stream;
		}

		$html = $this->composer->document(title: $title, fragments: [$part['html']]);
		return $this->pdf->fromHtml(html: $html, title: $title, context: 'a meeting pack section');
	}//end partStream()
}//end class
