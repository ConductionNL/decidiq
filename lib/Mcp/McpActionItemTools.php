<?php

/**
 * Decidiq MCP Action Item Tools
 *
 * Implements the two action-item MCP tools — decidesk.listOpenActionItems and
 * decidesk.addActionItem — behind the DecidiqToolProvider dispatcher.
 *
 * @category Mcp
 * @package  OCA\Decidiq\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/mcp-tools/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Mcp;

use OCA\Decidiq\Kernel\Contracts\ActionItemWriterInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The action-item half of the Decidiq MCP tool catalogue.
 *
 * Extracted from DecidiqToolProvider (which now only dispatches) so that the
 * two handlers and their supporting logic form a class of their own rather
 * than 270 lines inside a 1200-line provider.
 *
 * @spec openspec/specs/mcp-tools/spec.md
 */
class McpActionItemTools {

	/**
	 * Constructor for the McpActionItemTools.
	 *
	 * @param ContainerInterface $container DI container, used to resolve ActionItemWriter (OpenRegister now arrives as $objectService)
	 * @param LoggerInterface $logger The PSR-3 logger
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 * @param McpMeetingGate $gate Loads meetings and enforces per-object authorisation
	 * @param McpSourceFormatter $formatter Builds the citation payloads and error envelopes
	 * @param McpArgumentValidator $validator Validates the LLM-supplied tool arguments
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly ObjectServiceInterface $objectService,
		private readonly McpMeetingGate $gate,
		private readonly McpSourceFormatter $formatter,
		private readonly McpArgumentValidator $validator,
	) {
	}//end __construct()

	/**
	 * Handle decidesk.listOpenActionItems.
	 *
	 * Returns incomplete action items scoped to mine or all visible.
	 *
	 * @param array<string, mixed> $args Tool arguments
	 *
	 * @return array<string, mixed> The tool result.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	public function listOpenActionItems(array $args): array {
		$scope = $args['scope'] ?? 'mine';
		$limit = 20;
		if (isset($args['limit']) === true) {
			$limit = (int)$args['limit'];
		}

		$invalid = $this->validator->validateScopeAndLimit(scope: $scope, limit: $limit);
		if ($invalid !== null) {
			return $invalid;
		}

		$signedOut = $this->gate->signedOutError();
		if ($signedOut !== null) {
			return $signedOut;
		}

		try {
			return $this->collectOpenActionItems(scope: (string)$scope, limit: $limit);
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq MCP: listOpenActionItems failed',
				['exception' => $e->getMessage()]
			);
			return $this->formatter->error(
				code: 'internal_error',
				message: 'Failed to retrieve action items. See server log for details.'
			);
		}//end try

	}//end listOpenActionItems()

	/**
	 * Handle decidesk.addActionItem.
	 *
	 * Creates an action item attached to a meeting.
	 *
	 * @param array<string, mixed> $args Tool arguments
	 *
	 * @return array<string, mixed> The tool result.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	public function addActionItem(array $args): array {
		$invalid = $this->validator->validateActionItemArgs(args: $args);
		if ($invalid !== null) {
			return $invalid;
		}

		$resolved = $this->gate->authorise(
			meetingUuid: ($args['meetingUuid'] ?? null),
			requirement: 'participant'
		);
		if (isset($resolved['error']) === true) {
			return $resolved['error'];
		}

		try {
			return $this->createActionItem(
				args: $args,
				meeting: $resolved['meeting'],
				meetingUuid: $resolved['uuid']
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Decidiq MCP: addActionItem failed',
				['meetingUuid' => $resolved['uuid'], 'exception' => $e->getMessage()]
			);
			return $this->formatter->error(
				code: 'internal_error',
				message: 'Failed to create action item. See server log for details.'
			);
		}//end try

	}//end addActionItem()

	/**
	 * Query and shape the open action items for one scope.
	 *
	 * For scope=all, non-admins see only items linked to meetings they
	 * participate in — this prevents cross-governance-body data exposure
	 * (OWASP A01:2021 / ADR-005).
	 *
	 * @param string $scope Either "mine" or "all"
	 * @param int $limit Maximum number of items to return
	 *
	 * @return array<string, mixed> The success payload.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	private function collectOpenActionItems(string $scope, int $limit): array {
		$currentUserId = $this->gate->currentUserId();

		$filters = [
			'register' => 'decidiq',
			'schema' => 'action-item',
			'completed' => false,
			'_limit' => $limit,
		];

		if ($scope === 'mine') {
			$filters['assignee'] = $currentUserId;
		}

		$rawItems = $this->objectService->findAll(['filters' => $filters]);

		$allowedUuids = null;
		if ($scope === 'all') {
			$allowedUuids = $this->gate->callerMeetingUuids(userId: $currentUserId);
		}

		[$items, $sources] = $this->visibleItems(rawItems: $rawItems, allowedUuids: $allowedUuids);

		return $this->formatter->withSources(
			payload: [
				'success' => true,
				'items' => $items,
			],
			sources: $sources
		);

	}//end collectOpenActionItems()

	/**
	 * The action items inside the caller's scope, shaped, with their sources.
	 *
	 * @param iterable<mixed>    $rawItems     What findAll returned
	 * @param array<string>|null $allowedUuids The caller's meetings, or null for no meeting limit
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: array<int, mixed>} The items and their sources.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	private function visibleItems(iterable $rawItems, ?array $allowedUuids): array {
		$items = [];
		$sources = [];
		foreach ($rawItems as $raw) {
			$item = $this->formatter->toArray(item: $raw);
			if ($this->isVisible(item: $item, allowedUuids: $allowedUuids) === false) {
				continue;
			}

			$items[]   = $item;
			$label     = (string)($item['title'] ?? $item['name'] ?? 'Action item');
			$sources[] = $this->formatter->source(type: 'decidesk.actionItem', uuid: $this->formatter->extractUuid(item: $item), label: $label);
		}//end foreach

		return [$items, $sources];
	}//end visibleItems()

	/**
	 * Decide whether one action item falls inside the caller's meeting scope.
	 *
	 * @param array<string, mixed> $item The normalised action item
	 * @param array<string>|null $allowedUuids The caller's meeting UUIDs, or null for unrestricted
	 *
	 * @return bool True when the item may be shown.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	private function isVisible(array $item, ?array $allowedUuids): bool {
		if ($allowedUuids === null) {
			return true;
		}

		$itemMeetingId = $this->meetingIdOf(item: $item);
		if ($itemMeetingId === null) {
			return false;
		}

		return in_array($itemMeetingId, $allowedUuids, true);
	}//end isVisible()

	/**
	 * Pick the meeting UUID an action item is linked to.
	 *
	 * Handles both the flattened `@self.relations.meeting` shape and the
	 * relations-array shape returned by different OpenRegister versions.
	 *
	 * @param array<string, mixed> $item The normalised action item
	 *
	 * @return string|null The meeting UUID, or null when absent.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	private function meetingIdOf(array $item): ?string {
		$itemMeetingId = $item['@self']['relations']['meeting'] ?? $item['meeting'] ?? null;
		if ($itemMeetingId !== null) {
			return (string)$itemMeetingId;
		}

		foreach (($item['relations'] ?? []) as $rel) {
			if (is_array($rel) === true && ($rel['schema'] ?? '') === 'meeting') {
				$relatedId = $rel['id'] ?? null;
				if ($relatedId === null) {
					return null;
				}

				return (string)$relatedId;
			}
		}

		return null;
	}//end meetingIdOf()

	/**
	 * Write the canonical CalDAV VTODO action item and shape the result.
	 *
	 * The action-item schema is a read-only VTODO projection (ADR-002 source of
	 * truth), so the write goes through ActionItemWriter rather than
	 * ObjectService::saveObject; the Deck integration leaf renders it as a
	 * board card (ADR-019).
	 *
	 * @param array<string, mixed> $args The validated tool arguments
	 * @param array<string, mixed> $meeting The authorised meeting
	 * @param string $meetingUuid The meeting UUID
	 *
	 * @return array<string, mixed> The tool result.
	 *
	 * @spec openspec/specs/mcp-tools/spec.md
	 */
	private function createActionItem(array $args, array $meeting, string $meetingUuid): array {
		$writer = $this->container->get(ActionItemWriterInterface::class);
		$saved  = $writer->create(item: self::actionItemData(args: $args, meetingUuid: $meetingUuid));
		if ($saved === null) {
			return $this->formatter->error(
				code: 'create_failed',
				message: 'Could not create the action item.'
			);
		}

		return $this->createdResult(saved: $saved, about: ['title' => (string)$args['title'], 'meetingUuid' => $meetingUuid, 'meeting' => $meeting]);

	}//end createActionItem()

