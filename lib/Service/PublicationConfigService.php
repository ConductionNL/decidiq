<?php

/**
 * Decidiq Publication Config Service
 *
 * Reads and writes the per-governance-body publication configuration
 * (target OpenCatalogi catalog, per-type publication policy, attendance
 * rendering policy) stored as a single JSON blob in IAppConfig.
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
 * @spec openspec/specs/public-publication/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\PublicationConfigServiceInterface;
use OCP\IAppConfig;
use Override;

/**
 * Stores publication configuration per governance body as app config — no
 * bespoke tables (ADR-022). The config blob shape is:
 *   { "<bodyId>": { "catalog": "<id>", "policy": { "decision": "manual-only"|"prompt-on-transition", ... }, "attendance": "counts"|"role-holders" } }
 *
 * @spec openspec/specs/public-publication/spec.md
 *
 * @psalm-api Reached through PublicationConfigServiceInterface, so psalm sees no caller of its public methods.
 */
class PublicationConfigService implements PublicationConfigServiceInterface {
	/**
	 * IAppConfig key the publication configuration blob is stored under.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'publication_config';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig App configuration store.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Read the full publication configuration blob.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return array<string,mixed> Map of bodyId => body config.
	 */
	#[Override]
	public function getAll(): array {
		$raw = $this->appConfig->getValueString(AppIdentity::APP_ID, self::CONFIG_KEY, '');
		if ($raw === '') {
			return [];
		}

		$decoded = json_decode($raw, true);
		if (is_array($decoded) === false) {
			return [];
		}

		return $decoded;
	}//end getAll()

	/**
	 * Resolve the configuration for one governance body, with safe defaults.
	 *
	 * @param string $bodyId UUID of the GovernanceBody.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return array{catalog:string,policy:array<string,string>,attendance:string}
	 */
	public function getForBody(string $bodyId): array {
		$all = $this->getAll();
		$body = ($all[$bodyId] ?? []);

		$policy = [];
		if (isset($body['policy']) === true && is_array($body['policy']) === true) {
			$policy = $body['policy'];
		}

		return [
			'catalog' => (string)($body['catalog'] ?? ''),
			'policy' => $policy,
			'attendance' => $this->attendanceOf(body: $body),
		];

	}//end getForBody()

	/**
	 * Resolve the publication policy for a (body, source type) pair.
	 *
	 * @param string $bodyId UUID of the GovernanceBody.
	 * @param string $sourceType One of decision|agenda|minutes.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return string 'manual-only' (default) or 'prompt-on-transition'.
	 */
	public function getPolicy(string $bodyId, string $sourceType): string {
		$body = $this->getForBody(bodyId: $bodyId);
		$value = ($body['policy'][$sourceType] ?? 'manual-only');
		if (in_array($value, self::POLICIES, true) === false) {
			return 'manual-only';
		}

		return $value;
	}//end getPolicy()

	/**
	 * Persist the full publication configuration blob.
	 *
	 * Validates policy + attendance enums; unknown values are dropped to keep
	 * the stored blob well-formed.
	 *
	 * @param array<string,mixed> $config Map of bodyId => body config.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return array<string,mixed> The normalised, persisted config.
	 */
	#[Override]
	public function save(array $config): array {
		$clean = [];
		foreach ($config as $bodyId => $body) {
			if (is_array($body) === true) {
				$clean[(string)$bodyId] = $this->cleanBody(body: $body);
			}
		}

		$encoded = json_encode($clean, (JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
		if ($encoded === false) {
			$encoded = '{}';
		}

		$this->appConfig->setValueString(AppIdentity::APP_ID, self::CONFIG_KEY, $encoded);

		return $clean;
	}//end save()

	/**
	 * One body's configuration with only known policies and attendance kept.
	 *
	 * @param array<string,mixed> $body The body's submitted configuration.
	 *
	 * @return array{catalog: string, policy: array<string,string>, attendance: string}
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	private function cleanBody(array $body): array {
		return [
			'catalog' => (string)($body['catalog'] ?? ''),
			'policy' => $this->cleanPolicy(rawPolicy: ($body['policy'] ?? [])),
			'attendance' => $this->attendanceOf(body: $body),
		];
	}//end cleanBody()

	/**
	 * The known publication policy per document type.
	 *
	 * @param mixed $rawPolicy The submitted policy map.
	 *
	 * @return array<string,string>
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	private function cleanPolicy(mixed $rawPolicy): array {
		if (is_array($rawPolicy) === false) {
			return [];
		}

		$policy = [];
		foreach (['decision', 'agenda', 'minutes'] as $type) {
			$value = ($rawPolicy[$type] ?? null);
			if (in_array($value, self::POLICIES, true) === true) {
				$policy[$type] = $value;
			}
		}

		return $policy;
	}//end cleanPolicy()

	/**
	 * The body's attendance policy, 'counts' unless it names a known one.
	 *
	 * @param array<string,mixed> $body The body's configuration.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	private function attendanceOf(array $body): string {
		$attendance = ($body['attendance'] ?? 'counts');
		if (in_array($attendance, self::ATTENDANCE_POLICIES, true) === false) {
			return 'counts';
		}

		return $attendance;
	}//end attendanceOf()
}//end class
