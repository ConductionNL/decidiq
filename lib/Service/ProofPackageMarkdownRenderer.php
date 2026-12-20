<?php

/**
 * Decidiq Proof Package Markdown Renderer
 *
 * Renders the human-readable markdown rendition of a notarial proof package
 * envelope: the votes, decisions and minutes sections.
 *
 * Split out of ProofPackageService, which assembles and stores the package.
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
 * @spec openspec/specs/resolution-minutes/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Renders the markdown rendition of a proof package envelope.
 *
 * @spec openspec/specs/resolution-minutes/spec.md
 */
class ProofPackageMarkdownRenderer {
	/**
	 * Render the human-readable markdown rendition of the package.
	 *
	 * @param array<string,mixed> $envelope The package envelope
	 *
	 * @return string Markdown text
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	public function render(array $envelope): string {
		$package = $envelope['package'];
		$lines = array_merge(
			$this->renderHeader(envelope: $envelope),
			$this->renderConvocationSection(convocation: $package['convocation']),
			$this->renderQuorumSection(quorum: $package['quorum']),
			$this->renderVotesSection(votes: $package['votes']),
			$this->renderDecisionsSection(decisions: $package['decisions']),
			$this->renderMinutesSection(minutes: $package['minutes'], signatures: $package['signatures'])
		);

		$lines[] = '---';
		$lines[] = '';
		$lines[] = '_De machineleesbare versie van dit pakket (JSON, naast dit bestand) bevat de SHA-256 '
			. 'integriteitshash; herbereken de hash over het canonieke JSON van het "package"-element '
			. 'om manipulatie uit te sluiten._';

		return implode("\n", $lines);
	}//end render()

	/**
	 * The title block: meeting, date, generation and integrity hash.
	 *
	 * @param array<string, mixed> $envelope The proof-package envelope
	 *
	 * @return list<string>
	 */
	private function renderHeader(array $envelope): array {
		$meeting = $envelope['package']['meeting'];

		return [
			'# Bewijs van rechtsgeldige besluitvorming / Proof of proper adoption',
			'',
			'**Vergadering:** ' . $meeting['title'],
			'**Datum:** ' . $meeting['scheduledDate'],
			'**Gegenereerd:** ' . $envelope['generatedAt'] . ' door ' . $envelope['generatedBy'],
			'**Integriteit (SHA-256):** `' . $envelope['integrity']['hash'] . '`',
			'',
		];
	}//end renderHeader()

	/**
	 * Section 1: the convocation and its agenda.
	 *
	 * @param array<string, mixed> $convocation The convocation part of the package
	 *
	 * @return list<string>
	 */
	private function renderConvocationSection(array $convocation): array {
		$lines = [
			'## 1. Oproeping (convocatie)',
			'',
			'Vergadering geregistreerd: ' . $convocation['meetingRegisteredAt'],
			'',
			$convocation['noticeNote'],
			'',
		];
		foreach ($convocation['agenda'] as $item) {
			$lines[] = sprintf('%s. %s', (string)($item['orderNumber'] ?? '-'), $item['title']);
		}

		$lines[] = '';
		return $lines;
	}//end renderConvocationSection()

	/**
	 * Section 2: attendance against the quorum.
	 *
	 * @param array<string, mixed> $quorum The quorum part of the package
	 *
	 * @return list<string>
	 */
	private function renderQuorumSection(array $quorum): array {
		$lines = ['## 2. Quorum', '', $this->quorumLine(quorum: $quorum)];
		if ($quorum['attendanceRecorded'] === false) {
			$lines[] = '';
			$lines[] = '_Let op: er is geen aanwezigheidsregistratie vastgelegd voor deze vergadering._';
		}

		return $lines;
	}//end renderQuorumSection()

