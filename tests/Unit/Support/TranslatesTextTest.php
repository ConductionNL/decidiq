<?php

/**
 * Unit tests for TranslatesText and TranslatesParameterisedText.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Support;

use OCA\Decidiq\Support\TranslatesParameterisedText;
use OCA\Decidiq\Support\TranslatesText;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * Text goes through the optional translator, and falls back to the English source.

 * The named-parameter sniff is for calls into our own code. These are PHPUnit
 * assertions and anonymous-class methods, so it does not apply (the same
 * exemption FilinqPdfTest takes).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
class TranslatesTextTest extends TestCase {

	/**
	 * A user of the plain trait.
	 *
	 * @param IL10N|null $l10n The translator.
	 *
	 * @return object
	 */
	private function plain(?IL10N $l10n): object {
		return new class ($l10n) {
			use TranslatesText;

			/**
			 * Build with the translator.
			 *
			 * @param IL10N|null $l10n The translator.
			 */
			public function __construct(private readonly ?IL10N $l10n) {
			}//end __construct()

			/**
			 * Expose the helper.
			 *
			 * @param string $text The source.
			 *
			 * @return string
			 */
			public function say(string $text): string {
				return $this->translate($text);
			}//end say()
		};
	}//end plain()

	/**
	 * A user of the parameterised trait.
	 *
	 * @param IL10N|null $l10n The translator.
	 *
	 * @return object
	 */
	private function parameterised(?IL10N $l10n): object {
		return new class ($l10n) {
			use TranslatesParameterisedText;

			/**
			 * Build with the translator.
			 *
			 * @param IL10N|null $l10n The translator.
			 */
			public function __construct(private readonly ?IL10N $l10n) {
			}//end __construct()

			/**
			 * Expose the helper.
			 *
			 * @param string $text   The source.
			 * @param array  $params The values.
			 *
			 * @return string
			 */
			public function say(string $text, array $params=[]): string {
				return $this->translate($text, $params);
			}//end say()
		};
	}//end parameterised()

	/**
	 * Without a translator the source comes back.
	 *
	 * @return void
	 */
	public function testWithoutATranslatorTheSourceComesBack(): void {
		self::assertSame('Approve', $this->plain(null)->say('Approve'));
	}//end testWithoutATranslatorTheSourceComesBack()

	/**
	 * With a translator its answer is used.
	 *
	 * @return void
	 */
	public function testATranslatorsAnswerIsUsed(): void {
		$l10n = self::createMock(IL10N::class);
		$l10n->expects(self::once())->method('t')->with('Approve')->willReturn('Goedkeuren');

		self::assertSame('Goedkeuren', $this->plain($l10n)->say('Approve'));
	}//end testATranslatorsAnswerIsUsed()

	/**
	 * Without a translator the placeholders are filled in on the source.
	 *
	 * @return void
	 */
	public function testParametersAreFilledInWithoutATranslator(): void {
		self::assertSame('Vote 2 of 5', $this->parameterised(null)->say('Vote %s of %s', [2, 5]));
		self::assertSame('No parameters', $this->parameterised(null)->say('No parameters'));
	}//end testParametersAreFilledInWithoutATranslator()

	/**
	 * With a translator the text and its parameters are handed over.
	 *
	 * @return void
	 */
	public function testTheTranslatorGetsTheParameters(): void {
		$l10n = self::createMock(IL10N::class);
		$l10n->expects(self::once())->method('t')->with('Vote %s of %s', [2, 5])->willReturn('Stem 2 van 5');

		self::assertSame('Stem 2 van 5', $this->parameterised($l10n)->say('Vote %s of %s', [2, 5]));
	}//end testTheTranslatorGetsTheParameters()
}//end class
