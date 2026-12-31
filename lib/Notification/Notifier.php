<?php

/**
 * Decidiq Notifier
 *
 * Renders every notification decidiq sends, so it can be shown in the
 * Nextcloud notification bell.
 *
 * @category Notification
 * @package  OCA\Decidiq\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/decidesk-notifications/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Notification;

use OCA\Decidiq\Kernel\AppIdentity;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\Notification\UnknownNotificationException;
use Override;

/**
 * Prepares decidiq's notifications (REQ-ACN-001).
 *
 * Nextcloud's Manager::prepare() asks every registered notifier to render a
 * notification; without one for app `decidiq`, every notice decidiq created
 * (agenda, motion, proxy, email vote and the preference-aware generic one)
 * stayed unrenderable and never reached the bell (decidiq#1381). The notifier
 * declines other apps and unknown subjects with UnknownNotificationException,
 * as the interface requires, and throws nothing else.
 *
 * @spec openspec/specs/decidesk-notifications/spec.md#requirement-req-acn-001-every-notice-decidiq-sends-can-be-shown
 *
 * @psalm-api Reached through INotifier, so psalm sees no caller of its public methods.
 */
class Notifier implements INotifier {

	/**
	 * The export notices, rendered by prepareExportBundle(), subject key => method.
	 *
	 * @var array<string, string>
	 */
	private const OWN_SHAPE = [
		'export_bundle_ready'  => 'prepareExportBundle',
		'export_bundle_failed' => 'prepareExportBundle',
	];

	/**
	 * Subject key => [English sentence with %s for the named object, object page prefix].
	 *
	 * The sentences are the l10n source strings; `%s` is the meeting or motion
	 * title when the sender passed one.
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const SUBJECTS = [
		'agenda_published'          => ['The agenda of %s was published', 'meetings/'],
		'agenda_revised'            => ['A revised agenda of %s was published', 'meetings/'],
		'agenda_revision_started'   => ['The agenda of %s is being revised', 'meetings/'],
		'agenda_changed'            => ['The agenda of %s changed', 'meetings/'],
		'co_sign_request'           => ['You are asked to co-sign the motion %s', 'motions/'],
		'motion_forwarded_approval' => ['The motion %s was forwarded to you for approval', 'motions/'],
		'proxy_granted'             => ['You received a proxy to vote for another member', ''],
		'proxy_revoked'             => ['A proxy you held to vote for another member was revoked', ''],
		'email_vote_confirmed'      => ['Your vote by email was recorded', ''],
		'email_vote_abandoned'      => ['Your vote by email could not be read and was not counted', ''],
		'email_vote_reprompt'       => ['Your vote by email could not be read, please reply again', ''],
		'meeting_scheduled'         => ['The meeting %s was scheduled', 'meetings/'],
		'meeting_reminder'          => ['The meeting %s is coming up', 'meetings/'],
		'submission_deadline'       => ['The submission deadline of %s is coming up', 'meetings/'],
		'minutes_available'         => ['The minutes of %s are available', 'minutes/'],
		'full_export_ready'         => ['Your data export is ready to download', 'api/export/full/'],
		'full_export_failed'        => ['Your data export failed. Try again, or read the Nextcloud log for the cause.', ''],
		'sync_conflict_open'        => ['A sync conflict on %s has been open for more than seven days', 'sync-conflicts/'],
	];

	/**
	 * The second line of a meeting notice: the sentence and the parameter
	 * it names (meeting-reminders-before-deadlines).
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const DETAILS = [
		'meeting_scheduled'   => ['It starts on %s.', 'startsAt'],
		'meeting_reminder'    => ['It starts on %s.', 'startsAt'],
		'submission_deadline' => ['Motions and amendments can be submitted until %s.', 'deadline'],
	];

	/**
	 * Constructor.
	 *
	 * @param IFactory      $l10nFactory  Translations per recipient language
	 * @param IURLGenerator $urlGenerator Absolute links and the icon
	 */
	public function __construct(
		private readonly IFactory $l10nFactory,
		private readonly IURLGenerator $urlGenerator,
	) {
	}//end __construct()

	/**
	 * The notifier id.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/decidesk-notifications/spec.md#requirement-req-acn-001-every-notice-decidiq-sends-can-be-shown
	 */
	#[Override]
	public function getID(): string {
		return AppIdentity::APP_ID;
	}//end getID()

