<?php

/**
 * Vote Cast Activity
 *
 * Publishes a cast vote to the Nextcloud activity feed.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/voting-result-publication/spec.md
 */

// SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Activity\DecidiqProvider;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Logs "vote cast" for a saved ballot. The entry names the acting user and the round and links
 * to the motion when the round has one. The vote value is left out of a secret round. A failure
 * to publish never undoes the vote.
 *
 * @spec openspec/specs/voting-result-publication/spec.md
 */
class VoteCastActivity {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the activity publisher.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Publish a cast vote.
	 *
	 * @param array<string, mixed> $round The open voting round the vote was cast in.
	 * @param array<string, mixed> $vote  The saved vote.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/voting-result-publication/spec.md
	 */
	public function publish(array $round, array $vote): void {
		try {
			$this->container->get(ActivityPublisherService::class)->publishGovernanceEvent(activity: self::entry(round: $round, vote: $vote));
		} catch (Throwable) {
			// The activity feed is a record of the vote, not part of it.
			return;
		}

	}//end publish()

	/**
	 * The activity entry of a cast vote.
	 *
	 * @param array<string, mixed> $round The voting round.
	 * @param array<string, mixed> $vote  The saved vote.
	 *
	 * @return array{subject: string, title: string, status: string, objectType: string, objectUuid: string, segment: string} The entry.
	 *
	 * @spec openspec/specs/voting-result-publication/spec.md
	 */
	public static function entry(array $round, array $vote): array {
		[$type, $uuid, $segment] = self::target(round: $round);

		return [
			'subject'    => DecidiqProvider::SUBJECT_VOTE_CAST,
			'title'      => (string)($round['title'] ?? ($round['votingMethod'] ?? 'voting round')),
			'status'     => self::valueOf(round: $round, vote: $vote),
			'objectType' => $type,
			'objectUuid' => $uuid,
			'segment'    => $segment,
		];
	}//end entry()

	/**
	 * The vote value the entry shows: none in a secret round.
	 *
	 * @param array<string, mixed> $round The voting round.
	 * @param array<string, mixed> $vote  The saved vote.
	 *
	 * @return string The value, or ''.
	 *
	 * @spec openspec/specs/voting-result-publication/spec.md
	 */
	private static function valueOf(array $round, array $vote): string {
		if ((bool)($round['isSecret'] ?? false) === true) {
			return '';
		}

		return (string)($vote['value'] ?? '');
	}//end valueOf()

	/**
	 * What the entry is about: the round's motion, or the round itself when it has none.
	 *
	 * @param array<string, mixed> $round The voting round.
	 *
	 * @return array{0: string, 1: string, 2: string} The activity object type, its id and the route segment.
	 *
	 * @spec openspec/specs/voting-result-publication/spec.md
	 */
	private static function target(array $round): array {
		$motionId = self::motionIn(round: $round);
		if ($motionId === '') {
			return ['voting-round', (string)($round['id'] ?? ($round['uuid'] ?? '')), 'voting-rounds'];
		}

		return ['motion', $motionId, 'motions'];
	}//end target()

	/**
	 * The motion the round votes on, from the round's relations; '' when it has none.
	 *
	 * @param array<string, mixed> $round The voting round.
	 *
	 * @return string The motion id.
	 *
	 * @spec openspec/specs/voting-result-publication/spec.md
	 */
	private static function motionIn(array $round): string {
		foreach ((array)($round['relations'] ?? []) as $relation) {
			if (($relation['schema'] ?? '') === 'motion') {
				return (string)($relation['id'] ?? '');
			}
		}

		return '';
	}//end motionIn()
}//end class
