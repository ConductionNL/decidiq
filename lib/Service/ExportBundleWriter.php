<?php

/**
 * Decidiq ExportBundleWriter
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
 * @spec openspec/specs/motion-management/spec.md#requirement-req-mxp-002-a-selection-or-a-filtered-set-exports-as-a-zip-of-its-documents
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\BackgroundJob\ExportBundleNoticeJob;
use OCA\Decidiq\Exception\ExportBundleException;
use OCA\Decidiq\Kernel\Contracts\ExportBundleWriterInterface;
use OCA\Decidiq\Support\FilinqPdf;
use OCA\Decidiq\Support\OpenRegisterFiles;
use OCP\AppFramework\Http;
use OCP\BackgroundJob\IJobList;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\ITempManager;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;
use ZipArchive;

/**
 * Writes an export with attachments: the ZIP of the documents as they are,
 * or the ordered inputs of one PDF handed to filinq's merge.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The writer is where Files, the ZIP
 * archive, filinq's merge and the background job meet; splitting it further would
 * only move the same collaborators into a second class that calls this one.
 *
 * @spec openspec/specs/motion-management/spec.md#requirement-req-mxp-002-a-selection-or-a-filtered-set-exports-as-a-zip-of-its-documents
 *
 * @psalm-api Reached through ExportBundleWriterInterface, so psalm sees no caller of its public methods.
 */
class ExportBundleWriter implements ExportBundleWriterInterface {
	/**
	 * Above this many estimated pages filinq merges in the background.
	 */
	public const QUEUE_PAGES = 150;

	/**
	 * Where the rendered text pages wait for the merge.
	 */
	private const WORK_FOLDER = '.work';

