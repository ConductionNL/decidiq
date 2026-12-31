<?php

/**
 * Decidiq Signing Answer
 *
 * Reads the response body of an integriq call. Kept apart from
 * EIDASSignatureService, which owns the transport through integriq.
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
 * @spec openspec/specs/p2-minutes-and-decisions-core-t3/spec.md#requirement-req-ses-001-send-for-signature-in-a-chosen-order-and-store-the-signed-copy
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

/**
 * Read the body of an integriq call answer.
 *
 * @spec openspec/specs/p2-minutes-and-decisions-core-t3/spec.md#requirement-req-ses-001-send-for-signature-in-a-chosen-order-and-store-the-signed-copy
 */
class SigningAnswer {

	/**
	 * The response body of an integriq call.
	 *
	 * The integriq CallService::call() returns the call log as an OpenRegister
	 * object whose data holds `response.body`. An older call log exposed
	 * `getResponse()`; both are read.
	 *
	 * @param mixed $response The call log.
	 *
	 * @return string The raw body, or an empty string.
	 *
	 * @spec openspec/specs/p2-minutes-and-decisions-core-t3/spec.md#requirement-req-ses-001-send-for-signature-in-a-chosen-order-and-store-the-signed-copy
	 */
	public function body(mixed $response): string {
		if (is_object($response) === false) {
			return '';
		}

		$body = $this->objectBody(response: $response);
		if ($body !== '') {
			return $body;
		}

		if (method_exists($response, 'getResponse') === true) {
			$raw = $response->getResponse();
			return (string)($raw['body'] ?? '');
		}

		return '';
	}//end body()

	/**
	 * The raw body of a call-log object holding `response.body`, or ''.
	 *
	 * @param object $response The call log.
	 *
	 * @return string
	 */
	private function objectBody(object $response): string {
		if (method_exists($response, 'getObject') === false) {
			return '';
		}

		$data = (array)$response->getObject();
		$body = ($data['response']['body'] ?? null);
		if (is_string($body) === true && $body !== '') {
			return $body;
		}

		return '';
	}//end objectBody()
}//end class
