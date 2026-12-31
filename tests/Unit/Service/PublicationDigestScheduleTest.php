<?php

/**
 * Tests for PublicationDigestSchedule.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Decidiq\Service\PublicationDigestSchedule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * When a digest is due and which events it carries.
 */
#[CoversClass(\OCA\Decidiq\Service\PublicationDigestSchedule::class)]
class PublicationDigestScheduleTest extends TestCase {

	/**
	 * An immediate subscription is due now; daily and weekly fall back to the last 07:00.
	 *
	 * @return void
	 */
	public function testLastDueMoment(): void {
		$schedule = new PublicationDigestSchedule();
		$now      = new DateTimeImmutable('2026-12-02T06:30:00+00:00');

		$this->assertSame($now, $schedule->lastDueMoment(frequency: 'immediate', now: $now));
		$this->assertSame('2026-12-01T07:00:00+00:00', $schedule->lastDueMoment(frequency: 'daily', now: $now)->format(DATE_ATOM));
		$this->assertSame('2026-11-30T07:00:00+00:00', $schedule->lastDueMoment(frequency: 'weekly', now: $now)->format(DATE_ATOM));
		$this->assertSame('2026-11-23T07:00:00+00:00', $schedule->lastDueMoment(frequency: 'weekly', now: new DateTimeImmutable('2026-11-30T06:00:00+00:00'))->format(DATE_ATOM));
	}//end testLastDueMoment()

	/**
	 * Only events of the chosen kinds and bodies, inside the window, are matched, oldest first.
	 *
	 * @return void
	 */
	public function testMatchingFiltersKindsBodiesAndWindow(): void {
		$events = [
			['kind' => 'decision', 'governanceBody' => 'raad', 'occurredAt' => '2026-12-01T10:00:00Z'],
			['kind' => 'meeting', 'governanceBody' => 'raad', 'occurredAt' => '2026-12-01T09:00:00Z'],
			['kind' => 'minutes', 'governanceBody' => 'raad', 'occurredAt' => '2026-12-01T09:30:00Z'],
			['kind' => 'decision', 'governanceBody' => 'staten', 'occurredAt' => '2026-12-01T09:45:00Z'],
			['kind' => 'decision', 'governanceBody' => 'raad', 'occurredAt' => 'not a date'],
			['kind' => 'decision', 'governanceBody' => 'raad', 'occurredAt' => '2026-11-30T10:00:00Z'],
		];
		$subscription = ['kinds' => ['decision', 'meeting'], 'governanceBodies' => ['raad'], 'lastSentAt' => '2026-12-01T00:00:00Z'];

		$matched = (new PublicationDigestSchedule())->matching(subscription: $subscription, events: $events, until: (int)strtotime('2026-12-02T00:00:00Z'));

		$this->assertSame(['2026-12-01T09:00:00Z', '2026-12-01T10:00:00Z'], array_column($matched, 'occurredAt'));
	}//end testMatchingFiltersKindsBodiesAndWindow()

	/**
	 * Without bodies every body matches.
	 *
	 * @return void
	 */
	public function testNoBodiesMatchesEveryBody(): void {
		$matched = (new PublicationDigestSchedule())->matching(
			subscription: ['kinds' => ['decision']],
			events: [['kind' => 'decision', 'governanceBody' => 'staten', 'occurredAt' => '2026-12-01T09:45:00Z']],
			until: (int)strtotime('2026-12-02T00:00:00Z')
		);

		$this->assertCount(1, $matched);
	}//end testNoBodiesMatchesEveryBody()

	/**
	 * Non-strings, empty and unparsable values are no time.
	 *
	 * @return void
	 */
	public function testTime(): void {
		$schedule = new PublicationDigestSchedule();

		$this->assertNull($schedule->time(value: null));
		$this->assertNull($schedule->time(value: ''));
		$this->assertNull($schedule->time(value: 'not a date'));
		$this->assertSame(0, $schedule->time(value: '1970-01-01T00:00:00Z'));
	}//end testTime()

	/**
	 * An already-sent digest is not due again; an unsent one covers until the due moment.
	 *
	 * @return void
	 */
	public function testCoversUntil(): void {
		$schedule = new PublicationDigestSchedule();
		$now      = new DateTimeImmutable('2026-12-02T08:00:00+00:00');
		$due      = (int)strtotime('2026-12-02T07:00:00+00:00');

		$this->assertSame($due, $schedule->coversUntil(subscription: ['frequency' => 'daily', 'lastSentAt' => '2026-12-01T07:00:00Z'], now: $now));
		$this->assertNull($schedule->coversUntil(subscription: ['frequency' => 'daily', 'lastSentAt' => '2026-12-02T07:00:00Z'], now: $now));
		$this->assertSame($now->getTimestamp() - 900, $schedule->coversUntil(subscription: ['frequency' => 'immediate'], now: $now));
	}//end testCoversUntil()
}//end class
