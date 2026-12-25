<?php

/**
 * TranslatesText — a message in the reader's language, or the English source.
 *
 * WHY THIS IS A TRAIT. Seventy-six controllers and services each carried the
 * same private helper around an optional IL10N. One body in one place keeps
 * the fallback (no translator: the source text) identical everywhere, without
 * a static call into another class.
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
trait TranslatesText {
	/**
	 * A message in the reader's language.
	 *
	 * @param string $text The English source.
	 *
	 * @return string The translated text, or the source without a translator.
	 *
	 * @spec exclude Shared l10n helper; the user-facing messages are specified with the classes that pass them.
	 */
	private function translate(string $text): string {
		return ($this->l10n?->t($text) ?? $text);

	}//end translate()
}//end trait
