<?php

/**
 * Opens a voting round held in writing, without a meeting.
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
 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-001-the-chair-or-secretary-of-a-body-puts-a-decision-to-the-body-in-writing
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use InvalidArgumentException;
use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Support\TranslatesParameterisedText;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;

/**
 * A user in the body's signatory scope (chair, vice-chair, secretary) puts a
 * decision without a meeting to the body's entitled members. The request
 * names the body and a deadline in the future and no meeting; the round stores
 * the snapshot of the electorate. The quorum check of a meeting does not apply:
 * the electorate rule replaces it.
 *
 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-001-the-chair-or-secretary-of-a-body-puts-a-decision-to-the-body-in-writing
 *
 * @psalm-api Reached from WrittenRoundService, whose entry is a routes.php controller psalm cannot see.
 */
class WrittenRoundOpener {
	use TranslatesParameterisedText;


	/**
	 * The lifecycle states a decision can be put in writing from.
	 *
	 * @var list<string>
	 */
	public const OPEN_FROM = ['proposed', 'deliberating'];

	/**
	 * The lifecycle a decision's creator can put in writing from; it moves to proposed in the same action.
	 *
	 * @var string
	 */
	public const DRAFT = 'draft';

	/**
	 * The rules a written round accepts.
	 *
	 * @var list<string>
	 */
	public const RULES = ['unanimous', 'threshold'];

	/**
	 * Constructor.
	 *
	 * @param WrittenRoundStore         $store      Reads the decision and stage, saves the round.
	 * @param WrittenElectorateResolver $electorate Takes the electorate snapshot.
	 * @param WrittenRoundOpenerGuard   $guard      Who may open a round on the body: its presiding roles, or every member where the body allows it.
	 * @param ITimeFactory              $time       The clock.
	 * @param VotingOpenedNotifier      $notifier   Tells the electorate the round opened.
	 * @param IL10N|null $l10n Translates the refusals; null keeps the English source
	 * @param WrittenRoundAnswerLinks|null $answerLinks Stores each member's answer-link hash; null stores none
	 */
	public function __construct(
		private readonly WrittenRoundStore $store,
		private readonly WrittenElectorateResolver $electorate,
		private readonly WrittenRoundOpenerGuard $guard,
		private readonly ITimeFactory $time,
		private readonly VotingOpenedNotifier $notifier,
		private readonly ?IL10N $l10n=null,
		private readonly ?WrittenRoundAnswerLinks $answerLinks=null,
	) {
	}//end __construct()

	/**
	 * Open a written round.
	 *
	 * @param array<string, mixed> $params The request: decisionId, governanceBodyId, votingDeadline, writtenRule, voteThreshold.
	 * @param string               $userId The Nextcloud user opening it.
	 *
	 * @return array<string, mixed> The stored round.
	 *
	 * @throws AccessDeniedException When the user may not open a round on the body.
	 * @throws InvalidArgumentException When the request, the decision or the electorate does not allow the round.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-001-the-chair-or-secretary-of-a-body-puts-a-decision-to-the-body-in-writing
	 */
	public function open(array $params, string $userId): array {
		$now     = $this->now();
		$request = $this->request(params: $params, now: $now);

		$presides = $this->guard->presides(userId: $userId, bodyId: $request['body']);
		$decision = $this->decision(decisionId: $request['decision'], userId: $userId);
		$snapshot = $this->reachableElectorate(bodyId: $request['body'], day: $now);
		$this->guard->assertInElectorate(presides: $presides, inElectorate: in_array($userId, array_column($snapshot['electorate'], 'userId'), true));

		// The round first: a failed round save leaves the decision unmarked.
		$round   = [
			...self::roundFields(request: $request, snapshot: $snapshot),
			'decision' => (string)$decision['id'],
			'openedAt' => $now->format(DateTimeInterface::ATOM),
		];
		$opening = ['deadline' => $request['deadline'], 'creatorName' => self::nameOf(electorate: $snapshot['electorate'], userId: $userId)];
		$stored  = $this->store->save(schema: 'voting-round', object: $this->withStage(round: $round, decision: $decision));
		$this->store->save(schema: 'decision', object: self::marked(decision: $decision, opening: $opening));

		$saved = $this->withAnswerLinks(saved: $stored);
		$this->notifier->announceWritten(round: $saved, decisionId: (string)$decision['id'], decisionTitle: (string)($decision['title'] ?? ''));

		return $saved;
	}//end open()

