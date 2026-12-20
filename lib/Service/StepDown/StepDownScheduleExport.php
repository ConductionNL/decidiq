<?php

/**
 * Decidiq StepDownScheduleExport
 *
 * @category Service
 * @package  OCA\Decidiq\Service\StepDown
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Service\StepDown;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Decidiq\Exception\ExportBundleException;
use OCA\Decidiq\Support\FilinqPdf;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use Throwable;

/**
 * A body's step-down schedule as a dated PDF (rooster van aftreden).
 *
 * Every object is read as the caller with OpenRegister's RBAC, so a caller
 * who cannot read the body gets a 404 and never a document. The publication
 * and depublication dates are printed in the header and stored nowhere:
 * the export writes no object (REQ-TOS-002, REQ-TOS-006).
 *
 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
 *
 * @psalm-api Reached from StepDownScheduleController, a routes.php entry point psalm cannot see.
 */
class StepDownScheduleExport {
	/**
	 * The most memberships or holds one schedule reads, as the widget does.
	 */
	private const LIMIT = 500;

	/**
	 * Computes the lines.
	 *
	 * @var StepDownSchedule
	 */
	private readonly StepDownSchedule $schedule;

	/**
	 * Renders the HTML.
	 *
	 * @var StepDownScheduleDocument
	 */
	private readonly StepDownScheduleDocument $document;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService OpenRegister objects, read as the caller.
	 * @param FilinqPdf              $pdf           Renders the HTML through filinq.
	 * @param ITimeFactory           $time          Today.
	 * @param IL10N                  $l10n          The reader's language.
	 *
	 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly FilinqPdf $pdf,
		private readonly ITimeFactory $time,
		private readonly IL10N $l10n,
	) {
		$this->schedule = new StepDownSchedule();
		$this->document = new StepDownScheduleDocument();
	}//end __construct()

	/**
	 * Export the schedule of one body for one window.
	 *
	 * @param string      $bodyId            The governance body id.
	 * @param string      $window            One of StepDownSchedule::WINDOWS.
	 * @param string      $publicationDate   ISO date the schedule is published.
	 * @param string|null $depublicationDate ISO date it is withdrawn, or null.
	 *
	 * @spec openspec/specs/governance-bodies/spec.md#requirement-req-tos-006-the-step-down-schedule-exports-as-a-dated-document
	 *
	 * @throws ExportBundleException 400 on bad dates, 404 on an unreadable body, 503 without a PDF renderer.
	 *
	 * @return array{name:string,pdf:string}
	 */
	public function export(string $bodyId, string $window, string $publicationDate, ?string $depublicationDate): array {
		[$published, $depublished] = $this->publicationDates(publicationDate: $publicationDate, depublicationDate: $depublicationDate);

		if (in_array($window, StepDownSchedule::WINDOWS, true) === false) {
			$window = StepDownSchedule::WINDOWS[0];
		}

		$body     = $this->body(bodyId: $bodyId);
		$bodyName = (string) ($body['name'] ?? $body['title'] ?? $bodyId);
		$html     = $this->document->html(
			l10n: $this->l10n,
			bodyName: $bodyName,
			window: $window,
			published: $published,
			depublished: $depublished,
			lines: $this->lines(bodyId: $bodyId, scope: ['body' => $body, 'window' => $window]),
		);

		$pdf = $this->pdf->fromHtml(html: $html, title: $this->l10n->t('Step-down schedule') . ' ' . $bodyName, context: 'step-down schedule');
		if ($pdf === null) {
			throw new ExportBundleException(
				message: $this->l10n->t('Exporting a PDF needs the filinq app, which is not available here.'),
				status: Http::STATUS_SERVICE_UNAVAILABLE
			);
		}

		return ['name' => self::fileName(bodyName: $bodyName, published: $published), 'pdf' => $pdf];
	}//end export()

	/**
	 * Read the publication date and the optional depublication date, refusing
	 * a depublication before the publication.
	 *
	 * @param string      $publicationDate   ISO date the schedule is published.
	 * @param string|null $depublicationDate ISO date it is withdrawn, or null.
	 *
	 * @throws ExportBundleException 400 on bad dates or a reversed pair.
	 *
	 * @return array{0:DateTimeImmutable,1:DateTimeImmutable|null}
	 */
	private function publicationDates(string $publicationDate, ?string $depublicationDate): array {
		$published = $this->date(value: $publicationDate, refusal: $this->l10n->t('Give the dates as YYYY-MM-DD.'));
		if ($depublicationDate === null || trim($depublicationDate) === '') {
			return [$published, null];
		}

		$depublished = $this->date(value: $depublicationDate, refusal: $this->l10n->t('Give the dates as YYYY-MM-DD.'));
		$this->assertInOrder(published: $published, depublished: $depublished);

		return [$published, $depublished];
	}//end publicationDates()

	/**
	 * Refuse a depublication date before the publication date.
	 *
	 * @param DateTimeImmutable $published   The publication date.
	 * @param DateTimeImmutable $depublished The depublication date.
	 *
	 * @throws ExportBundleException 400 on a reversed pair.
	 *
	 * @return void
	 */
	private function assertInOrder(DateTimeImmutable $published, DateTimeImmutable $depublished): void {
		if ($depublished < $published) {
			throw new ExportBundleException(
				message: $this->l10n->t(
					'The depublication date %1$s lies before the publication date %2$s.',
					[$depublished->format('Y-m-d'), $published->format('Y-m-d')]
				),
				status: Http::STATUS_BAD_REQUEST
			);
		}
	}//end assertInOrder()

	/**
	 * The schedule lines of one body within one window, as of now.
	 *
	 * @param string                                            $bodyId The governance body id.
	 * @param array{body: array<string, mixed>, window: string} $scope  The body record and one of StepDownSchedule::WINDOWS.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function lines(string $bodyId, array $scope): array {
		$now         = new DateTimeImmutable('@' . $this->time->getDateTime()->getTimestamp());
		$memberships = $this->rows(schema: 'membership', bodyId: $bodyId);

		return $this->schedule->lines(
			memberships: $memberships,
			holds: $this->rows(schema: 'position-hold', bodyId: $bodyId),
			personsById: $this->people(memberships: $memberships),
			positionTypesById: $this->byId(rows: $this->rows(schema: 'position-type', bodyId: $bodyId)),
			until: $this->schedule->windowUntil(window: $scope['window'], body: $scope['body'], now: $now),
			now: $now,
		);
	}//end lines()

	/**
	 * The download name: the body's name as a slug and the publication date.
	 *
	 * @param string            $bodyName  The body's display name.
	 * @param DateTimeImmutable $published The publication date.
	 *
	 * @return string
	 */
	private static function fileName(string $bodyName, DateTimeImmutable $published): string {
		$slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($bodyName)), '-');
		if ($slug === '') {
			$slug = 'body';
		}

		return 'step-down-schedule-' . $slug . '-' . $published->format('Y-m-d') . '.pdf';
	}//end fileName()

	/**
	 * Read an ISO date, refusing an empty or unreadable one.
	 *
	 * @param string $value   The value.
	 * @param string $refusal The message when it is not a date.
	 *
	 * @throws ExportBundleException 400.
	 *
	 * @return DateTimeImmutable
	 */
	private function date(string $value, string $refusal): DateTimeImmutable {
		$value = trim($value);
		$date  = null;
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
			$date = new DateTimeImmutable($value . 'T00:00:00', new DateTimeZone('UTC'));
		}

		if ($date === null || $date->format('Y-m-d') !== $value) {
			throw new ExportBundleException(
				message: $refusal,
				status: Http::STATUS_BAD_REQUEST
			);
		}

		return $date;
	}//end date()

	/**
	 * The body as the caller may read it.
	 *
	 * @param string $bodyId The id.
	 *
	 * @throws ExportBundleException 404 when absent or not readable.
	 *
	 * @return array<string, mixed>
	 */
	private function body(string $bodyId): array {
		try {
			$body = $this->objectService->find(id: $bodyId, options: new ObjectFindOptions(register: 'decidiq', schema: 'governance-body'));
		} catch (Throwable) {
			$body = null;
		}

		if ($body === null) {
			throw new ExportBundleException(message: $this->l10n->t('Governance body not found.'), status: Http::STATUS_NOT_FOUND);
		}

		return self::toArray(row: $body);
	}//end body()

	/**
	 * The body's objects of one schema, read as the caller.
	 *
	 * @param string $schema The schema slug.
	 * @param string $bodyId The body id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(string $schema, string $bodyId): array {
		$rows = $this->objectService->findAll(
			[
				'filters' => ['register' => 'decidiq', 'schema' => $schema, 'governanceBody' => $bodyId],
				'limit'   => self::LIMIT,
			]
		);

		return array_values(array_map(static fn (mixed $row): array => self::toArray(row: $row), $rows));
	}//end rows()

	/**
	 * The people of the memberships, by id; an unreadable one is left out.
	 *
	 * @param array<int, array<string, mixed>> $memberships The memberships.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function people(array $memberships): array {
		$people = [];
		foreach ($memberships as $membership) {
			$id = (string) ($membership['person'] ?? '');
			if ($id === '' || isset($people[$id]) === true) {
				continue;
			}

			$person = $this->person(id: $id);
			if ($person !== null) {
				$people[$id] = self::toArray(row: $person);
			}
		}

		return $people;
	}//end people()

	/**
	 * One person by id, or null when it cannot be read.
	 *
	 * @param string $id The person id.
	 *
	 * @return mixed The object, or null.
	 */
	private function person(string $id): mixed {
		try {
			return $this->objectService->find(id: $id, options: new ObjectFindOptions(register: 'decidiq', schema: 'person'));
		} catch (Throwable) {
			return null;
		}
	}//end person()

	/**
	 * Rows keyed by their id.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function byId(array $rows): array {
		$byId = [];
		foreach ($rows as $row) {
			$byId[(string) ($row['id'] ?? '')] = $row;
		}

		return $byId;
	}//end byId()

	/**
	 * An object as a plain array with its id at `id` and relations as ids.
	 *
	 * @param mixed $row ObjectEntity or array.
	 *
	 * @return array<string, mixed>
	 */
	private static function toArray(mixed $row): array {
		$data = self::rowData(row: $row);

		$data['id'] = (string) ($data['id'] ?? $data['@self']['id'] ?? $data['uuid'] ?? '');
		foreach (['person', 'membership', 'position'] as $relation) {
			if (is_array($data[$relation] ?? null) === true) {
				$data[$relation] = (string) ($data[$relation]['id'] ?? $data[$relation]['@self']['id'] ?? '');
			}
		}

		return $data;
	}//end toArray()

	/**
	 * The array form of an object or array row.
	 *
	 * @param mixed $row ObjectEntity or array.
	 *
	 * @return array<string, mixed>
	 */
	private static function rowData(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return (array) $row->jsonSerialize();
		}

		if (is_array($row) === true) {
			return $row;
		}

		return [];
	}//end rowData()
}//end class
