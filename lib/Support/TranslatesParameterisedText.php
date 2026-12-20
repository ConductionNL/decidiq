<?php

/**
 * TranslatesParameterisedText — a message with %s parameters in the reader's
 * language, or the English source with its parameters filled in.
 *
 * WHY THIS IS A TRAIT. Twenty-one services each carried the same private
 * helper around an optional IL10N. One body in one place keeps the fallback
 * (no translator: vsprintf over the source) identical everywhere, without a
 * static call into another class. TranslatesText is the parameterless twin.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Support
 * @package  OCA\Decidiq\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Support;

/**
 * Translates through the using class's optional `$l10n` (an `?IL10N`).
 *
 * @spec exclude Shared l10n helper; the user-facing messages are specified with the classes that pass them.
 */
trait TranslatesParameterisedText {
	/**
	 * A message in the reader's language, with its parameters filled in.
	 *
	 * @param string            $text       The English source, with %s placeholders.
	 * @param array<int, mixed> $parameters The values for the placeholders.
	 *
	 * @return string The translated text, or the filled-in source without a translator.
	 *
	 * @spec exclude Shared l10n helper; the user-facing messages are specified with the classes that pass them.
	 */
	private function translate(string $text, array $parameters=[]): string {
		return ($this->l10n?->t($text, $parameters) ?? vsprintf($text, $parameters));

	}//end translate()
}//end trait
