<?php

/**
 * Decidiq Annotation Refused Exception
 *
 * An annotation that cannot be saved as asked: an unknown type or visibility,
 * a faction share by someone in no faction, a body share without a meeting,
 * a page below one, or an anchor outside the page. Answered as 422.
 *
 * @category Exception
 * @package  OCA\Decidiq\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-document-annotations/specs/document-annotations/spec.md#requirement-req-ann-002-visibility-is-private-by-default-and-enforced-server-side
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Exception;
use RuntimeException;

/**
 * An annotation write refused for its content.
 *
 * @spec openspec/changes/archive/2026-11-29-document-annotations/specs/document-annotations/spec.md#requirement-req-ann-002-visibility-is-private-by-default-and-enforced-server-side
 */
class AnnotationRefusedException extends RuntimeException {

	/**
	 * The English source sentence, before its values are filled in.
	 *
	 * @var string
	 */
	private readonly string $source;

	/**
	 * Constructor.
	 *
	 * @param string   $message The English sentence, with %s placeholders for $params.
	 * @param string[] $params  Values for the placeholders.
	 */
	public function __construct(string $message='', private readonly array $params=[]) {
		$this->source = $message;
		parent::__construct(message: vsprintf($message, $params));
	}//end __construct()

	/**
	 * The English source sentence, to translate.
	 *
	 * @return string
	 */
	public function getSource(): string {
		return $this->source;
	}//end getSource()

	/**
	 * The values for the source sentence's placeholders.
	 *
	 * @return string[]
	 */
	public function getParams(): array {
		return $this->params;
	}//end getParams()
}//end class