	/**
	 * The notifier name shown in Nextcloud's settings.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/decidesk-notifications/spec.md#requirement-req-acn-001-every-notice-decidiq-sends-can-be-shown
	 */
	#[Override]
	public function getName(): string {
		return $this->l10nFactory->get(AppIdentity::APP_ID)->t('Decidiq');
	}//end getName()

	/**
	 * Render one decidiq notification in the recipient's language.
	 *
	 * @param INotification $notification The notification to render
	 * @param string        $languageCode The recipient's language
	 *
	 * @return INotification The rendered notification
	 *
	 * @throws UnknownNotificationException For another app or an unknown subject
	 *
	 * @spec openspec/specs/decidesk-notifications/spec.md#requirement-req-acn-001-every-notice-decidiq-sends-can-be-shown
	 */
	#[Override]
	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== AppIdentity::APP_ID) {
			throw new UnknownNotificationException();
		}

		$l10n = $this->l10nFactory->get(AppIdentity::APP_ID, $languageCode);
		$subject = $notification->getSubject();
		$notification->setIcon($this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath(AppIdentity::APP_ID, 'app-dark.svg')));

		// Subjects with a shape of their own: a free message, and the export notices.
		if ($subject === 'decidiq_message') {
			return $this->prepareMessage(notification: $notification, l10n: $l10n, subject: $subject, params: $notification->getSubjectParameters());
		}

		if (isset(self::OWN_SHAPE[$subject]) === true) {
			return $this->prepareExportBundle(notification: $notification, l10n: $l10n, subject: $subject, params: $notification->getSubjectParameters());
		}

		return $this->prepareStandard(notification: $notification, l10n: $l10n);
	}//end prepare()

	/**
	 * A standard subject: its sentence naming the meeting or motion, its
	 * detail, and a link to the object's page.
	 *
	 * @param INotification $notification The notification
	 * @param IL10N         $l10n         Translations in the recipient's language
	 *
	 * @return INotification
	 *
	 * @throws UnknownNotificationException For an unknown subject
	 *
	 * @spec openspec/specs/decidesk-notifications/spec.md#requirement-req-acn-001-every-notice-decidiq-sends-can-be-shown
	 */
	private function prepareStandard(INotification $notification, IL10N $l10n): INotification {
		$subject = $notification->getSubject();
		if (isset(self::SUBJECTS[$subject]) === false) {
			throw new UnknownNotificationException();
		}

		[$sentence, $page] = self::SUBJECTS[$subject];
		$notification->setParsedSubject($l10n->t($sentence, [$this->objectName(notification: $notification, l10n: $l10n)]));
		$this->setDetail(notification: $notification, l10n: $l10n, subject: $subject, params: $notification->getSubjectParameters());
		$notification->setLink($this->appLink(path: $this->objectPath(notification: $notification, page: $page)));
		return $notification;
	}//end prepareStandard()

	/**
	 * What a standard notice calls its object: the title the sender gave, or
	 * "this motion" / "this meeting" by the page the subject links to.
	 *
	 * @param INotification $notification The notification, of a known standard subject
	 * @param IL10N         $l10n         Translations in the recipient's language
	 *
	 * @return string
	 *
	 * @spec openspec/specs/decidesk-notifications/spec.md#requirement-req-acn-001-every-notice-decidiq-sends-can-be-shown
	 */
	private function objectName(INotification $notification, IL10N $l10n): string {
		$params = $notification->getSubjectParameters();
		$named = (string)($params['meetingTitle'] ?? $params['motionTitle'] ?? $params['title'] ?? '');
		if ($named !== '') {
			return $named;
		}

		if (self::SUBJECTS[$notification->getSubject()][1] === 'motions/') {
			return $l10n->t('this motion');
		}

		return $l10n->t('this meeting');
	}//end objectName()

	/**
	 * The app path of the notice's object, or the app's start page when the
	 * subject has no page or the notice no object.
	 *
	 * @param INotification $notification The notification
	 * @param string        $page         The page the subject links to
	 *
	 * @return string
	 *
	 * @spec openspec/specs/decidesk-notifications/spec.md#requirement-req-acn-001-every-notice-decidiq-sends-can-be-shown
	 */
	private function objectPath(INotification $notification, string $page): string {
		if ($page === '' || $notification->getObjectId() === '') {
			return '';
		}

		return $page . rawurlencode($notification->getObjectId());
	}//end objectPath()

	/**
	 * A free message: its own title, sentence and link.
	 *
	 * @param INotification        $notification The notification
	 * @param IL10N                $l10n         Translations in the recipient's language
	 * @param string               $subject      decidiq_message
	 * @param array<string, mixed> $params       `title`, `message`, `link`
	 *
	 * @return INotification
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) One signature for every OWN_SHAPE renderer; this one does not need the subject.
	 *
	 * @spec openspec/specs/decidesk-notifications/spec.md#requirement-req-acn-001-every-notice-decidiq-sends-can-be-shown
	 */
	private function prepareMessage(INotification $notification, IL10N $l10n, string $subject, array $params): INotification {
		$notification->setParsedSubject((string)($params['title'] ?? $l10n->t('Decidiq')));
		$message = (string)($params['message'] ?? '');
		if ($message !== '') {
			$notification->setParsedMessage($message);
		}

		$notification->setLink($this->appLink(path: ltrim((string)($params['link'] ?? ''), '/')));
		return $notification;
	}//end prepareMessage()

	/**
	 * The notice for a queued export with attachments: ready links the file in
	 * Files, failed says so.
	 *
	 * @param INotification        $notification The notification
	 * @param IL10N                $l10n         Translations in the recipient's language
	 * @param string               $subject      export_bundle_ready or export_bundle_failed
	 * @param array<string, mixed> $params       `title` (the file name) and `fileId`
	 *
	 * @return INotification
	 *
	 * @spec openspec/specs/motion-management/spec.md#requirement-req-mxp-003-a-large-export-runs-in-the-background-and-says-when-it-is-ready
	 */
	private function prepareExportBundle(INotification $notification, IL10N $l10n, string $subject, array $params): INotification {
		$name = (string)($params['title'] ?? '');
		if ($subject === 'export_bundle_failed') {
			$notification->setParsedSubject($l10n->t('%s could not be made. Try again, or export a ZIP.', [$name]));
			$notification->setLink($this->appLink(path: ''));
			return $notification;
		}

		$notification->setParsedSubject($l10n->t('%s is ready in your Decidiq exports folder', [$name]));
		$fileId = (string)($params['fileId'] ?? '');
		$link   = '/index.php/apps/files/?dir=' . rawurlencode('/Decidiq exports');
		if ($fileId !== '') {
			$link = '/index.php/f/' . rawurlencode($fileId);
		}

		$notification->setLink($this->urlGenerator->getAbsoluteURL($link));
		return $notification;
	}//end prepareExportBundle()

	/**
	 * Set the second line of a meeting notice when its parameter is known.
	 *
	 * @param INotification        $notification The notification
	 * @param IL10N                $l10n         Translations in the recipient's language
	 * @param string               $subject      The subject key
	 * @param array<string, mixed> $params       The subject parameters
	 *
	 * @return void
	 *
	 * @spec openspec/specs/decidesk-notifications/spec.md#requirement-req-mrd-001-meeting-notices-follow-the-member-switches
	 */
	private function setDetail(INotification $notification, IL10N $l10n, string $subject, array $params): void {
		if (isset(self::DETAILS[$subject]) === false) {
			return;
		}

		[$sentence, $key] = self::DETAILS[$subject];
		$value = (string)($params[$key] ?? '');
		if ($value !== '') {
			$notification->setParsedMessage($l10n->t($sentence, [$value]));
		}

	}//end setDetail()

	/**
	 * An absolute link into the decidiq app.
	 *
	 * @param string $path App-relative path without a leading slash, or ''
	 *
	 * @return string
	 *
	 * @spec openspec/specs/decidesk-notifications/spec.md#requirement-req-acn-001-every-notice-decidiq-sends-can-be-shown
	 */
	private function appLink(string $path): string {
		return rtrim($this->urlGenerator->linkToRouteAbsolute(AppIdentity::APP_ID . '.dashboard.page'), '/') . '/' . $path;
	}//end appLink()
}//end class
