<?php

/**
 * Subject access refusal tests for ApprovalRouteService.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ApprovalRouteService;
use OCA\Decidiq\Service\RegisterObjectStore;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A subject without its schema, and an unreachable subject's refusal with and without a translator.
 */
#[CoversClass(\OCA\Decidiq\Service\ApprovalRouteService::class)]
#[UsesClass(\OCA\Decidiq\Service\OpenApprovalGuard::class)]
class ApprovalRouteServiceCoverageTest extends TestCase {

	/**
	 * A subject or schema that is empty is refused before anything is read.
	 *
	 * @return void
	 */
	public function testASubjectWithoutSchemaIsRefused(): void {
		$store = $this->createMock(RegisterObjectStore::class);
		$store->expects(self::never())->method('findSubject');
		$service = new ApprovalRouteService(store: $store);

		foreach ([['', 'decision'], ['dec-1', '']] as [$subject, $schema]) {
			try {
				$service->assertSubjectAccessible(subject: $subject, subjectSchema: $schema);
				self::fail('A subject without its schema must be refused.');
			} catch (RuntimeException $e) {
				self::assertSame('A subject and its schema are required.', $e->getMessage());
			}
		}
	}//end testASubjectWithoutSchemaIsRefused()

	/**
	 * An unreachable subject is refused in English without a translator, translated with one.
	 *
	 * @return void
	 */
	public function testAnUnreachableSubjectIsRefusedInTheReadersLanguage(): void {
		$store = $this->createMock(RegisterObjectStore::class);
		$store->method('findSubject')->willReturn(null);
		$l10n = $this->createMock(IL10N::class);
		$l10n->expects(self::once())->method('t')
			->with('This subject cannot be reached, so no route may be started on it.', [])
			->willReturn('Dit onderwerp is niet bereikbaar.');

		$messages = [];
		foreach ([new ApprovalRouteService(store: $store), new ApprovalRouteService(store: $store, l10n: $l10n)] as $service) {
			try {
				$service->assertSubjectAccessible(subject: 'dec-1', subjectSchema: 'decision');
			} catch (RuntimeException $e) {
				$messages[] = $e->getMessage();
			}
		}

		self::assertSame(['This subject cannot be reached, so no route may be started on it.', 'Dit onderwerp is niet bereikbaar.'], $messages);
	}//end testAnUnreachableSubjectIsRefusedInTheReadersLanguage()
}//end class