	/**
	 * The fields of the voting round that come from the request and the electorate.
	 *
	 * @param array<string, mixed> $request  The validated request (see request()).
	 * @param array<string, mixed> $snapshot The electorate snapshot.
	 *
	 * @return array<string, mixed>
	 */
	private static function roundFields(array $request, array $snapshot): array {
		return [
			'procedure' => 'written',
			'governanceBody' => $request['body'],
			'votingMethod' => 'for-against-abstain',
			'isSecret' => false,
			'writtenRule' => $request['rule'],
			'voteThreshold' => $request['threshold'],
			'electorate' => array_map(static fn (array $member): array => array_diff_key($member, ['name' => true]), $snapshot['electorate']),
			'electorateUserIds' => array_values(array_unique(array_column($snapshot['electorate'], 'userId'))),
			'votingDeadline' => $request['deadline'],
			'closedAt' => null,
		];
	}//end roundFields()

	/**
	 * The round with the decision's active vote stage for its body, when the decision has one.
	 *
	 * @param array<string, mixed> $round    The round.
	 * @param array<string, mixed> $decision The decision.
	 *
	 * @return array<string, mixed>
	 */
	private function withStage(array $round, array $decision): array {
		$stageId = $this->activeVoteStage(decision: $decision, bodyId: (string)$round['governanceBody']);
		if ($stageId !== null) {
			$round['decisionStage'] = $stageId;
		}

		return $round;
	}//end withStage()

	/**
	 * The decision marked as being decided in writing; a draft becomes proposed and names its proposer.
	 *
	 * @param array<string, mixed>                       $decision The decision.
	 * @param array{deadline: string, creatorName: string} $opening  The round's deadline (ATOM) and the opener's member name,
	 *                                                              used when a draft names no proposer.
	 *
	 * @return array<string, mixed> The decision to save.
	 *
	 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#requirement-req-wrs-007-any-member-opens-a-written-round-where-the-body-allows-it-and-answers-like-everyone-else
	 */
	private static function marked(array $decision, array $opening): array {
		$marked = [...$decision, 'writtenRoundState' => 'open', 'writtenRoundDeadline' => $opening['deadline']];
		if ((string)($decision['lifecycle'] ?? '') === self::DRAFT) {
			$marked['lifecycle'] = 'proposed';
			$marked['proposer']  = self::proposerOf(decision: $decision, creatorName: $opening['creatorName']);
		}

		return $marked;
	}//end marked()

	/**
	 * Who submitted a draft the creator puts in writing: the proposer it names, else the creator's own member name,
	 * so the decision page can say who submitted it (REQ-WRS-007-S4).
	 *
	 * @param array<string, mixed> $decision    The draft decision.
	 * @param string               $creatorName The creator's member name, or ''.
	 *
	 * @return string The proposer's name, or '' when neither is known.
	 *
	 * @spec openspec/changes/members-open-written-rounds/specs/written-resolution/spec.md#requirement-req-wrs-007-any-member-opens-a-written-round-where-the-body-allows-it-and-answers-like-everyone-else
	 */
	private static function proposerOf(array $decision, string $creatorName): string {
		$named = trim((string)($decision['proposer'] ?? ''));
		if ($named !== '') {
			return $named;
		}

		return $creatorName;
	}//end proposerOf()

	/**
	 * The member name of a user in the electorate.
	 *
	 * @param array<int, array<string, mixed>> $electorate The round's electorate, with each member's name.
	 * @param string                           $userId     The user.
	 *
	 * @return string The trimmed name, or '' when the user is not in it.
	 */
	private static function nameOf(array $electorate, string $userId): string {
		foreach ($electorate as $member) {
			if ((string)($member['userId'] ?? '') === $userId) {
				return trim((string)($member['name'] ?? ''));
			}
		}

		return '';
	}//end nameOf()

	/**
	 * Stores the members' answer-link hashes on a just-saved round (REQ-WRS-008).
	 *
	 * The token is bound to the round id, so the hashes can only be made once the round has one.
	 *
	 * @param array<string, mixed> $saved The saved round.
	 *
	 * @return array<string, mixed> The round with its answerLinks, or as saved when it has no id.
	 */
	private function withAnswerLinks(array $saved): array {
		$roundId = $this->store->idOf(value: ($saved['id'] ?? null));
		if ($this->answerLinks === null || $roundId === null) {
			return $saved;
		}

		$saved['id']          = $roundId;
		$saved['answerLinks'] = $this->answerLinks->storedLinks(round: $saved);

		return $this->store->save(schema: 'voting-round', object: $saved);
	}//end withAnswerLinks()


