<?php

/**
 * Decidiq meeting video call link
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/p4-integration/spec.md#requirement-req-talk-003
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCP\IURLGenerator;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The address of a digital or hybrid meeting's Talk room, for the
 * invitation: the first room linked to the meeting through OpenRegister's
 * Talk integration (the same link the meeting's video call widget uses).
 *
 * @spec openspec/specs/p4-integration/spec.md#requirement-req-talk-003
 */
final class MeetingVideoCallLink {

	/**
	 * OpenRegister's Talk link service, resolved at call time (OpenRegister
	 * may be absent).
	 */
	public const TALK_LINKS = 'OCA\\OpenRegister\\Service\\TalkLinkServiceInterface';

	/**
	 * Meeting modes that have a video call.
	 */
	private const VIDEO_MODES = ['digital', 'hybrid'];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container    Resolves OpenRegister's Talk link service
	 * @param IURLGenerator      $urlGenerator Builds the absolute Talk address
	 * @param LoggerInterface    $logger       Logs a failed lookup
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IURLGenerator $urlGenerator,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The absolute Talk address of the meeting's linked room, or '' when the
	 * meeting is in person, Talk is not there, or no room is linked.
	 *
	 * @param string               $meetingId The meeting uuid
	 * @param array<string, mixed> $meeting   The meeting
	 *
	 * @return string
	 *
	 * @spec openspec/specs/p4-integration/spec.md#requirement-req-talk-003
	 */
	public function url(string $meetingId, array $meeting): string {
		if ($meetingId === '' || in_array(($meeting['meetingMode'] ?? null), self::VIDEO_MODES, true) === false) {
			return '';
		}

		try {
			return $this->roomUrl(meetingId: $meetingId);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Decidiq: the meeting video call link could not be read',
				['meetingId' => $meetingId, 'exception' => $e->getMessage()]
			);
		}

		return '';
	}//end url()

	/**
	 * The call URL of the first room linked to the meeting, or '' when Talk or the room is missing.
	 *
	 * @param string $meetingId The meeting uuid
	 *
	 * @return string
	 */
	private function roomUrl(string $meetingId): string {
		$links = $this->container->get(self::TALK_LINKS);
		if ($links->isTalkAvailable() === false) {
			return '';
		}

		$token = self::firstRoomToken(rows: $links->getLinkedRooms($meetingId));
		if ($token === '') {
			return '';
		}

		return $this->urlGenerator->linkToRouteAbsolute('spreed.Page.showCall', ['token' => $token]);
	}//end roomUrl()

	/**
	 * The first non-empty room token of the linked rooms, or ''.
	 *
	 * @param iterable<mixed> $rows The linked room rows.
	 *
	 * @return string
	 */
	private static function firstRoomToken(iterable $rows): string {
		foreach ($rows as $row) {
			$token = (string)($row['roomToken'] ?? '');
			if ($token !== '') {
				return $token;
			}
		}

		return '';
	}//end firstRoomToken()
}//end class
