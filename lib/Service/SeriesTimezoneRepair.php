<?php

/**
 * Series timezone repair.
 *
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/meeting-series/spec.md#scenario-existing-series-are-repaired-for-meetings-that-have-not-started
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Decidiq\Kernel\Contracts\SeriesTimezoneRepairInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use Override;
use Throwable;

/**
 * Gives a series made before the timezone fix its timezone and moves its meetings that have not started.
 *
 * The template's wall-clock time in the series timezone is the series' local start time. A draft or
 * scheduled meeting that lies ahead is moved to that wall-clock time on its own local date; opened,
 * closed and adjourned meetings are never touched. The timezone comes from the template, its
 * governance body, the template owner's Nextcloud timezone, the instance default, or else
 * Europe/Amsterdam. A series is its id together with its body (SeriesIdentity), so two bodies that
 * share an old series id are repaired apart. Idempotent: a repaired series has a timezone and is
 * skipped on the next run.
 *
 * @spec openspec/specs/meeting-series/spec.md#scenario-existing-series-are-repaired-for-meetings-that-have-not-started
 *
 * @psalm-api Reached through SeriesTimezoneRepairInterface, so psalm sees no caller of its public methods.
 */
class SeriesTimezoneRepair implements SeriesTimezoneRepairInterface {

	/**
	 * Lifecycle states of a meeting that has not started.
	 *
	 * @var array<int, string>
	 */
	private const NOT_STARTED = ['draft', 'scheduled'];

	/**
	 * Constructor.
	 *
	 * @param RegisterObjectStore    $store    Reads and patches the meetings and governance bodies.
	 * @param ITimeFactory           $time     The clock.
	 * @param IConfig|null           $config   Reads the owner's timezone and the instance default; null reads neither.
	 * @param SeriesTimezoneResolver $resolver Picks the usable timezone; a pure rule.
	 */
	public function __construct(
		private readonly RegisterObjectStore $store,
		private readonly ITimeFactory $time,
		private readonly ?IConfig $config = null,
		private readonly SeriesTimezoneResolver $resolver = new SeriesTimezoneResolver(),
	) {
	}//end __construct()

	/**
	 * Repair every series that has no stored timezone.
	 *
	 * @return integer How many meetings were moved.
	 *
	 * @spec openspec/specs/meeting-series/spec.md#scenario-existing-series-are-repaired-for-meetings-that-have-not-started
	 */
	#[Override]
	public function repair(): int {
		$moved = 0;
		foreach ((new SeriesIdentity())->group(meetings: $this->store->findAll(schema: 'meeting', filters: [])) as $series) {
			$moved += $this->repairSeries(meetings: $series['meetings']);
		}

		return $moved;
	}//end repair()

	/**
	 * Repair one series.
	 *
	 * @param array<int, array<string, mixed>> $meetings The meetings of the series.
	 *
	 * @return integer How many meetings were moved.
	 */
	private function repairSeries(array $meetings): int {
		$plan = $this->planFor(meetings: $meetings);
		if ($plan === null) {
			return 0;
		}

		$this->store->patch(schema: 'meeting', data: ['timezone' => $plan->timezone], uuid: $plan->templateId);

		return array_sum(array_map(fn (array $meeting): int => (int)$this->moveIfAhead(meeting: $meeting, plan: $plan), $meetings));
	}//end repairSeries()

	/**
	 * The repair a series needs, or null when it has a timezone already or none can be found.
	 *
	 * @param array<int, array<string, mixed>> $meetings The meetings of the series.
	 *
	 * @return SeriesRepairPlan|null The plan, or null.
	 */
	private function planFor(array $meetings): ?SeriesRepairPlan {
		$template = $this->templateOf(meetings: $meetings);
		if ($template === null || (string)($template['timezone'] ?? '') !== '') {
			return null;
		}

		$timezone = $this->timezoneFor(template: $template);
		$start    = $this->parse(date: (string)($template['scheduledDate'] ?? ''), timezone: $timezone);
		if ($start === null) {
			return null;
		}

		return new SeriesRepairPlan(templateId: (string)($template['id'] ?? ''), timezone: $timezone, start: $start);
	}//end planFor()

