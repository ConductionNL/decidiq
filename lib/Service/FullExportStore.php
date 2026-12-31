<?php

/**
 * Decidiq FullExportStore
 *
 * Keeps the full-export archive in the app's data folder.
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
 * @spec openspec/specs/openregister-integration/spec.md#requirement-req-pfe-001-an-administrator-exports-all-data
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFile;
use OCP\Files\SimpleFS\ISimpleFolder;
use RuntimeException;

/**
 * Storage of the export archives for FullExportService: the folder, the newest
 * export, opening one by name, and keeping only the newest.
 *
 * @spec openspec/specs/openregister-integration/spec.md#requirement-req-pfe-001-an-administrator-exports-all-data
 */
class FullExportStore {

	/**
	 * Constructor.
	 *
	 * @param IAppData $appData The app's data folder.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-req-pfe-001-an-administrator-exports-all-data
	 */
	public function __construct(
		private readonly IAppData $appData,
	) {
	}//end __construct()

	/**
	 * The newest export, or null when there is none.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-req-pfe-001-an-administrator-exports-all-data
	 *
	 * @return array{name:string,size:int,createdAt:string}|null
	 */
	public function latest(): ?array {
		$newest = $this->newestExportFile();
		if ($newest === null) {
			return null;
		}

		return [
			'name' => $newest->getName(),
			'size' => (int)$newest->getSize(),
			'createdAt' => date(DATE_ATOM, $newest->getMTime()),
		];
	}//end latest()

	/**
	 * The export file whose name sorts last, or null when there is none.
	 *
	 * @return ISimpleFile|null
	 */
	private function newestExportFile(): ?ISimpleFile {
		$newest = null;
		foreach ($this->folder()->getDirectoryListing() as $file) {
			if (preg_match(FullExportService::NAME_PATTERN, $file->getName()) === 1) {
				$newest = $this->laterNamed(current: $newest, candidate: $file);
			}
		}

		return $newest;
	}//end newestExportFile()

	/**
	 * Of two export files the one whose name sorts last.
	 *
	 * @param ISimpleFile|null $current   The newest so far, if any.
	 * @param ISimpleFile      $candidate The file to compare.
	 *
	 * @return ISimpleFile The later one.
	 */
	private function laterNamed(?ISimpleFile $current, ISimpleFile $candidate): ISimpleFile {
		if ($current === null || strcmp($candidate->getName(), $current->getName()) > 0) {
			return $candidate;
		}

		return $current;
	}//end laterNamed()

	/**
	 * Open an export by name.
	 *
	 * @param string $name The export's file name.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-req-pfe-001-an-administrator-exports-all-data
	 *
	 * @throws NotFoundException When the name is not an export or it is gone.
	 *
	 * @return ISimpleFile
	 */
	public function open(string $name): ISimpleFile {
		if (preg_match(FullExportService::NAME_PATTERN, $name) !== 1) {
			throw new NotFoundException('No such export.');
		}

		return $this->folder()->getFile($name);
	}//end open()

	/**
	 * Store the archive, then remove every older export.
	 *
	 * @param string $name The new export's name.
	 * @param string $path The archive on local disk.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-req-pfe-001-an-administrator-exports-all-data
	 *
	 * @return void
	 */
	public function keepOnly(string $name, string $path): void {
		$stream = fopen($path, 'r');
		if ($stream === false) {
			throw new RuntimeException('The export archive could not be read back.');
		}

		$folder = $this->folder();
		$folder->newFile($name, $stream);
		fclose($stream);

		// Only after the new export is stored: a failed write keeps the old one.
		foreach ($folder->getDirectoryListing() as $old) {
			if ($old->getName() !== $name) {
				$old->delete();
			}
		}
	}//end keepOnly()

	/**
	 * The exports folder, created on first use.
	 *
	 * @spec openspec/specs/openregister-integration/spec.md#requirement-req-pfe-001-an-administrator-exports-all-data
	 *
	 * @return ISimpleFolder
	 */
	private function folder(): ISimpleFolder {
		try {
			return $this->appData->getFolder(FullExportService::FOLDER);
		} catch (NotFoundException $e) {
			return $this->appData->newFolder(FullExportService::FOLDER);
		}
	}//end folder()
}//end class
