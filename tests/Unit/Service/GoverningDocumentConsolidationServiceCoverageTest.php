<?php

/**
 * Edge rows of the governing-document consolidation service.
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

use DateTimeImmutable;
use OCA\Decidiq\Exception\GoverningDocumentVersionRefusedException;
use OCA\Decidiq\Service\GoverningDocument\GoverningDocumentProjection;
use OCA\Decidiq\Service\GoverningDocument\GoverningDocumentRules;
use OCA\Decidiq\Service\GoverningDocumentConsolidationService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Versions without a document, non-numeric numbers, odd files and integer ids.
 */
#[CoversClass(\OCA\Decidiq\Service\GoverningDocumentConsolidationService::class)]
#[UsesClass(\OCA\Decidiq\Exception\GoverningDocumentVersionRefusedException::class)]
#[CoversClass(GoverningDocumentProjection::class)]
#[CoversClass(GoverningDocumentRules::class)]
class GoverningDocumentConsolidationServiceCoverageTest extends TestCase {

	/**
	 * A version without a document is accepted without reading anything.
	 *
	 * @return void
	 */
	public function testAVersionWithoutDocumentIsNotChecked(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects(self::never())->method('findAll');
		$objects->expects(self::never())->method('find');

		(new GoverningDocumentConsolidationService($objects))->assertAcceptable(['versionNumber' => 1, 'status' => 'in-effect']);
	}//end testAVersionWithoutDocumentIsNotChecked()

	/**
	 * An integer document id is read as its string form.
	 *
	 * @return void
	 */
	public function testAnIntegerDocumentReferenceIsChecked(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects(self::once())->method('findAll')->willReturn(['results' => [['id' => 'v1', 'document' => '42', 'versionNumber' => 3, 'determinedBy' => 'b']]]);

		$this->expectException(GoverningDocumentVersionRefusedException::class);
		$this->expectExceptionMessage('already has a version 3');
		(new GoverningDocumentConsolidationService($objects))->assertAcceptable(['document' => 42, 'versionNumber' => 3, 'determinedBy' => 'b']);
	}//end testAnIntegerDocumentReferenceIsChecked()

	/**
	 * A non-numeric version number is never a duplicate; a numeric one is.
	 *
	 * @return void
	 */
	public function testANonNumericNumberIsNotCheckedForUniqueness(): void {
		$others = [['id' => 'v1', 'versionNumber' => 'concept']];
		(new GoverningDocumentRules())->assertUniqueNumber($others, ['versionNumber' => 'concept']);

		$this->expectException(GoverningDocumentVersionRefusedException::class);
		(new GoverningDocumentRules())->assertUniqueNumber([['id' => 'v1', 'versionNumber' => '2']], ['versionNumber' => 2]);
	}//end testANonNumericNumberIsNotCheckedForUniqueness()

	/**
	 * Non-array files are skipped, a file named only by its filename keeps it, and a missing expiry date is null.
	 *
	 * @return void
	 */
	public function testThePublicPayloadSkipsOddFilesAndHasNoExpiry(): void {
		$payload = (new GoverningDocumentProjection())->publicPayload(
			[
				'document' => ['id' => 7, 'citationTitle' => 'Statuten', 'type' => 'statutes'],
				'version' => ['versionNumber' => 2, 'effectiveDate' => '2022-01-01'],
				'bodyName' => 'Algemene ledenvergadering',
				'files' => ['stray', ['name' => 'statuten.pdf', 'mimeType' => 'application/pdf'], ['filename' => 'bijlage.odt', 'downloadUrl' => '/d/bijlage.odt']],
			]
		);

		self::assertSame('7', $payload['id']);
		self::assertSame('Algemene ledenvergadering', $payload['governingBody']);
		self::assertNull($payload['currentVersion']['expiryDate']);
		self::assertSame('2022-01-01', $payload['currentVersion']['effectiveDate']);
		self::assertSame(
			[
				['title' => 'statuten.pdf', 'type' => 'application/pdf', 'accessUrl' => null, 'downloadUrl' => null],
				['title' => 'bijlage.odt', 'type' => null, 'accessUrl' => null, 'downloadUrl' => '/d/bijlage.odt'],
			],
			$payload['currentVersion']['consolidatedText']
		);

		$expiring = (new GoverningDocumentProjection())->publicPayload(['document' => ['id' => 'd'], 'version' => ['effectiveDate' => '2022-01-01', 'expiryDate' => '2030-01-01'], 'bodyName' => '', 'files' => []]);
		self::assertSame('2030-01-01', $expiring['currentVersion']['expiryDate']);
		self::assertSame([], $expiring['currentVersion']['consolidatedText']);
	}//end testThePublicPayloadSkipsOddFilesAndHasNoExpiry()

	/**
	 * An empty document id has no public view and reads nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyIdHasNoPublicView(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects(self::never())->method('find');

		self::assertNull((new GoverningDocumentConsolidationService($objects))->publicView('', new DateTimeImmutable('2025-03-01')));
	}//end testAnEmptyIdHasNoPublicView()
}//end class
