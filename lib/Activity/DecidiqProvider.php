<?php

/**
 * Decidiq Activity Provider
 *
 * Renders Decidiq governance activity events (decision recorded/published,
 * meeting lifecycle transitions, vote initiation, resolution adoption) for
 * the Nextcloud Activity stream.
 *
 * @category Activity
 * @package  OCA\Decidiq\Activity
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Activity;

use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\DecidiqProviderInterface;
use OCP\Activity\Exceptions\UnknownActivityException;
use OCP\Activity\IEvent;
use OCP\Activity\IProvider;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use Override;

/**
 * Parses Decidiq governance events for the Activity stream.
 *
 * Registered via appinfo/info.xml <activity><providers>. Subject parameters
 * are produced by {@see \OCA\Decidiq\Service\ActivityPublisherService} and
 * carry the object title, status, OR uuid, and frontend route segment so the
 * provider can render without re-fetching OpenRegister objects.
 *
 * @spec openspec/specs/nextcloud-integration/spec.md
 *
 * @psalm-api Reached through IProvider, so psalm sees no caller of its public methods.
 */
class DecidiqProvider implements IProvider, DecidiqProviderInterface {

	/**
	 * Subject identifier: a decision was recorded in a live meeting.
	 *
	 * @var string
	 */
	public const SUBJECT_DECISION_RECORDED = 'decision_recorded';

	/**
	 * Subject identifier: a meeting lifecycle transition completed.
	 *
	 * @var string
	 */
	public const SUBJECT_MEETING_TRANSITION = 'meeting_transition';

	/**
	 * Subject identifier: a voting round or board resolution vote opened.
	 *
	 * @var string
	 */
	public const SUBJECT_VOTE_INITIATED = 'vote_initiated';

	/**
	 * Subject identifier: a participant cast a vote in a voting round.
	 *
	 * @var string
	 */
	public const SUBJECT_VOTE_CAST = 'vote_cast';

	/**
	 * Subject identifier: a resolution concluded as adopted.
	 *
	 * @var string
	 */
	public const SUBJECT_RESOLUTION_ADOPTED = 'resolution_adopted';

	/**
	 * Subject identifier: a motion was forwarded to another governance body.
	 *
	 * @var string
	 */
	public const SUBJECT_MOTION_FORWARDED = 'motion_forwarded';

	/**
	 * Subject identifier: a disputed voting round got its final result.
	 *
	 * @var string
	 */
	public const SUBJECT_RECOUNT_RESOLVED = 'recount_resolved';

	/**
	 * Constructor.
	 *
	 * @param IFactory $languageFactory L10N factory used to translate in the event's language
	 * @param IURLGenerator $urlGenerator URL generator for icons and deep links
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 */
	public function __construct(
		private readonly IFactory $languageFactory,
		private readonly IURLGenerator $urlGenerator,
	) {
	}//end __construct()

	/**
	 * Parse a Decidiq governance event into a rendered activity entry.
	 *
	 * @param string $language The language to translate into, e.g. "en"
	 * @param IEvent $event The event to parse
	 * @param IEvent|null $previousEvent A potential previous event (unused — no merging)
	 *
	 * @return IEvent
	 *
	 * @throws UnknownActivityException When the event does not belong to Decidiq
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $previousEvent required by the IProvider interface.
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 */
	#[Override]
	public function parse($language, IEvent $event, ?IEvent $previousEvent = null) {
		if ($event->getApp() !== AppIdentity::APP_ID
			|| $event->getType() !== GovernanceSetting::TYPE_GOVERNANCE
		) {
			throw new UnknownActivityException('Not a Decidiq governance event');
		}

		$l10n = $this->languageFactory->get(AppIdentity::APP_ID, $language);
		[$plain, $rich] = $this->subjectLines(l10n: $l10n, event: $event);

		$params = $event->getSubjectParameters();
		$link = $this->buildDeepLink(params: $params);

		$event->setParsedSubject($plain);
		$event->setRichSubject($rich, $this->richParameters(params: $params, link: $link) + self::actorParameter(event: $event));

		if ($link !== '') {
			$event->setLink($link);
		}

		$event->setIcon(
			$this->urlGenerator->getAbsoluteURL(
				$this->urlGenerator->imagePath(AppIdentity::APP_ID, 'app-dark.svg')
			)
		);

		return $event;
	}//end parse()

