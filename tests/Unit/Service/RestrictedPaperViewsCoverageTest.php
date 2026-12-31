<?php

/**
 * Edge-case tests for RestrictedPaperViews.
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

use OCA\Decidiq\Exception\ConfidentialityImposeRefusedException;
use OCA\Decidiq\Kernel\Contracts\AuditLogServiceInterface;
use OCA\Decidiq\Service\ConfidentialityImposer;
use OCA\Decidiq\Service\RestrictedPaperViews;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A restriction lookup that throws reads as a restriction not found.
 */
#[CoversClass(\OCA\Decidiq\Service\RestrictedPaperViews::class)]
#[UsesClass(\OCA\Decidiq\Exception\ConfidentialityImposeRefusedException::class)]
class RestrictedPaperViewsCoverageTest extends TestCase {

	/**
	 * An unreadable restriction answers 404 without asking who may see it.
	 *
	 * @return void
	 */
	public function testAnUnreadableRestrictionIsNotFound(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willThrowException(new RuntimeException('not allowed'));
		$imposer = $this->createMock(ConfidentialityImposer::class);
		$imposer->expects(self::never())->method('mayImpose');
		$audit = $this->createMock(AuditLogServiceInterface::class);
		$audit->expects(self::never())->method('query');
		$views = new RestrictedPaperViews(objectService: $objects, auditLog: $audit, imposer: $imposer, logger: new NullLogger());

		try {
			$views->viewsOf(userId: 'griffier', restrictionId: 'gh-1');
			self::fail('An unreadable restriction must be refused.');
		} catch (ConfidentialityImposeRefusedException $e) {
			self::assertSame('The restriction was not found.', $e->getMessage());
			self::assertSame(404, $e->getStatus());
		}
	}//end testAnUnreadableRestrictionIsNotFound()
}//end class
