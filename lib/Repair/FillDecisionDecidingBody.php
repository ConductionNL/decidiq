<?php

/**
 * Fills the deciding body of existing decisions from their meeting, once.
 *
 * @category Repair
 * @package  OCA\Decidiq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-insight-decisions-report-by-period-and-body/specs/dashboard/spec.md#requirement-req-drp-001-a-decision-names-the-body-that-took-it
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Repair;

use OCA\Decidiq\Listener\DecisionDecidingBodyListener;
use OCA\Decidiq\Service\ObjectRef;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Every decision with a meeting and no `decidingBody` gets its meeting's
 * governance body. A decision that already names a body is left alone, so a
 * second run changes nothing. Decisions without a meeting stay empty.
 *
 * @spec openspec/changes/archive/2026-11-24-insight-decisions-report-by-period-and-body/specs/dashboard/spec.md#requirement-req-drp-001-a-decision-names-the-body-that-took-it
 *
 * @psalm-api Reached through IRepairStep, so psalm sees no caller of its public methods.
 */
class FillDecisionDecidingBody implements IRepairStep {

	/**
	 * The register slug.
	 *
	 * @var string
	 */
	private const REGISTER = 'decidiq';

	/**
	 * How many decisions are read per page.
	 *
	 * @var int
	 */
	private const PAGE = 500;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 * @param LoggerInterface        $logger        Logger.
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Step name shown by `occ maintenance:repair`.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-24-insight-decisions-report-by-period-and-body/specs/dashboard/spec.md#requirement-req-drp-001-a-decision-names-the-body-that-took-it
	 */
	#[Override]
	public function getName(): string {
		return 'Fill the deciding body of decisions from their meeting';
	}//end getName()

	/**
	 * Fill every decision that has a meeting and no deciding body.
	 *
	 * @param IOutput $output Repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-insight-decisions-report-by-period-and-body/specs/dashboard/spec.md#requirement-req-drp-001-a-decision-names-the-body-that-took-it
	 */
	#[Override]
	public function run(IOutput $output): void {
		$filled  = 0;
		$bodies  = [];
		$offset  = 0;
		do {
			$page = $this->page(offset: $offset);
			foreach ($page as $decision) {
				$filled += $this->fill(decision: $decision, bodies: $bodies);
			}

			$offset   += self::PAGE;
			$pageSize = count($page);
		} while ($pageSize === self::PAGE);

		$output->info(sprintf('FillDecisionDecidingBody: %d decision(s) got their deciding body.', $filled));
	}//end run()

	/**
	 * One page of decisions, as arrays; none when they cannot be read.
	 *
	 * @param int $offset Where the page starts.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function page(int $offset): array {
		try {
			$found = $this->objectService->findAll(
				config: [
					'filters' => ['register' => self::REGISTER, 'schema' => DecisionDecidingBodyListener::SCHEMA],
					'limit' => self::PAGE,
					'offset' => $offset,
				],
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->info('Decidiq: FillDecisionDecidingBody found no decisions', ['exception' => $e->getMessage()]);
			return [];
		}

		return self::rowsOf(found: ($found['results'] ?? $found));
	}//end page()

	/**
	 * The rows of a find result as arrays, skipping what is neither an array nor serialisable.
	 *
	 * @param iterable<mixed> $found The rows found.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function rowsOf(iterable $found): array {
		$rows = [];
		foreach ($found as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end rowsOf()

	/**
	 * Fill one decision; 1 when it was written, 0 otherwise.
	 *
	 * @param array<string, mixed>       $decision The decision.
	 * @param array<string, string|null> $bodies   Meeting bodies already read, by meeting id.
	 *
	 * @return int
	 */
	private function fill(array $decision, array &$bodies): int {
		if ((new ObjectRef())->uuidOrNull(value: ($decision['decidingBody'] ?? null)) !== null) {
			return 0;
		}

		$meetingId = (new ObjectRef())->uuidOrNull(value: ($decision['meeting'] ?? null));
		$id        = (string)($decision['id'] ?? ($decision['@self']['id'] ?? ''));
		if ($meetingId === null || $id === '') {
			return 0;
		}

		$body = $this->cachedBodyOf(meetingId: $meetingId, bodies: $bodies);
		if ($body === null) {
			return 0;
		}

		return $this->save(decision: $decision, id: $id, body: $body);
	}//end fill()

	/**
	 * The governance body of a meeting, read once per meeting.
	 *
	 * @param string                     $meetingId The meeting.
	 * @param array<string, string|null> $bodies    Meeting bodies already read, by meeting id.
	 *
	 * @return string|null
	 */
	private function cachedBodyOf(string $meetingId, array &$bodies): ?string {
		if (array_key_exists($meetingId, $bodies) === false) {
			$bodies[$meetingId] = $this->bodyOf(meetingId: $meetingId);
		}

		return $bodies[$meetingId];
	}//end cachedBodyOf()

	/**
	 * Write the deciding body onto a decision; 1 when it was written, 0 otherwise.
	 *
	 * @param array<string, mixed> $decision The decision.
	 * @param string               $id       Its id.
	 * @param string               $body     The deciding body.
	 *
	 * @return int
	 */
	private function save(array $decision, string $id, string $body): int {
		unset($decision['@self']);
		$decision['decidingBody'] = $body;
		try {
			$this->objectService->saveObject(
				object: $decision,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: self::REGISTER, schema: DecisionDecidingBodyListener::SCHEMA),
					uuid: $id
				)
			);
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: a decision could not get its deciding body', ['decision' => $id, 'error' => $e->getMessage()]);
			return 0;
		}

		return 1;
	}//end save()

	/**
	 * The governance body of a meeting, null when there is none or it cannot be read.
	 *
	 * @param string $meetingId The meeting.
	 *
	 * @return string|null
	 */
	private function bodyOf(string $meetingId): ?string {
		try {
			$meeting = $this->objectService->find(id: $meetingId, options: new ObjectFindOptions(register: self::REGISTER, schema: 'meeting'), _rbac: false);
		} catch (Throwable) {
			return null;
		}

		if ($meeting === null) {
			return null;
		}

		return (new ObjectRef())->uuidOrNull(value: (($meeting->getObject())['governanceBody'] ?? null));
	}//end bodyOf()
}//end class