	/**
	 * The plain and the rich subject line of a governance event, translated.
	 *
	 * @param IL10N  $l10n  The translator for the reader's language
	 * @param IEvent $event The event
	 *
	 * @return array{0: string, 1: string} The plain and the rich line.
	 *
	 * @throws UnknownActivityException When the subject is not one of Decidiq's
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 */
	private function subjectLines(IL10N $l10n, IEvent $event): array {
		$title = (string)($event->getSubjectParameters()['title'] ?? '');
		$status = (string)($event->getSubjectParameters()['status'] ?? '');

		return match ($event->getSubject()) {
			self::SUBJECT_DECISION_RECORDED => [
				$l10n->t('Decision "%1$s" was recorded', [$title]),
				$l10n->t('Decision {object} was recorded'),
			],
			self::SUBJECT_DECISION_PUBLISHED => [
				$l10n->t('Decision "%1$s" was published', [$title]),
				$l10n->t('Decision {object} was published'),
			],
			self::SUBJECT_MEETING_TRANSITION => [
				$l10n->t('Meeting "%1$s" moved to "%2$s"', [$title, $status]),
				$l10n->t('Meeting {object} moved to "%1$s"', [$status]),
			],
			self::SUBJECT_VOTE_INITIATED => self::voteOpenedLines(l10n: $l10n, title: $title),
			self::SUBJECT_VOTE_CAST => self::voteCastLines(l10n: $l10n, event: $event),
			self::SUBJECT_RESOLUTION_ADOPTED => [
				$l10n->t('Resolution "%1$s" was adopted', [$title]),
				$l10n->t('Resolution {object} was adopted'),
			],
			self::SUBJECT_MOTION_FORWARDED, self::SUBJECT_RECOUNT_RESOLVED => self::parameterisedLines(l10n: $l10n, event: $event),
			default => throw new UnknownActivityException(
				'Unknown Decidiq activity subject: ' . $event->getSubject()
			),
		};// End match.
	}//end subjectLines()

	/**
	 * The plain and the rich line of a subject whose wording carries one more parameter.
	 *
	 * @param IL10N  $l10n  The translator for the reader's language
	 * @param IEvent $event The event; its status parameter carries the extra value
	 *
	 * @return array{0: string, 1: string} The plain and the rich line.
	 *
	 * @spec openspec/specs/vote-review-and-recount/spec.md#requirement-req-vrr-003-chair-or-secretary-can-resolve-a-disputed-result
	 */
	private static function parameterisedLines(IL10N $l10n, IEvent $event): array {
		if ($event->getSubject() === self::SUBJECT_MOTION_FORWARDED) {
			return self::forwardedLines(l10n: $l10n, event: $event);
		}

		$params = $event->getSubjectParameters();
		$result = (string)($params['status'] ?? '');

		return [
			$l10n->t('Voting round "%1$s" recount result was set to "%2$s"', [(string)($params['title'] ?? ''), $result]),
			$l10n->t('Voting round {object} recount result was set to "%1$s"', [$result]),
		];
	}//end parameterisedLines()