	/**
	 * The body's electorate on a day, refusing one with unreachable members or none at all.
	 *
	 * @param string            $bodyId The governance body.
	 * @param DateTimeImmutable $day    The day the electorate is taken.
	 *
	 * @return array<string, mixed> The electorate snapshot.
	 *
	 * @throws InvalidArgumentException When a member cannot answer or nobody can.
	 */
	private function reachableElectorate(string $bodyId, DateTimeImmutable $day): array {
		$snapshot = $this->electorate->resolve(bodyId: $bodyId, day: $day);
		if ($snapshot['unreachable'] !== []) {
			throw new InvalidArgumentException(
				$this->translate(
					text: 'These members have no Nextcloud account and cannot answer: %s',
					parameters: [implode(', ', $snapshot['unreachable'])]
				)
			);
		}

		if ($snapshot['electorate'] === []) {
			throw new InvalidArgumentException($this->translate(text: 'The body has no active members who can answer in writing.'));
		}

		return $snapshot;
	}//end reachableElectorate()

	/**
	 * The validated request, or the 400 that says what is wrong with it.
	 *
	 * @param array<string, mixed> $params The request.
	 * @param DateTimeImmutable    $now    Now.
	 *
	 * @return array{decision: string, body: string, deadline: string, rule: string, threshold: string}
	 *
	 * @throws InvalidArgumentException When the request cannot open a written round.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-001-the-chair-or-secretary-of-a-body-puts-a-decision-to-the-body-in-writing
	 */
	public function request(array $params, DateTimeImmutable $now): array {
		$subject = $this->requestSubject(params: $params);
		$deadline = $this->requestDeadline(params: $params, now: $now);

		return $subject + ['deadline' => $deadline] + $this->requestRules(params: $params);
	}//end request()

	/**
	 * The decision and body a written round is requested for.
	 *
	 * @param array<string, mixed> $params The request.
	 *
	 * @return array{decision: string, body: string}
	 *
	 * @throws InvalidArgumentException When a meeting is given or the decision or body is missing.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-001-the-chair-or-secretary-of-a-body-puts-a-decision-to-the-body-in-writing
	 */
	private function requestSubject(array $params): array {
		if (trim((string)($params['meetingId'] ?? '')) !== '') {
			throw new InvalidArgumentException('A written round has no meeting: leave meetingId out.');
		}

		$decision = trim((string)($params['decisionId'] ?? ''));
		$body     = trim((string)($params['governanceBodyId'] ?? ($params['governanceBody'] ?? '')));
		if ($decision === '' || $body === '') {
			throw new InvalidArgumentException('decisionId and governanceBodyId are required for a written round.');
		}

		return ['decision' => $decision, 'body' => $body];
	}//end requestSubject()

	/**
	 * The requested deadline, which must lie in the future.
	 *
	 * @param array<string, mixed> $params The request.
	 * @param DateTimeImmutable    $now    Now.
	 *
	 * @return string The deadline (ATOM).
	 *
	 * @throws InvalidArgumentException When the deadline is missing, unreadable or not in the future.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-001-the-chair-or-secretary-of-a-body-puts-a-decision-to-the-body-in-writing
	 */
	private function requestDeadline(array $params, DateTimeImmutable $now): string {
		$deadline = self::dateTimeOf(value: ($params['votingDeadline'] ?? null));
		if ($deadline === null) {
			throw new InvalidArgumentException('votingDeadline is required for a written round.');
		}

		if ($deadline <= $now) {
			throw new InvalidArgumentException($this->translate(text: 'The deadline of a written round must be in the future.'));
		}

		return $deadline->format(DateTimeInterface::ATOM);
	}//end requestDeadline()

