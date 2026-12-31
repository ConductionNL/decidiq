<?php

/**
 * Unit tests for ProofPackageMarkdownRenderer: the readable rendition of a proof package.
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

use OCA\Decidiq\Service\ProofPackageMarkdownRenderer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The markdown rendition keeps its sections, order and wording.
 */
#[CoversClass(ProofPackageMarkdownRenderer::class)]
class ProofPackageMarkdownRendererTest extends TestCase {

	/**
	 * A package envelope with every section filled.
	 *
	 * @return array<string, mixed>
	 */
	private static function fullEnvelope(): array {
		return [
			'generatedAt' => '2026-12-20T10:00:00+00:00',
			'generatedBy' => 'admin',
			'integrity'   => ['hash' => 'abc123'],
			'package'     => [
				'meeting'      => ['title' => 'Raadsvergadering', 'scheduledDate' => '2026-12-18'],
				'convocation'  => [
					'meetingRegisteredAt' => '2026-12-01',
					'noticeNote'          => 'Tijdig opgeroepen.',
					'agenda'              => [['orderNumber' => 1, 'title' => 'Opening'], ['title' => 'Rondvraag']],
				],
				'quorum'       => ['met' => true, 'present' => 9, 'total' => 11, 'required' => 6, 'attendanceRecorded' => true],
				'votes'        => [['votingMethod' => 'hoofdelijk', 'votesFor' => 7, 'votesAgainst' => 2, 'result' => 'aangenomen']],
				'decisions'    => [
					['title' => 'Begroting', 'legalBasis' => 'Art. 189 Gemeentewet', 'outcome' => 'adopted', 'decisionDate' => '2026-12-18', 'text' => 'Vastgesteld.'],
					['title' => 'Motie', 'legalBasis' => '', 'outcome' => 'rejected', 'decisionDate' => '2026-12-18', 'text' => ''],
				],
				'minutes'      => ['approved' => true, 'title' => 'Notulen', 'version' => 2, 'approvedAt' => '2026-12-19', 'content' => 'Tekst.'],
				'signatures'   => ['signedBy' => ['voorzitter', 'griffier']],
			],
		];
	}//end fullEnvelope()

	/**
	 * Every section is rendered, in order, with the figures of the package.
	 *
	 * @return void
	 */
	public function testAFullPackageRendersEverySectionInOrder(): void {
		$expected = <<<'MD'
# Bewijs van rechtsgeldige besluitvorming / Proof of proper adoption

**Vergadering:** Raadsvergadering
**Datum:** 2026-12-18
**Gegenereerd:** 2026-12-20T10:00:00+00:00 door admin
**Integriteit (SHA-256):** `abc123`

## 1. Oproeping (convocatie)

Vergadering geregistreerd: 2026-12-01

Tijdig opgeroepen.

1. Opening
-. Rondvraag

## 2. Quorum

Aanwezig: 9 van 11 (vereist: 6) — quorum behaald: JA

## 3. Stemmingen

- Methode: hoofdelijk — voor: 7, tegen: 2, onthouding: ? — uitslag: aangenomen

## 4. Besluiten

### Begroting
Gelet op: Art. 189 Gemeentewet
Uitkomst: adopted (2026-12-18)

Vastgesteld.

### Motie
Uitkomst: rejected (2026-12-18)

## Notulen / Minutes

Notulen (versie 2), vastgesteld 2026-12-19

Tekst.

### Ondertekening / Signatures

- voorzitter
- griffier

---

_De machineleesbare versie van dit pakket (JSON, naast dit bestand) bevat de SHA-256 integriteitshash; herbereken de hash over het canonieke JSON van het "package"-element om manipulatie uit te sluiten._
MD;

		self::assertSame($expected, (new ProofPackageMarkdownRenderer())->render(self::fullEnvelope()));
	}//end testAFullPackageRendersEverySectionInOrder()

	/**
	 * A package without attendance, votes, decisions, approved minutes or signatures says so in each section.
	 *
	 * @return void
	 */
	public function testAnEmptyPackageSaysWhatIsMissing(): void {
		$envelope = self::fullEnvelope();
		$envelope['package']['quorum']     = ['met' => false, 'present' => 3, 'total' => 11, 'required' => 6, 'attendanceRecorded' => false];
		$envelope['package']['votes']      = [];
		$envelope['package']['decisions']  = [];
		$envelope['package']['minutes']    = ['approved' => false, 'note' => 'Nog niet vastgesteld.'];
		$envelope['package']['signatures'] = ['signedBy' => []];

		$expected = <<<'MD'
# Bewijs van rechtsgeldige besluitvorming / Proof of proper adoption

**Vergadering:** Raadsvergadering
**Datum:** 2026-12-18
**Gegenereerd:** 2026-12-20T10:00:00+00:00 door admin
**Integriteit (SHA-256):** `abc123`

## 1. Oproeping (convocatie)

Vergadering geregistreerd: 2026-12-01

Tijdig opgeroepen.

1. Opening
-. Rondvraag

## 2. Quorum

Aanwezig: 3 van 11 (vereist: 6) — quorum behaald: NEE / niet vastgesteld

_Let op: er is geen aanwezigheidsregistratie vastgelegd voor deze vergadering._

## 3. Stemmingen

_Geen stemrondes geregistreerd._

## 4. Besluiten

_Geen besluiten geregistreerd._
## Notulen / Minutes

_Nog niet vastgesteld._

### Ondertekening / Signatures

_Geen ondertekening vastgelegd._

---

_De machineleesbare versie van dit pakket (JSON, naast dit bestand) bevat de SHA-256 integriteitshash; herbereken de hash over het canonieke JSON van het "package"-element om manipulatie uit te sluiten._
MD;

		self::assertSame($expected, (new ProofPackageMarkdownRenderer())->render($envelope));
	}//end testAnEmptyPackageSaysWhatIsMissing()
}//end class
