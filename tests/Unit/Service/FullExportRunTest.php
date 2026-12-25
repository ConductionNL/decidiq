<?php

/**
 * Unit tests for FullExportRun: an export starts with an empty manifest.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\FullExportRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * The run holds the archive it writes to and a manifest stamped with its start.
 */
#[CoversClass(\OCA\Decidiq\Service\FullExportRun::class)]
class FullExportRunTest extends TestCase {

	/**
	 * A new run carries the archive and an empty manifest with its start time.
	 *
	 * @return void
	 */
	public function testANewRunHasAnEmptyManifest(): void {
		$zip = new ZipArchive();
		$run = new FullExportRun(zip: $zip, exportedAt: '2026-12-08T06:00:00+00:00');

		self::assertSame(expected: $zip, actual: $run->zip);
		self::assertSame(
			expected: [
				'app'          => 'decidiq',
				'exportedAt'   => '2026-12-08T06:00:00+00:00',
				'schemas'      => [],
				'skipped'      => [],
				'files'        => 0,
				'missingFiles' => [],
			],
			actual: $run->manifest
		);
	}//end testANewRunHasAnEmptyManifest()
}//end class