	/**
	 * The action item to create: open, on the meeting, with the optional assignee and due date.
	 *
	 * @param array<string, mixed> $args        The validated tool arguments
	 * @param string               $meetingUuid The meeting UUID
	 *
	 * @return array<string, mixed> The action item data.
	 */
	private static function actionItemData(array $args, string $meetingUuid): array {
		$actionItemData = [
			'title' => (string)$args['title'],
			'taskStatus' => 'open',
			'relations' => ['Meeting' => [$meetingUuid]],
		];

		foreach (['assigneeUserId' => 'assignee', 'dueDate' => 'dueDate'] as $arg => $field) {
			$value = (string)($args[$arg] ?? '');
			if ($value !== '') {
				$actionItemData[$field] = $value;
			}
		}

		return $actionItemData;

	}//end actionItemData()

	/**
	 * The tool result for a created action item, with its sources.
	 *
	 * @param array<string, mixed> $saved The created action item
	 * @param array<string, mixed> $about Its `title`, and the `meetingUuid` and `meeting` it is on
	 *
	 * @return array<string, mixed> The tool result.
	 */
	private function createdResult(array $saved, array $about): array {
		$itemUuid = (string)($saved['uid'] ?? $saved['id'] ?? '');

		return [
			'success' => true,
			'created' => true,
			'actionItem' => $saved,
			'sources' => [
				$this->formatter->source(type: 'decidesk.actionItem', uuid: $itemUuid, label: $about['title']),
				$this->formatter->meetingSource(meetingUuid: $about['meetingUuid'], meeting: $about['meeting']),
			],
		];

	}//end createdResult()
}//end class
