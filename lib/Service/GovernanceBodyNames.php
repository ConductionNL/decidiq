<?php

/**
 * Governance Body Names
 *
 * Reads the name of a governance body for the texts that mention it.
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
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use Throwable;

/**
 * The name of a governance body, read with the caller's rights.
 *
 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded
 */
class GovernanceBodyNames {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService Reads governance bodies.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
	) {
	}//end __construct()

	/**
	 * A governance body's name, or '' when it has none or cannot be read.
	 *
	 * @param string $bodyId The body's id.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-004-forwarded-motions-are-linked-to-their-source-and-marked-as-forwarded
	 */
	public function nameOf(string $bodyId): string {
		if ($bodyId === '') {
			return '';
		}

		try {
			$this->objectService->setRegister('decidiq');
			$this->objectService->setSchema('governance-body');
			$body = $this->objectService->find($bodyId);
		} catch (Throwable) {
			return '';
		}

		return trim((string)($body?->getObject()['name'] ?? ''));

	}//end nameOf()
}//end class
