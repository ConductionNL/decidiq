<?php

/**
 * Unit tests for TranslatesParameterisedText: a message goes through the
 * using class's translator when it has one, and is filled in from the English
 * source when it has none.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude Shared l10n helper; the user-facing messages are specified with the classes that pass them.
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Support;

use OCA\Decidiq\Support\TranslatesParameterisedText;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

final class TranslatesParameterisedTextTest extends TestCase {

	/**
	 * A class that uses the trait, with or without a translator.
	 *
	 * @param IL10N|null $l10n The translator, or null for none.
	 *
	 * @return object An object whose say() returns the translated message.
	 */
	private function speaker(?IL10N $l10n): object {
		return new class($l10n) {
			use TranslatesParameterisedText;

			/**
			 * Constructor.
			 *
			 * @param IL10N|null $l10n The translator.
			 */
			public function __construct(private readonly ?IL10N $l10n) {
			}

			/**
			 * Say a message.
			 *
			 * @param string            $text       The source text.
			 * @param array<int, mixed> $parameters The values.
			 *
			 * @return string
			 */
			public function say(string $text, array $parameters=[]): string {
				return $this->translate($text, $parameters);
			}
		};
	}//end speaker()

	/**
	 * With a translator the text and parameters go to it and its answer is returned.
	 *
	 * @return void
	 */
	public function testATranslatorGetsTheTextAndParameters(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->expects($this->once())
			->method('t')
			->with('%s voted on %s', ['alice', 'motion 4'])
			->willReturn('alice stemde over motie 4');

		$this->assertSame('alice stemde over motie 4', $this->speaker($l10n)->say('%s voted on %s', ['alice', 'motion 4']));
	}//end testATranslatorGetsTheTextAndParameters()

	/**
	 * Without a translator the English source is filled in with the parameters.
	 *
	 * @return void
	 */
	public function testWithoutATranslatorTheSourceIsFilledIn(): void {
		$this->assertSame('alice voted on motion 4', $this->speaker(null)->say('%s voted on %s', ['alice', 'motion 4']));
	}//end testWithoutATranslatorTheSourceIsFilledIn()

	/**
	 * Without a translator and without parameters the text comes back as it is.
	 *
	 * @return void
	 */
	public function testWithoutParametersTheTextComesBackAsItIs(): void {
		$this->assertSame('Meeting closed', $this->speaker(null)->say('Meeting closed'));
	}//end testWithoutParametersTheTextComesBackAsItIs()
}//end class