	/**
	 * The requested counting rule and threshold.
	 *
	 * @param array<string, mixed> $params The request.
	 *
	 * @return array{rule: string, threshold: string}
	 *
	 * @throws InvalidArgumentException When the rule or threshold is unknown.
	 *
	 * @spec openspec/changes/archive/2026-11-24-voting-written-resolution/specs/written-resolution/spec.md#requirement-req-wrs-001-the-chair-or-secretary-of-a-body-puts-a-decision-to-the-body-in-writing
	 */
	private function requestRules(array $params): array {
		$rule = (string)($params['writtenRule'] ?? 'unanimous');
		if (in_array($rule, self::RULES, true) === false) {
			throw new InvalidArgumentException('writtenRule must be one of: ' . implode(', ', self::RULES));
		}

		$threshold = (string)($params['voteThreshold'] ?? 'simple-majority');
		if (in_array($threshold, VotingService::VOTE_THRESHOLDS, true) === false) {
			throw new InvalidArgumentException('voteThreshold must be one of: ' . implode(', ', VotingService::VOTE_THRESHOLDS));
		}

		return ['rule' => $rule, 'threshold' => $threshold];
	}//end requestRules()

	/**
	 * The decision, when it can be put in writing.
	 *
	 * @param string $decisionId The decision.
	 * @param string $userId     The user opening the round; their own draft decision may be put in writing.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When it does not exist, has a meeting or is past deliberation.
	 */
	private function decision(string $decisionId, string $userId): array {
		$decision = $this->store->find(id: $decisionId, schema: 'decision');
		if ($decision === null) {
			throw new InvalidArgumentException($this->translate(text: 'The decision does not exist.'));
		}

		if ($this->store->idOf(value: ($decision['meeting'] ?? null)) !== null) {
			throw new InvalidArgumentException($this->translate(text: 'This decision belongs to a meeting; vote on it in the meeting.'));
		}

		if (self::canBePutInWriting(decision: $decision, userId: $userId) === false) {
			throw new InvalidArgumentException($this->translate(text: 'Only a proposed or deliberating decision can be put to the body in writing.'));
		}

		$decision['id'] = ($this->store->idOf(value: ($decision['id'] ?? null)) ?? $decisionId);

		return $decision;
	}//end decision()

	/**
	 * Whether a decision may be put in writing by the user: a proposed or deliberating one, or the user's own draft.
	 *
	 * @param array<string, mixed> $decision The decision.
	 * @param string               $userId   The user opening the round.
	 *
	 * @return bool
	 */
	private static function canBePutInWriting(array $decision, string $userId): bool {
		$lifecycle = (string)($decision['lifecycle'] ?? '');
		if (in_array($lifecycle, self::OPEN_FROM, true) === true) {
			return true;
		}

		return $lifecycle === self::DRAFT && $userId !== '' && (string)($decision['@self']['owner'] ?? $decision['owner'] ?? '') === $userId;
	}//end canBePutInWriting()

	/**
	 * The decision's active vote stage assigned to the body, if it has one.
	 *
	 * @param array<string, mixed> $decision The decision.
	 * @param string               $bodyId   The body.
	 *
	 * @return string|null
	 */
	private function activeVoteStage(array $decision, string $bodyId): ?string {
		foreach ($this->store->findAll(schema: 'decision-stage', filters: ['decision' => (string)$decision['id']]) as $stage) {
			if ($this->isActiveVoteStageOf(stage: $stage, bodyId: $bodyId) === true) {
				return $this->store->idOf(value: ($stage['id'] ?? null));
			}
		}

		return null;
	}//end activeVoteStage()

	/**
	 * Whether a stage is an active vote stage assigned to the body.
	 *
	 * @param array<string, mixed> $stage  The decision stage.
	 * @param string               $bodyId The body.
	 *
	 * @return bool
	 */
	private function isActiveVoteStageOf(array $stage, string $bodyId): bool {
		return (string)($stage['status'] ?? '') === 'active'
			&& (string)($stage['method'] ?? '') === 'vote'
			&& $this->store->idOf(value: ($stage['assignedBody'] ?? null)) === $bodyId;
	}//end isActiveVoteStageOf()

	/**
	 * Now, from the app clock.
	 *
	 * @return DateTimeImmutable
	 */
	private function now(): DateTimeImmutable {
		return (new DateTimeImmutable())->setTimestamp($this->time->getTime());
	}//end now()

	/**
	 * A stored date-time, or null when it holds none or cannot be read.
	 *
	 * @param mixed $value The value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function dateTimeOf(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Exception) {
			return null;
		}
	}//end dateTimeOf()
}//end class
