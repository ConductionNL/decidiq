<?php

/**
 * Queues the PDF conversion of an Office paper added to a meeting or an
 * agenda item.
 *
 * @category Listener
 * @package  OCA\Decidiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/agenda-management/spec.md#requirement-req-opdf-001-an-office-paper-added-to-a-meeting-or-agenda-item-is-converted-to-pdf
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use OCA\Decidiq\BackgroundJob\ConvertPaperToPdfJob;
use OCA\Decidiq\Kernel\AppIdentity;
use OCA\Decidiq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Decidiq\Kernel\Contracts\PublicationEventRecorderInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Files\Events\Node\NodeCreatedEvent;
use OCP\Files\Events\Node\NodeWrittenEvent;
use OCP\Files\File;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;

/**
 * An Office file created or rewritten in the folder of a decidiq meeting or
 * agenda item queues one ConvertPaperToPdfJob. The listener converts nothing
 * itself: a Files event runs inside the upload request.
 *
 * OpenRegister names an object's folder after its uuid, so the parent folder's
 * name is the object id; the object is looked up before anything is queued,
 * so a user's own folder that happens to carry a uuid name is left alone.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/agenda-management/spec.md#requirement-req-opdf-001-an-office-paper-added-to-a-meeting-or-agenda-item-is-converted-to-pdf
 *
 * @psalm-api Reached through IEventListener, so psalm sees no caller of its public methods.
 */
class OfficePaperAddedListener implements IEventListener {

	/**
	 * The app config key that switches automatic conversion on and off.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'convert_office_papers';

	/**
	 * The Office extensions that are converted.
	 *
	 * @var array<int, string>
	 */
	public const EXTENSIONS = ['doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf'];

	/**
	 * Finds the meeting or agenda item that owns a paper's folder.
	 *
	 * @var PaperFolderOwner
	 */
	private readonly PaperFolderOwner $owners;

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 * @param IJobList               $jobList       The background job list.
	 * @param IAppConfig             $appConfig     The app config.
	 * @param ListenerSchemaResolverInterface $schemaResolver Reads an object's schema slug.
	 * @param LoggerInterface        $logger        The logger.
	 * @param PublicationEventRecorderInterface $eventRecorder Reports a new paper to subscribers.
	 *
	 * @spec openspec/specs/agenda-management/spec.md#requirement-req-opdf-001-an-office-paper-added-to-a-meeting-or-agenda-item-is-converted-to-pdf
	 */
	public function __construct(
		ObjectServiceInterface $objectService,
		private readonly IJobList $jobList,
		private readonly IAppConfig $appConfig,
		ListenerSchemaResolverInterface $schemaResolver,
		LoggerInterface $logger,
		private readonly PublicationEventRecorderInterface $eventRecorder,
	) {
		$this->owners = new PaperFolderOwner(objectService: $objectService, schemaResolver: $schemaResolver, logger: $logger);
	}//end __construct()

	/**
	 * Queue a conversion for an Office paper in a meeting or agenda item folder,
	 * and report a new paper there to publication subscribers.
	 *
	 * @param Event $event The event.
	 *
	 * @spec openspec/specs/agenda-management/spec.md#requirement-req-opdf-001-an-office-paper-added-to-a-meeting-or-agenda-item-is-converted-to-pdf
	 * @spec openspec/specs/public-publication/spec.md#requirement-req-psd-002-agendas-papers-decisions-and-minutes-are-recorded-as-events
	 *
	 * @return void
	 */
	#[Override]
	public function handle(Event $event): void {
		$node = self::writtenFile(event: $event);
		if ($node === null) {
			return;
		}

		$converts = $this->converts(node: $node);
		// A converted Office paper is reported once, through the PDF the conversion creates.
		$reportPaper = ($event instanceof NodeCreatedEvent && $converts === false);
		if ($converts === false && $reportPaper === false) {
			return;
		}

		$this->actOn(node: $node, reportPaper: $reportPaper);
	}//end handle()

	/**
	 * The file a node create or write event is about, or null.
	 *
	 * @param Event $event The event.
	 *
	 * @return File|null
	 */
	private static function writtenFile(Event $event): ?File {
		if ($event instanceof NodeCreatedEvent === false && $event instanceof NodeWrittenEvent === false) {
			return null;
		}

		$node = $event->getNode();
		if ($node instanceof File === false) {
			return null;
		}

		return $node;
	}//end writtenFile()

	/**
	 * Report the new paper, or queue its conversion, for the meeting or item that owns it.
	 *
	 * @param File $node        The paper.
	 * @param bool $reportPaper True to report it, false to convert it.
	 *
	 * @return void
	 */
	private function actOn(File $node, bool $reportPaper): void {
		$owner = $this->owners->paperOwner(node: $node);
		if ($owner === null) {
			return;
		}

		if ($reportPaper === true) {
			$this->eventRecorder->paperAdded(schema: $owner['schema'], objectId: $owner['objectId'], fileName: $node->getName());
			return;
		}

		$this->jobList->add(
			ConvertPaperToPdfJob::class,
			['fileId' => (int)$node->getId(), 'objectId' => $owner['objectId'], 'schema' => $owner['schema']]
		);
	}//end actOn()

	/**
	 * Whether a file is an Office paper that is converted, with conversion switched on.
	 *
	 * @param File $node The file
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/agenda-management/spec.md#requirement-req-opdf-004-an-administrator-can-switch-automatic-conversion-off
	 */
	private function converts(File $node): bool {
		if (self::isOfficeName(name: $node->getName()) === false) {
			return false;
		}

		return self::isSwitchedOn(value: $this->appConfig->getValueString(AppIdentity::APP_ID, self::CONFIG_KEY, 'true'));
	}//end converts()

	/**
	 * Whether the stored switch value means on. The admin page stores it as a
	 * string through SettingsService; anything but an explicit off is on.
	 *
	 * @param string $value The stored value.
	 *
	 * @spec openspec/specs/agenda-management/spec.md#requirement-req-opdf-004-an-administrator-can-switch-automatic-conversion-off
	 *
	 * @return bool
	 */
	public static function isSwitchedOn(string $value): bool {
		return in_array(strtolower(trim($value)), ['false', '0', 'no', 'off'], true) === false;
	}//end isSwitchedOn()

	/**
	 * Whether a file name carries an Office extension that is converted.
	 *
	 * @param string $name The file name.
	 *
	 * @spec openspec/specs/agenda-management/spec.md#requirement-req-opdf-001-an-office-paper-added-to-a-meeting-or-agenda-item-is-converted-to-pdf
	 *
	 * @return bool
	 */
	public static function isOfficeName(string $name): bool {
		$extension = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));

		return in_array($extension, self::EXTENSIONS, true);
	}//end isOfficeName()
}//end class
