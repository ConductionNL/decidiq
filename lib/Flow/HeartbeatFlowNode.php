<?php

/**
 * Decidiq HeartbeatFlowNode: what every pausing Decidiq flow node shares.
 *
 * Both Decidiq call nodes (request-decision and committee-step) are offered
 * in admin and user flows, list their config keys from a class constant,
 * park on a heartbeat suspension until their subject is decided, and write
 * the outcome onto every item under one key. That plumbing lives here once;
 * each node keeps what it waits for and how it reads it.
 *
 * A using class declares `NODE_ID`, `CONFIG_KEYS`, `DEFAULT_HEARTBEAT_MINUTES`
 * and `MIN_HEARTBEAT_MINUTES`, and says what it waits for in `waitingFor()`.
 *
 * @category Flow
 * @package  OCA\Decidiq\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-001-decidiq-contributes-a-request-decision-node
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Flow;

use DateTime;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use OCP\WorkflowEngine\IManager;

/**
 * The catalogue plumbing, the heartbeat and the outcome writer of a Decidiq flow node.
 *
 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-001-decidiq-contributes-a-request-decision-node
 */
trait HeartbeatFlowNode {
	/**
	 * This node's catalogue id.
	 *
	 * @return string The namespaced node id.
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-001-decidiq-contributes-a-request-decision-node
	 */
	public function getId(): string {
		return self::NODE_ID;

	}//end getId()

	/**
	 * Where this node may be offered: admin and user flows.
	 *
	 * @param int $scope The Nextcloud workflow scope.
	 *
	 * @return bool True when available in this scope.
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-001-decidiq-contributes-a-request-decision-node
	 */
	public function isAvailableForScope(int $scope): bool {
		return in_array($scope, [IManager::SCOPE_ADMIN, IManager::SCOPE_USER], true);

	}//end isAvailableForScope()

	/**
	 * Every config key this node reads.
	 *
	 * @return array<int, string> The accepted top-level config keys.
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-001-decidiq-contributes-a-request-decision-node
	 */
	public function configKeys(): array {
		return self::CONFIG_KEYS;

	}//end configKeys()

	/**
	 * What the paused run waits for, for the suspension's reason.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return string The reason, e.g. `waiting for a decision: <question>`.
	 */
	abstract protected function waitingFor(array $config): string;

	/**
	 * Write the outcome onto every item, under one key.
	 *
	 * @param array<int, mixed>    $items   The items to pass on.
	 * @param string               $key     The key the outcome is written under.
	 * @param array<string, mixed> $outcome The outcome bag.
	 *
	 * @return array<int, mixed> The items, each carrying the outcome.
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-005-the-output-matches-dossiqrequestdecision
	 */
	private static function withOutcome(array $items, string $key, array $outcome): array {
		$out = [];
		foreach ($items as $item) {
			if (is_array($item) === true) {
				$json         = (array)($item['json'] ?? []);
				$json[$key]   = $outcome;
				$item['json'] = $json;
			}

			$out[] = $item;
		}

		return $out;

	}//end withOutcome()

	/**
	 * The suspension this node parks on until its next heartbeat.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return FlowSuspension The suspension to throw.
	 *
	 * @spec openspec/specs/flow-request-decision/spec.md#requirement-req-frd-004-the-step-advances-on-its-decision-not-on-a-signal
	 */
	private function suspension(array $config): FlowSuspension {
		$minutes = (int)($config['heartbeatMinutes'] ?? self::DEFAULT_HEARTBEAT_MINUTES);
		if ($minutes < self::MIN_HEARTBEAT_MINUTES) {
			$minutes = self::MIN_HEARTBEAT_MINUTES;
		}

		return new FlowSuspension(
			resumeAt: (new DateTime())->modify('+' . $minutes . ' minutes'),
			reason: $this->waitingFor(config: $config)
		);

	}//end suspension()
}//end trait
