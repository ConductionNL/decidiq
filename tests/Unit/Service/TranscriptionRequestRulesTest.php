<?php

/**
 * Unit tests for TranscriptionRequestRules: the attach and submit checks.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/meeting-transcription/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DomainException;
use InvalidArgumentException;
use OCA\Decidiq\Service\TranscriptionRequestRules;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

final class TranscriptionRequestRulesTest extends TestCase {

	/**
	 * Both known source types with a path and a consent pass.
	 *
	 * @return void
	 */
	public function testAttachableAcceptsBothSourceTypes(): void {
		$rules = new TranscriptionRequestRules();
		$rules->assertAttachable(sourceType: 'talk-recording', sourcePath: '/Talk/rec.ogg', confirmedBy: 'chair');
		$rules->assertAttachable(sourceType: 'uploaded-file', sourcePath: '/Docs/meeting.mp3', confirmedBy: 'chair');
		$this->addToAssertionCount(2);
	}//end testAttachableAcceptsBothSourceTypes()

	/**
	 * An unknown source type is refused with 422.
	 *
	 * @return void
	 */
	public function testAttachableRefusesUnknownSourceType(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid source type.');
		$this->expectExceptionCode(422);
		(new TranscriptionRequestRules())->assertAttachable(sourceType: 'youtube', sourcePath: '/x', confirmedBy: 'chair');
	}//end testAttachableRefusesUnknownSourceType()

	/**
	 * A blank source path is refused with the translated message.
	 *
	 * @return void
	 */
	public function testAttachableRefusesBlankPath(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('[nl] A source file path is required.');
		$this->expectExceptionCode(422);
		$this->rulesWithL10n()->assertAttachable(sourceType: 'uploaded-file', sourcePath: '   ', confirmedBy: 'chair');
	}//end testAttachableRefusesBlankPath()

	/**
	 * A blank consent confirmation is refused.
	 *
	 * @return void
	 */
	public function testAttachableRefusesBlankConsent(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('A consent confirmation is required.');
		$this->expectExceptionCode(422);
		(new TranscriptionRequestRules())->assertAttachable(sourceType: 'uploaded-file', sourcePath: '/x.mp3', confirmedBy: ' ');
	}//end testAttachableRefusesBlankConsent()

	/**
	 * A transcript with consent and an available provider passes.
	 *
	 * @return void
	 */
	public function testSubmittableWithConsentAndProvider(): void {
		$asked = 0;
		(new TranscriptionRequestRules())->assertSubmittable(
			transcript: ['consent' => ['confirmedBy' => 'chair']],
			providerAvailable: static function () use (&$asked): bool {
				$asked++;
				return true;
			}
		);
		$this->assertSame(1, $asked);
	}//end testSubmittableWithConsentAndProvider()

	/**
	 * Missing, non-array or blank consent is refused before the provider is asked.
	 *
	 * @return void
	 */
	public function testSubmittableRefusesWithoutConsent(): void {
		foreach ([[], ['consent' => 'yes'], ['consent' => ['confirmedBy' => '  ']], ['consent' => []]] as $transcript) {
			$asked = false;
			try {
				$this->rulesWithL10n()->assertSubmittable(
					transcript: $transcript,
					providerAvailable: static function () use (&$asked): bool {
						$asked = true;
						return true;
					}
				);
				$this->fail('Expected a DomainException.');
			} catch (DomainException $e) {
				$this->assertSame('[nl] Consent is required before a transcription can be requested.', $e->getMessage());
				$this->assertSame(422, $e->getCode());
				$this->assertFalse($asked);
			}
		}
	}//end testSubmittableRefusesWithoutConsent()

	/**
	 * No speech-to-text provider gives 503.
	 *
	 * @return void
	 */
	public function testSubmittableRefusesWithoutProvider(): void {
		$this->expectException(DomainException::class);
		$this->expectExceptionMessage('No speech-to-text provider is available on this server.');
		$this->expectExceptionCode(503);
		(new TranscriptionRequestRules())->assertSubmittable(
			transcript: ['consent' => ['confirmedBy' => 'chair']],
			providerAvailable: static fn (): bool => false
		);
	}//end testSubmittableRefusesWithoutProvider()

	/**
	 * Rules whose IL10N prefixes every message, so translation is visible.
	 *
	 * @return TranscriptionRequestRules
	 */
	private function rulesWithL10n(): TranscriptionRequestRules {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => '[nl] ' . $text);
		return new TranscriptionRequestRules(l10n: $l10n);
	}//end rulesWithL10n()
}//end class
