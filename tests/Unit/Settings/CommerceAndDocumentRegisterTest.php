<?php

/**
 * Register test: document, money, offer, order and report schemas keep their declared types.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * The shipped DigitalDocument, MonetaryAmount, Offer, Order and Report schemas store the
 * fields the data-model spec lists with the types it names, and refuse a wrongly typed value.
 *
 * @spec openspec/specs/schemas-and-data-model/spec.md
 */
class CommerceAndDocumentRegisterTest extends TestCase {

	/**
	 * Scenario "DigitalDocument created with MIME type": encodingFormat is a string.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-013-digitaldocument-schema
	 */
	public function testADigitalDocumentKeepsItsMimeTypeAString(): void {
		$doc = ['name' => 'Besluit.pdf', 'documentType' => 'decision', 'encodingFormat' => 'application/pdf'];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'digital-document', payload: $doc));

		$doc['encodingFormat'] = 12;
		self::assertSame(
			['encodingFormat is not of type string'],
			MergedRegisterSchema::violations(slug: 'digital-document', payload: $doc)
		);

	}//end testADigitalDocumentKeepsItsMimeTypeAString()

	/**
	 * Scenario "MonetaryAmount stored with currency": the value is a number.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-014-monetaryamount-schema
	 */
	public function testAMonetaryAmountKeepsANumericValueAndACurrency(): void {
		$amount = ['value' => 50000, 'currency' => 'EUR'];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'monetary-amount', payload: $amount));

		$amount['value'] = '50000';
		self::assertSame(
			['value is not of type number'],
			MergedRegisterSchema::violations(slug: 'monetary-amount', payload: $amount)
		);

	}//end testAMonetaryAmountKeepsANumericValueAndACurrency()

	/**
	 * Scenario "Offer with validity period": validFrom and validThrough are strings.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-015-offer-schema
	 */
	public function testAnOfferKeepsItsValidityPeriodDateTimes(): void {
		$offer = [
			'name'          => 'Jaarabonnement',
			'price'         => 120,
			'priceCurrency' => 'EUR',
			'validFrom'     => '2026-01-01T00:00:00+00:00',
			'validThrough'  => '2026-12-31T23:59:59+00:00',
		];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'offer', payload: $offer));

		$offer['validThrough'] = 20261231;
		self::assertSame(
			['validThrough is not of type string'],
			MergedRegisterSchema::violations(slug: 'offer', payload: $offer)
		);

	}//end testAnOfferKeepsItsValidityPeriodDateTimes()

	/**
	 * Scenario "Order created with payment terms": paymentTerms is a string.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-016-order-schema
	 */
	public function testAnOrderKeepsItsPaymentTermsAString(): void {
		$order = [
			'orderNumber'  => 'O-2026-001',
			'orderDate'    => '2026-12-01T10:00:00+00:00',
			'orderStatus'  => 'open',
			'totalPrice'   => 250.5,
			'currency'     => 'EUR',
			'paymentTerms' => 'NET30',
		];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'order', payload: $order));

		$order['paymentTerms'] = 30;
		self::assertSame(
			['paymentTerms is not of type string'],
			MergedRegisterSchema::violations(slug: 'order', payload: $order)
		);

	}//end testAnOrderKeepsItsPaymentTermsAString()

	/**
	 * Scenario "Report with period": period is a string.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schemas-and-data-model/spec.md#requirement-req-sdm-018-report-schema
	 */
	public function testAReportKeepsItsPeriodAString(): void {
		$report = ['name' => 'Kwartaalrapport', 'reportType' => 'quarterly', 'period' => '2025-Q1'];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'report', payload: $report));

		$report['period'] = 2025;
		self::assertSame(
			['period is not of type string'],
			MergedRegisterSchema::violations(slug: 'report', payload: $report)
		);

	}//end testAReportKeepsItsPeriodAString()

}//end class