	/**
	 * The plain and the rich line of a cast vote: who voted on what, and the value when the round is open.
	 *
	 * @param IL10N  $l10n  The translator for the reader's language
	 * @param IEvent $event The event; its status parameter carries the vote value, empty for a secret round
	 *
	 * @return array{0: string, 1: string} The plain and the rich line.
	 *
	 * @spec openspec/specs/voting-result-publication/spec.md
	 */
	private static function voteCastLines(IL10N $l10n, IEvent $event): array {
		$params = $event->getSubjectParameters();
		$args = [$event->getAuthor(), (string)($params['title'] ?? ''), (string)($params['status'] ?? '')];
		if ($args[2] === '') {
			return [$l10n->t('%1$s cast a vote on "%2$s"', [$args[0], $args[1]]), $l10n->t('{user} cast a vote on {object}')];
		}

		return [$l10n->t('%1$s voted "%3$s" on "%2$s"', $args), $l10n->t('{user} voted "%1$s" on {object}', [$args[2]])];
	}//end voteCastLines()

	/**
	 * The plain and the rich line of an opened vote.
	 *
	 * @param IL10N  $l10n  The translator for the reader's language
	 * @param string $title The title of the voting round
	 *
	 * @return array{0: string, 1: string} The plain and the rich line.
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 */
	private static function voteOpenedLines(IL10N $l10n, string $title): array {
		return [$l10n->t('Voting opened on "%1$s"', [$title]), $l10n->t('Voting opened on {object}')];
	}//end voteOpenedLines()

	/**
	 * The plain and the rich line of a forwarded motion: "Motie ... doorgestuurd naar <body>".
	 *
	 * @param IL10N  $l10n  The translator for the reader's language
	 * @param IEvent $event The event; its status parameter carries the target body's name
	 *
	 * @return array{0: string, 1: string} The plain and the rich line.
	 *
	 * @spec openspec/specs/motion-forwarding-controls/spec.md#requirement-req-mfc-003-motionservice-forwardmotion-enforces-role-check-on-the-backend
	 */
	private static function forwardedLines(IL10N $l10n, IEvent $event): array {
		$params = $event->getSubjectParameters();
		$body = (string)($params['status'] ?? '');

		return [
			$l10n->t('Motion "%1$s" was forwarded to %2$s', [(string)($params['title'] ?? ''), $body]),
			$l10n->t('Motion {object} was forwarded to %1$s', [$body]),
		];
	}//end forwardedLines()

	/**
	 * The rich subject's `user` parameter for a cast vote: the acting user.
	 *
	 * @param IEvent $event The event
	 *
	 * @return array<string, array<string, string>> The parameter, or none for any other subject.
	 *
	 * @spec openspec/specs/voting-result-publication/spec.md
	 */
	private static function actorParameter(IEvent $event): array {
		if ($event->getSubject() !== self::SUBJECT_VOTE_CAST || $event->getAuthor() === '') {
			return [];
		}

		return ['user' => ['type' => 'user', 'id' => $event->getAuthor(), 'name' => $event->getAuthor()]];
	}//end actorParameter()

	/**
	 * The rich subject's `object` parameter: the highlighted record and its link.
	 *
	 * @param array<string,mixed> $params The event subject parameters
	 * @param string              $link   The deep link, or ''
	 *
	 * @return array<string, array<string, string>> The rich parameters.
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 */
	private function richParameters(array $params, string $link): array {
		return [
			'object' => [
				'type' => 'highlight',
				'id' => (string)($params['uuid'] ?? ''),
				'name' => (string)($params['title'] ?? ''),
				'link' => $link,
			],
		];
	}//end richParameters()

	/**
	 * Build the absolute deep link into the Decidiq SPA for an event.
	 *
	 * @param array<string,mixed> $params The event subject parameters (segment + uuid)
	 *
	 * @return string Absolute URL, or empty string when the event carries no target
	 *
	 * @spec openspec/specs/nextcloud-integration/spec.md
	 */
	private function buildDeepLink(array $params): string {
		$segment = (string)($params['segment'] ?? '');
		$uuid = (string)($params['uuid'] ?? '');
		if ($segment === '' || $uuid === '') {
			return '';
		}

		return $this->urlGenerator->getAbsoluteURL(
			'/apps/' . AppIdentity::APP_ID . '/#/' . $segment . '/' . $uuid
		);

	}//end buildDeepLink()
}//end class