	/**
	 * Move one meeting to the series' local start time when it has not started.
	 *
	 * @param array<string, mixed> $meeting The meeting.
	 * @param SeriesRepairPlan     $plan    The series' repair plan.
	 *
	 * @return bool Whether the meeting was patched.
	 */
	private function moveIfAhead(array $meeting, SeriesRepairPlan $plan): bool {
		$current = $this->parse(date: (string)($meeting['scheduledDate'] ?? ''), timezone: $plan->timezone);
		$ahead   = $current !== null && $current->getTimestamp() > $this->time->getTime();
		$state   = in_array((string)($meeting['lifecycle'] ?? ''), self::NOT_STARTED, true);
		if (($meeting['id'] ?? null) === $plan->templateId || $ahead === false || $state === false) {
			return false;
		}

		$this->store->patch(
			schema: 'meeting',
			data: ['scheduledDate' => $this->utcAtPlanStart(day: $current, plan: $plan), 'timezone' => $plan->timezone],
			uuid: (string)($meeting['id'] ?? '')
		);

		return true;
	}//end moveIfAhead()

	/**
	 * A day at the plan's local start time, as a UTC timestamp.
	 *
	 * @param DateTimeImmutable $day  The day, in the series timezone.
	 * @param SeriesRepairPlan  $plan The series' repair plan.
	 *
	 * @return string The UTC timestamp.
	 */
	private function utcAtPlanStart(DateTimeImmutable $day, SeriesRepairPlan $plan): string {
		$start = $plan->start;
		$local = $day->setTime((int)$start->format('G'), (int)$start->format('i'), (int)$start->format('s'));

		return $local->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
	}//end utcAtPlanStart()

	/**
	 * The template meeting of a series: the one carrying its pattern.
	 *
	 * @param array<int, array<string, mixed>> $meetings The meetings of the series.
	 *
	 * @return array<string, mixed>|null The template, or null when the series has none.
	 */
	private function templateOf(array $meetings): ?array {
		foreach ($meetings as $meeting) {
			if (empty($meeting['seriesPattern']) === false) {
				return $meeting;
			}
		}

		return null;
	}//end templateOf()

	/**
	 * The timezone of a series from its template, its governance body, its owner or the instance.
	 *
	 * @param array<string, mixed> $template The template meeting.
	 *
	 * @return string The IANA name.
	 */
	private function timezoneFor(array $template): string {
		$body   = [];
		$bodyId = (string)($template['governanceBody'] ?? '');
		if ($bodyId !== '') {
			try {
				$body = ($this->store->find(schema: 'governance-body', uuid: $bodyId) ?? []);
			} catch (Throwable) {
				$body = [];
			}
		}

		$owner = (string)($template['@self']['owner'] ?? '');
		$ownerTimezone = '';
		if ($owner !== '') {
			$ownerTimezone = (string)$this->config?->getUserValue($owner, 'core', 'timezone', '');
		}

		return $this->resolver->resolve(
			template: $template,
			body: $body,
			userTimezone: $ownerTimezone,
			instanceTimezone: (string)$this->config?->getSystemValueString('default_timezone', '')
		);
	}//end timezoneFor()

	/**
	 * A stored date read in the series timezone, or null when it cannot be read.
	 *
	 * @param string $date     The stored date.
	 * @param string           $timezone The series timezone, or '' to keep the date's own offset.
	 *
	 * @return DateTimeImmutable|null The date, or null.
	 */
	private function parse(string $date, string $timezone): ?DateTimeImmutable {
		try {
			$parsed = new DateTimeImmutable($date);
			if ($timezone === '') {
				return $parsed;
			}

			return $parsed->setTimezone(new DateTimeZone($timezone));
		} catch (Throwable) {
			return null;
		}
	}//end parse()
}//end class