	/**
	 * The attendance line: present, total, required, and whether the quorum was met.
	 *
	 * @param array<string, mixed> $quorum The quorum part of the package
	 *
	 * @return string
	 */
	private function quorumLine(array $quorum): string {
		return sprintf(
			'Aanwezig: %d van %d (vereist: %d) — quorum behaald: %s',
			$quorum['present'],
			$quorum['total'],
			$quorum['required'],
			$this->quorumLabel(met: $quorum['met'])
		);
	}//end quorumLine()

	/**
	 * Whether the quorum was met, as the proof package words it.
	 *
	 * @param mixed $met The package's met flag
	 *
	 * @return string
	 */
	private function quorumLabel(mixed $met): string {
		if ($met === true) {
			return 'JA';
		}

		return 'NEE / niet vastgesteld';
	}//end quorumLabel()

	/**
	 * The minutes and signatures section of the readable package.
	 *
	 * @param array<string, mixed> $minutes    The minutes member.
	 * @param array<string, mixed> $signatures The signatures member.
	 *
	 * @return array<int, string> The lines.
	 */
	private function renderMinutesSection(array $minutes, array $signatures): array {
		$lines = ['## Notulen / Minutes', ''];
		if ($minutes['approved'] === true) {
			$lines[] = sprintf('%s (versie %s), vastgesteld %s', $minutes['title'], (string)($minutes['version'] ?? '-'), $minutes['approvedAt']);
			$lines[] = '';
			$lines[] = $minutes['content'];
		}

		if ($minutes['approved'] !== true) {
			$lines[] = '_' . $minutes['note'] . '_';
		}

		$lines[] = '';
		$lines[] = '### Ondertekening / Signatures';
		$lines[] = '';
		if ($signatures['signedBy'] === []) {
			$lines[] = '_Geen ondertekening vastgelegd._';
		}

		foreach ($signatures['signedBy'] as $signer) {
			$lines[] = '- ' . $signer;
		}

		$lines[] = '';

		return $lines;

	}//end renderMinutesSection()

	/**
	 * Render section 3 (Stemmingen) of the markdown rendition.
	 *
	 * @param array<int, array<string, mixed>> $votes The package's voting rounds
	 *
	 * @return string[] Markdown lines
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	private function renderVotesSection(array $votes): array {
		$lines = [];
		$lines[] = '';
		$lines[] = '## 3. Stemmingen';
		$lines[] = '';
		if (count($votes) === 0) {
			$lines[] = '_Geen stemrondes geregistreerd._';
		}

		foreach ($votes as $round) {
			$lines[] = sprintf(
				'- Methode: %s — voor: %s, tegen: %s, onthouding: %s — uitslag: %s',
				$round['votingMethod'],
				(string)($round['votesFor'] ?? '?'),
				(string)($round['votesAgainst'] ?? '?'),
				(string)($round['votesAbstain'] ?? '?'),
				$round['result']
			);
		}

		return $lines;
	}//end renderVotesSection()

	/**
	 * Render section 4 (Besluiten) of the markdown rendition.
	 *
	 * @param array<int, array<string, mixed>> $decisions The package's decision texts
	 *
	 * @return string[] Markdown lines
	 *
	 * @spec openspec/specs/resolution-minutes/spec.md
	 */
	private function renderDecisionsSection(array $decisions): array {
		$lines = [];
		$lines[] = '';
		$lines[] = '## 4. Besluiten';
		$lines[] = '';
		if (count($decisions) === 0) {
			$lines[] = '_Geen besluiten geregistreerd._';
		}

		foreach ($decisions as $decision) {
			$lines[] = '### ' . $decision['title'];
			if ($decision['legalBasis'] !== '') {
				$lines[] = 'Gelet op: ' . $decision['legalBasis'];
			}

			$lines[] = 'Uitkomst: ' . $decision['outcome'] . ' (' . $decision['decisionDate'] . ')';
			if ($decision['text'] !== '') {
				$lines[] = '';
				$lines[] = $decision['text'];
			}

			$lines[] = '';
		}

		return $lines;
	}//end renderDecisionsSection()
}//end class
