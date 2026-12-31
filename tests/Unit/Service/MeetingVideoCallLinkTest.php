<?php

/**
 * Unit tests for MeetingVideoCallLink and the invitation line it feeds.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\AgendaInvitation;
use OCA\Decidiq\Service\MeetingVideoCallLink;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The invitation of a digital or hybrid meeting carries its Talk room (p4-integration REQ-TALK-003).
 *
 *
 * @spec openspec/specs/p4-integration/spec.md#requirement-req-talk-003
 */
#[CoversClass(\OCA\Decidiq\Service\MeetingVideoCallLink::class)]
#[CoversClass(\OCA\Decidiq\Service\AgendaInvitation::class)]
#[UsesClass(\OCA\Decidiq\Service\DateValueParser::class)]
class MeetingVideoCallLinkTest extends TestCase {

	/**
	 * The link over a Talk link service double.
	 *
	 * @param bool                            $available Whether Talk is there
	 * @param array<int, array<string,mixed>> $rooms     The linked rooms
	 * @param bool                            $throws    Whether OpenRegister is missing
	 *
	 * @return MeetingVideoCallLink
	 */
	private function link(bool $available, array $rooms, bool $throws=false): MeetingVideoCallLink {
		$service = new class($available, $rooms) {
			/**
			 * @param bool  $available Talk there
			 * @param array $rooms     Linked rooms
			 */
			public function __construct(private bool $available, private array $rooms) {
			}

			/** @return bool */
			public function isTalkAvailable(): bool {
				return $this->available;
			}

			/**
			 * @param string $uuid The object
			 *
			 * @return array
			 */
			public function getLinkedRooms(string $uuid): array {
				return ($uuid === 'meeting-1' ? $this->rooms : []);
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		if ($throws === true) {
			$container->method('get')->willThrowException(new RuntimeException('not registered'));
		} else {
			$container->method('get')->with(MeetingVideoCallLink::TALK_LINKS)->willReturn($service);
		}

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(
			static fn (string $route, array $params): string => ($route === 'spreed.Page.showCall' ? 'https://raad.example.nl/call/'.$params['token'] : 'wrong-route')
		);

		return new MeetingVideoCallLink(container: $container, urlGenerator: $urls, logger: new NullLogger());
	}//end link()

	/**
	 * A digital meeting with a linked room gets the room's absolute address.
	 *
	 * @return void
	 */
	public function testADigitalMeetingWithARoomHasItsAddress(): void {
		$link = $this->link(available: true, rooms: [['roomToken' => ''], ['roomToken' => 'abc123']]);
		self::assertSame('https://raad.example.nl/call/abc123', $link->url(meetingId: 'meeting-1', meeting: ['meetingMode' => 'digital']));
		self::assertSame('https://raad.example.nl/call/abc123', $link->url(meetingId: 'meeting-1', meeting: ['meetingMode' => 'hybrid']));
	}//end testADigitalMeetingWithARoomHasItsAddress()

	/**
	 * In person, no Talk, no room or no OpenRegister: no address.
	 *
	 * @return void
	 */
	public function testNoAddressWithoutAVideoCall(): void {
		self::assertSame('', $this->link(available: true, rooms: [['roomToken' => 'abc123']])->url(meetingId: 'meeting-1', meeting: ['meetingMode' => 'in-person']));
		self::assertSame('', $this->link(available: false, rooms: [['roomToken' => 'abc123']])->url(meetingId: 'meeting-1', meeting: ['meetingMode' => 'digital']));
		self::assertSame('', $this->link(available: true, rooms: [])->url(meetingId: 'meeting-1', meeting: ['meetingMode' => 'digital']));
		self::assertSame('', $this->link(available: true, rooms: [], throws: true)->url(meetingId: 'meeting-1', meeting: ['meetingMode' => 'digital']));
	}//end testNoAddressWithoutAVideoCall()

	/**
	 * The invitation text names the video call after the place, and only when there is one.
	 *
	 * @return void
	 */
	public function testTheInvitationNamesTheVideoCall(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array|string $params = []): string => vsprintf($text, (array)$params)
		);
		$meeting = ['scheduledDate' => '2027-01-28T19:30:00+01:00', 'location' => 'Online'];

		$with = (new AgendaInvitation())->message(l10n: $l10n, meeting: $meeting, itemTitles: ['Opening'], videoCallUrl: 'https://raad.example.nl/call/abc123');
		self::assertStringContainsString("Where: Online\nVideo call: https://raad.example.nl/call/abc123\n", $with);

		$without = (new AgendaInvitation())->message(l10n: $l10n, meeting: $meeting, itemTitles: ['Opening']);
		self::assertStringNotContainsString('Video call', $without);
	}//end testTheInvitationNamesTheVideoCall()
}//end class