	/**
	 * Constructor.
	 *
	 * @param OpenRegisterFiles  $files       OpenRegister, which holds the attachments, and its FileService.
	 * @param FilinqPdf          $pdf         Renders a decision's text page.
	 * @param IRootFolder        $rootFolder  The requester's Files.
	 * @param ITempManager       $tempManager Local scratch space for the ZIP.
	 * @param IJobList           $jobList     Schedules the ready notice for a queued PDF.
	 * @param LoggerInterface    $logger      Diagnostics.
	 *
	 * @spec openspec/specs/motion-management/spec.md#requirement-req-mxp-002-a-selection-or-a-filtered-set-exports-as-a-zip-of-its-documents
	 */
	public function __construct(
		private readonly OpenRegisterFiles $files,
		private readonly FilinqPdf $pdf,
		private readonly IRootFolder $rootFolder,
		private readonly ITempManager $tempManager,
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write the ZIP: one folder per decision with its text and its attachments.
	 *
	 * @param Folder                    $folder    The exports folder.
	 * @param string                    $name      The file name.
	 * @param list<array<string,mixed>> $decisions The decisions.
	 *
	 * @spec openspec/specs/motion-management/spec.md#requirement-req-mxp-002-a-selection-or-a-filtered-set-exports-as-a-zip-of-its-documents
	 *
	 * @throws ExportBundleException When the archive cannot be written.
	 *
	 * @return array{status:string,format:string,name:string,path:string,fileId:int|null}
	 */
	public function zip(Folder $folder, string $name, array $decisions): array {
		$path   = $this->writeArchive(decisions: $decisions);
		$stream = fopen($path, 'r');
		if ($stream === false) {
			throw new ExportBundleException(message: 'The export could not be written. Try again.', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$name = $folder->getNonExistingName($name);
		$file = $folder->newFile($name, $stream);
		fclose($stream);

		return self::exportResult(name: $name, outcome: ['done', 'zip', $file->getId()]);
	}//end zip()

	/**
	 * Write the archive to a temporary file: one folder per decision.
	 *
	 * @param list<array<string,mixed>> $decisions The decisions.
	 *
	 * @throws ExportBundleException When the archive cannot be written.
	 *
	 * @return string The temporary file path.
	 */
	private function writeArchive(array $decisions): string {
		$path = (string)$this->tempManager->getTemporaryFile('.zip');
		$zip  = new ZipArchive();
		if ($path === '' || $zip->open($path, (ZipArchive::CREATE | ZipArchive::OVERWRITE)) !== true) {
			throw new ExportBundleException(message: 'The export could not be written. Try again.', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$used = [];
		foreach ($decisions as $index => $decision) {
			$dir = $this->unique(name: sprintf('%03d %s', ($index + 1), self::safeName(name: self::titleOf(decision: $decision))), used: $used);
			$this->addDecision(zip: $zip, entry: ['dir' => $dir, 'decision' => $decision]);
		}

		$zip->close();
		return $path;
	}//end writeArchive()

	/**
	 * Add one decision's folder: its text and its attachments.
	 *
	 * @param ZipArchive                                          $zip   The archive.
	 * @param array{dir:string,decision:array<string,mixed>}     $entry The folder name and the decision.
	 *
	 * @return void
	 */
	private function addDecision(ZipArchive $zip, array $entry): void {
		$dir = $entry['dir'];
		$zip->addFromString($dir . '/decision.html', $this->html(decision: $entry['decision']));
		$inDir = [];
		foreach ($this->attachments(decision: $entry['decision']) as $file) {
			$zip->addFromString($dir . '/' . $this->unique(name: self::safeName(name: (string)$file->getName()), used: $inDir), (string)$file->getContent());
		}
	}//end addDecision()

	/**
	 * Hand the text pages and attachments to filinq, in list order.
	 *
	 * @param object                    $merger    filinq's DocumentMergeService.
	 * @param Folder                    $folder    The exports folder.
	 * @param list<array<string,mixed>> $decisions The decisions.
	 * @param array{name:string,uid:string} $export The file `name` and the requester's `uid`.
	 *
	 * @spec openspec/specs/motion-management/spec.md#requirement-req-mxp-001-motions-export-as-one-pdf-with-their-attachments
	 *
	 * @throws ExportBundleException When filinq refuses or a text page cannot be rendered.
	 *
	 * @return array{status:string,format:string,name:string,path:string,fileId:int|null}
	 */
	public function mergedPdf(object $merger, Folder $folder, array $decisions, array $export): array {
		['name' => $name, 'uid' => $uid] = $export;
		$run = new ExportPdfRun(work: $this->workFolder(folder: $folder), export: ['name' => $name, 'uid' => $uid]);
		try {
			$this->collectPdfInputs(run: $run, decisions: $decisions);
			$job = $this->startMerge(merger: $merger, run: $run);
		} catch (Throwable $e) {
			$this->removePages(uid: $uid, pages: $run->pages());
			throw self::exportFailure(error: $e);
		}

		if ($job === null) {
			return self::exportResult(name: $name, outcome: ['queued', 'pdf', null]);
		}

		$this->removePages(uid: $uid, pages: $run->pages());
		return self::mergedResult(job: $job, name: $name);
	}//end mergedPdf()

	/**
	 * Render every decision's text page and add it, then its attachments, to the run.
	 *
	 * @param ExportPdfRun              $run       The export.
	 * @param list<array<string,mixed>> $decisions The decisions.
	 *
	 * @throws ExportBundleException When a text page cannot be rendered.
	 *
	 * @return void
	 */
	private function collectPdfInputs(ExportPdfRun $run, array $decisions): void {
		foreach ($decisions as $decision) {
			$this->addTextPage(run: $run, decision: $decision);
			foreach ($this->attachments(decision: $decision) as $file) {
				$run->addAttachment(file: $file);
			}
		}
	}//end collectPdfInputs()

	/**
	 * Render a decision's text page into PDF and add it to the run.
	 *
	 * @param ExportPdfRun        $run      The export.
	 * @param array<string,mixed> $decision The decision.
	 *
	 * @throws ExportBundleException When the text page cannot be rendered.
	 *
	 * @return void
	 */
	private function addTextPage(ExportPdfRun $run, array $decision): void {
		$title = self::titleOf(decision: $decision);
		$bytes = $this->pdf->fromHtml(html: $this->html(decision: $decision), title: $title, context: 'decision export');
		if ($bytes === null) {
			throw new ExportBundleException(
				message: 'The text pages could not be made into PDF. Export a ZIP instead.',
				status: Http::STATUS_SERVICE_UNAVAILABLE
			);
		}

		$run->addPage(bytes: $bytes, title: $title);
	}//end addTextPage()

	/**
	 * Merge now, or queue a large merge and schedule its ready notice.
	 *
	 * @param object       $merger filinq's DocumentMergeService.
	 * @param ExportPdfRun $run    The export.
	 *
	 * @return mixed What the merge answered, or null when it was queued.
	 */
	private function startMerge(object $merger, ExportPdfRun $run): mixed {
		if ($merger->shouldQueue($run->inputs(), self::QUEUE_PAGES) === true) {
			$job = $merger->queue($run->inputs(), $run->options(), $run->meta());
			$this->jobList->add(ExportBundleNoticeJob::class, $run->notice(job: $job));
			return null;
		}

		return $merger->merge($run->inputs(), $run->options(), $run->meta());
	}//end startMerge()

	/**
	 * The exception a failed export answers: its own, or filinq's refusal with its status.
	 *
	 * @param Throwable $error What went wrong.
	 *
	 * @return ExportBundleException
	 */
	private static function exportFailure(Throwable $error): ExportBundleException {
		if ($error instanceof ExportBundleException) {
			return $error;
		}

		$status = Http::STATUS_BAD_GATEWAY;
		if (method_exists($error, 'getStatus') === true) {
			$status = (int)$error->getStatus();
		}

		// The refusal from filinq names the file; that sentence is the answer.
		return new ExportBundleException(message: $error->getMessage(), status: $status, previous: $error);
	}//end exportFailure()

	/**
	 * The result of a finished merge.
	 *
	 * @param mixed  $job  What the merge answered.
	 * @param string $name The file name.
	 *
	 * @throws ExportBundleException When filinq did not finish the merge.
	 *
	 * @return array{status:string,format:string,name:string,path:string,fileId:int|null}
	 */
	private static function mergedResult(mixed $job, string $name): array {
		if (($job['status'] ?? '') !== 'done') {
			throw new ExportBundleException(
				message: 'The PDF could not be made: ' . (string)($job['error'] ?? $job['reason'] ?? 'filinq did not finish the merge.'),
				status: Http::STATUS_BAD_GATEWAY
			);
		}

		return self::exportResult(name: $name, outcome: ['done', 'pdf', (int)($job['resultFileId'] ?? 0)]);
	}//end mergedResult()

	/**
	 * What an export answers.
	 *
	 * @param string                           $name    The file name.
	 * @param array{0:string,1:string,2:mixed} $outcome The status, the format and the file id.
	 *
	 * @return array{status:string,format:string,name:string,path:string,fileId:int|null}
	 */
	private static function exportResult(string $name, array $outcome): array {
		return [
			'status' => $outcome[0],
			'format' => $outcome[1],
			'name' => $name,
			'path' => ExportBundleService::FOLDER . '/' . $name,
			'fileId' => $outcome[2],
		];
	}//end exportResult()

	/**
	 * Remove the rendered text pages once the merge no longer needs them.
	 *
	 * @param string    $uid   The requester.
	 * @param list<int> $pages The page file ids.
	 *
	 * @spec openspec/specs/motion-management/spec.md#requirement-req-mxp-003-a-large-export-runs-in-the-background-and-says-when-it-is-ready
	 *
	 * @return void
	 */
	#[Override]
	public function removePages(string $uid, array $pages): void {
		if ($pages === []) {
			return;
		}

		try {
			$userFolder = $this->rootFolder->getUserFolder($uid);
			foreach ($pages as $id) {
				foreach ($userFolder->getById((int)$id) as $node) {
					$node->delete();
				}
			}
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq export: a text page could not be removed', ['error' => $e->getMessage()]);
		}
	}//end removePages()

	/**
	 * The files attached to a decision, readable ones only.
	 *
	 * @param array<string,mixed> $decision The decision.
	 *
	 * @spec openspec/specs/motion-management/spec.md#requirement-req-mxp-002-a-selection-or-a-filtered-set-exports-as-a-zip-of-its-documents
	 *
	 * @throws ExportBundleException When OpenRegister is not installed.
	 *
	 * @return list<\OCP\Files\File>
	 */
	private function attachments(array $decision): array {
		$id = self::idOf(decision: $decision);
		if ($id === '') {
			return [];
		}

		$this->requireOpenRegister();
		$fileService = $this->files->fileService();
		$nodes       = $fileService->getFiles($id);

		return array_values(
			array_filter(
				(array)$nodes,
				static fn (mixed $node): bool => $node instanceof \OCP\Files\File
			)
		);
	}//end attachments()

	/**
	 * The decision's text page.
	 *
	 * @param array<string,mixed> $decision The decision.
	 *
	 * @spec openspec/specs/motion-management/spec.md#requirement-req-mxp-001-motions-export-as-one-pdf-with-their-attachments
	 *
	 * @return string HTML.
	 */
	private function html(array $decision): string {
		$text  = (string)($decision['text'] ?? $decision['fullText'] ?? $decision['proposedText'] ?? '');
		$title = self::esc(value: self::titleOf(decision: $decision));

		return '<!doctype html><html><head><meta charset="utf-8"><title>' . $title . '</title></head><body>'
			. '<h1>' . $title . '</h1>'
			. '<table>' . self::factRows(decision: $decision) . '</table>'
			. '<div>' . nl2br(self::esc(value: $text)) . '</div>'
			. '</body></html>';
	}//end html()

	/**
	 * Refuse when OpenRegister, which holds the attachments, is not installed:
	 * an export without its attachments would look complete and not be.
	 *
	 * @throws ExportBundleException When OpenRegister is not installed.
	 *
	 * @return void
	 */
	private function requireOpenRegister(): void {
		if ($this->files->installed() === false) {
			throw new ExportBundleException(
				message: 'The attachments could not be read: OpenRegister is not installed.',
				status: Http::STATUS_SERVICE_UNAVAILABLE
			);
		}
	}//end requireOpenRegister()

	/**
	 * The table rows of the decision's facts that have a scalar, non-empty value.
	 *
	 * @param array<string,mixed> $decision The decision.
	 *
	 * @return string HTML.
	 */
	private static function factRows(array $decision): string {
		$rows = '';
		foreach (self::facts(decision: $decision) as $label => $value) {
			if (is_scalar($value) === true && (string)$value !== '') {
				$rows .= '<tr><th>' . self::esc(value: $label) . '</th><td>' . self::esc(value: $value) . '</td></tr>';
			}
		}

		return $rows;
	}//end factRows()

	/**
	 * The decision's facts by label.
	 *
	 * @param array<string,mixed> $decision The decision.
	 *
	 * @return array<string,mixed>
	 */
	private static function facts(array $decision): array {
		return [
			'Number' => ($decision['resolutionNumber'] ?? $decision['externalReference'] ?? ''),
			'Type' => ($decision['motionType'] ?? $decision['decisionType'] ?? ''),
			'Proposer' => ($decision['proposer'] ?? ''),
			'Submitted' => ($decision['submittedAt'] ?? ''),
			'Decision date' => ($decision['decisionDate'] ?? ''),
			'Outcome' => ($decision['outcome'] ?? ''),
		];
	}//end facts()

	/**
	 * A value escaped for HTML.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function esc(mixed $value): string {
		return htmlspecialchars((string)$value, (ENT_QUOTES | ENT_HTML5), 'UTF-8');
	}//end esc()

	/**
	 * The folder the text pages wait in.
	 *
	 * @param Folder $folder The exports folder.
	 *
	 * @spec openspec/specs/motion-management/spec.md#requirement-req-mxp-001-motions-export-as-one-pdf-with-their-attachments
	 *
	 * @return Folder
	 */
	private function workFolder(Folder $folder): Folder {
		if ($folder->nodeExists(self::WORK_FOLDER) === false) {
			return $folder->newFolder(self::WORK_FOLDER);
		}

		$work = $folder->get(self::WORK_FOLDER);
		if (($work instanceof Folder) === false) {
			throw new ExportBundleException(message: 'The export could not be written. Try again.', status: Http::STATUS_CONFLICT);
		}

		return $work;
	}//end workFolder()

	/**
	 * A name not used yet in this archive folder.
	 *
	 * @param string             $name The wanted name.
	 * @param array<string,bool> $used Names taken so far (updated).
	 *
	 * @spec openspec/specs/motion-management/spec.md#requirement-req-mxp-002-a-selection-or-a-filtered-set-exports-as-a-zip-of-its-documents
	 *
	 * @return string
	 */
	private function unique(string $name, array &$used): string {
		$candidate = $name;
		$counter   = 2;
		while (isset($used[strtolower($candidate)]) === true) {
			$dot       = strrpos($name, '.');
			$candidate = $name . ' (' . $counter . ')';
			if ($dot !== false && $dot > 0) {
				$candidate = substr($name, 0, $dot) . ' (' . $counter . ')' . substr($name, $dot);
			}

			$counter++;
		}

		$used[strtolower($candidate)] = true;
		return $candidate;
	}//end unique()

	/**
	 * A name that is safe as a path segment.
	 *
	 * @param string $name The name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/motion-management/spec.md#requirement-req-mxp-002-a-selection-or-a-filtered-set-exports-as-a-zip-of-its-documents
	 */
	private static function safeName(string $name): string {
		$name = trim((string)preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]+/', ' ', $name));
		$name = trim($name, '. ');
		if ($name === '') {
			return 'untitled';
		}

		return mb_substr($name, 0, 120);
	}//end safeName()

	/**
	 * A decision's title.
	 *
	 * @param array<string,mixed> $decision The decision.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/motion-management/spec.md#requirement-req-mxp-001-motions-export-as-one-pdf-with-their-attachments
	 */
	public static function titleOf(array $decision): string {
		$title = trim((string)($decision['title'] ?? ''));
		if ($title === '') {
			return 'Untitled decision';
		}

		return $title;
	}//end titleOf()

	/**
	 * A decision's id.
	 *
	 * @param array<string,mixed> $decision The decision.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/motion-management/spec.md#requirement-req-mxp-002-a-selection-or-a-filtered-set-exports-as-a-zip-of-its-documents
	 */
	public static function idOf(array $decision): string {
		return (string)($decision['id'] ?? $decision['@self']['id'] ?? $decision['uuid'] ?? '');
	}//end idOf()
}//end class
