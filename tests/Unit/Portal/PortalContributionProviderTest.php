<?php

/**
 * Unit tests for the Portaliq portal contribution provider.
 *
 * Pins Decidiq's ADR-046 contract-v2.2 contribution: the dependency-free
 * duck-typed shape (inert without portaliq), the v2 getAudiences() + v1
 * getAudience() pair, the `citizen` read + inbox manifest (scoping map, default
 * subjectRef scoping, minTrust, the inbox `kind`) and the subject-safe field
 * projections. Also pins every scopeField and projected read field against the
 * shipped register JSON at HEAD so a schema drift (renamed scope property,
 * dropped whitelist field) fails here instead of silently scoping portal reads
 * to nothing or dropping a projected column.
 *
 * Subjects use the nil-UUID pattern per the change design.md Seed Data section —
 * self-evidently fake, never colliding with live data. The provider is
 * constructed directly — it is a plain dependency-free class by contract
 * (amendment A1), so no mocks and no container are involved.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-10-07-portal-contribution/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Portal;

use OCA\Decidiq\Kernel\Contracts\ConfidentialPapersInterface;
use OCA\Decidiq\Portal\PortalContributionProvider;
use OCA\Decidiq\Service\SettingsService;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Pin the declarative portal contribution manifest.
 *
 * @spec openspec/changes/archive/2026-10-07-portal-contribution/specs/portal-contribution/spec.md
 */
final class PortalContributionProviderTest extends TestCase {

	/**
	 * Server-derived subject fixture for the citizen audience (nil UUIDs).
	 *
	 * @var array<string, mixed>
	 */
	private const CITIZEN_SUBJECT = [
		'subjectRef' => '00000000-0000-0000-0000-000000000001',
		'audience' => 'citizen',
		'organisation' => '00000000-0000-0000-0000-000000000002',
		'trust' => 'low',
	];

	/**
	 * The provider under test (direct construction — no container).
	 *
	 * @var PortalContributionProvider
	 */
	private PortalContributionProvider $provider;

	/**
	 * Construct the provider directly before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->provider = new PortalContributionProvider();

	}//end setUp()

	/**
	 * The provider is plain: no parent, no interface, no required constructor
	 * argument, and its source references no portaliq symbol (inert without
	 * portaliq, A1).
	 *
	 * @return void
	 */
	public function testProviderIsPlainAndDependencyFree(): void {
		$reflection = new ReflectionClass(PortalContributionProvider::class);

		self::assertFalse(condition: $reflection->getParentClass(), message: 'Provider must not extend any class');
		self::assertSame(expected: [], actual: $reflection->getInterfaceNames(), message: 'Provider must implement no interface');
		// `new PortalContributionProvider()` must keep working without a
		// container: a constructor may only take optional, nullable services
		// (the l10n factory), never a required dependency.
		$constructor = $reflection->getConstructor();
		if ($constructor !== null) {
			self::assertSame(expected: 0, actual: $constructor->getNumberOfRequiredParameters(), message: 'Provider must need no constructor argument');
			foreach ($constructor->getParameters() as $parameter) {
				self::assertTrue(condition: $parameter->allowsNull(), message: 'Constructor argument '.$parameter->getName().' must be nullable');
			}
		}

		// The reflection interface check above already proves there is no
		// implements clause. The docblock legitimately names portaliq in prose;
		// the invariant here is that no *code* references a portaliq symbol —
		// no import and no FQCN.
		$source = (string)file_get_contents(filename: (string)$reflection->getFileName());
		self::assertStringNotContainsString(needle: 'use OCA\\Portaliq', haystack: $source, message: 'Provider must not import a portaliq symbol');
		self::assertStringNotContainsString(needle: 'OCA\\Portaliq\\', haystack: $source, message: 'Provider must not reference a portaliq FQCN');

	}//end testProviderIsPlainAndDependencyFree()

	/**
	 * The getAudiences() (v2) and getAudience() (v1) methods agree on `citizen`.
	 *
	 * @return void
	 */
	public function testAudiencesOnBothContractVersions(): void {
		self::assertSame(expected: ['citizen'], actual: $this->provider->getAudiences());
		self::assertSame(expected: 'citizen', actual: $this->provider->getAudience());
		self::assertContains(needle: $this->provider->getAudience(), haystack: $this->provider->getAudiences());

	}//end testAudiencesOnBothContractVersions()

	/**
	 * Any audience other than `citizen` — including empty — fails closed to null.
	 *
	 * @return void
	 */
	public function testUnknownAudienceYieldsNull(): void {
		self::assertNull(actual: $this->provider->getContribution(['audience' => 'client']));
		self::assertNull(actual: $this->provider->getContribution(['audience' => 'signer']));
		self::assertNull(actual: $this->provider->getContribution(['audience' => '']));
		self::assertNull(actual: $this->provider->getContribution([]));

	}//end testUnknownAudienceYieldsNull()

	/**
	 * The citizen manifest ships the four documented collections, each scoped by
	 * the DEFAULT subjectRef (no scopeClaim), gated `low`, and read-only.
	 *
	 * @return void
	 */
	public function testCitizenManifestShape(): void {
		$manifest = $this->provider->getContribution(self::CITIZEN_SUBJECT);

		self::assertIsArray(actual: $manifest);
		self::assertSame(expected: 'Council and participation', actual: $manifest['label']);
		self::assertCount(expectedCount: 5, haystack: $manifest['actions'], message: 'createReaction, createBudgetProposal, castMotionAdvice, subscribeToPublications and unsubscribeFromPublications');
		self::assertSame(expected: [], actual: $manifest['notifications'], message: 'No manifest-level notification dispatch this wave');

		$byId = [];
		foreach ($manifest['collections'] as $collection) {
			$byId[$collection['id']] = $collection;
		}

		self::assertSame(
			expected: ['citizenReactions', 'citizenVotes', 'citizenBudgetProposals', 'citizenNotifications', 'citizenSubscriptions', 'publicCalendar', 'publicBroadcasts', 'motionsOpenForAdvice', 'publicAncillaryPositions', 'confidentialAgendaItems'],
			actual: array_keys($byId),
			message: 'Exactly the five documented citizen collections, the public calendar, the public broadcasts, the motions open for advice, the ancillary positions and the confidential papers, in order'
		);

		// The public calendar and broadcasts are read without an account, and the
		// confidential papers need DigiD or eHerkenning; they are tested on their own.
		unset($byId['publicCalendar'], $byId['publicBroadcasts'], $byId['motionsOpenForAdvice'], $byId['publicAncillaryPositions'], $byId['confidentialAgendaItems']);
		foreach ($byId as $collection) {
			self::assertSame(expected: 'decidiq', actual: $collection['register']);
			self::assertTrue(condition: $collection['listable']);
			self::assertSame(expected: 'low', actual: $collection['minTrust'], message: 'Password edge for the participation collections');
			self::assertArrayNotHasKey(key: 'scopeClaim', array: $collection, message: 'Citizen scopes by the pseudonymous subjectRef, not a claim');
			self::assertArrayNotHasKey(key: 'via', array: $collection, message: 'No via joins this wave');
			self::assertNotSame(expected: '', actual: $collection['scopeField'], message: 'Every citizen collection is per-subject scoped');
		}

	}//end testCitizenManifestShape()

	/**
	 * Each collection scopes by the correct field and projects exactly the
	 * documented subject-safe whitelist (with the forbidden columns dropped).
	 *
	 * @return void
	 */
	public function testCitizenCollectionScopingAndProjection(): void {
		$byId = $this->collectionsById();

		self::assertSame(expected: 'consultation-reaction', actual: $byId['citizenReactions']['schema']);
		self::assertSame(expected: 'submitterId', actual: $byId['citizenReactions']['scopeField']);
		self::assertSame(
			expected: ['body', 'submittedAt', 'moderationStatus', 'voteCount', 'proposalTitle', 'proposalAmount'],
			actual: $byId['citizenReactions']['fields']
		);
		foreach (['moderationReason', 'publicationDate', 'depublicationDate', 'submitterId'] as $forbidden) {
			self::assertNotContains(needle: $forbidden, haystack: $byId['citizenReactions']['fields'], message: "Reactions must drop {$forbidden}");
		}

		self::assertSame(expected: 'citizen-vote', actual: $byId['citizenVotes']['schema']);
		self::assertSame(expected: 'voterId', actual: $byId['citizenVotes']['scopeField']);
		self::assertSame(
			expected: ['voteValue', 'motionId', 'proposalId', 'citizenPanelId', 'weight', 'isProxy', 'castAt', 'notes'],
			actual: $byId['citizenVotes']['fields']
		);

		self::assertSame(expected: 'budget-proposal', actual: $byId['citizenBudgetProposals']['schema']);
		self::assertSame(expected: 'submitter', actual: $byId['citizenBudgetProposals']['scopeField']);
		self::assertSame(
			expected: ['title', 'description', 'requestedAmount', 'category', 'status', 'votesFor', 'votesAgainst'],
			actual: $byId['citizenBudgetProposals']['fields']
		);

		self::assertSame(expected: 'notification', actual: $byId['citizenNotifications']['schema']);
		self::assertSame(expected: 'recipientId', actual: $byId['citizenNotifications']['scopeField']);
		self::assertSame(expected: 'inbox', actual: $byId['citizenNotifications']['kind'], message: 'The notification collection is the inbox');
		self::assertSame(
			expected: ['type', 'subject', 'content', 'channel', 'status', 'sentAt', 'readAt'],
			actual: $byId['citizenNotifications']['fields']
		);

	}//end testCitizenCollectionScopingAndProjection()

	/**
	 * Residents read the council calendar without an account: the collection
	 * is anonymous, filtered to meetings, sorted by date, and projects only the
	 * seven calendar fields (REQ-ACAL-005).
	 *
	 * @spec openspec/specs/activity-calendar/spec.md#requirement-req-acal-005-residents-read-the-calendar-without-an-account
	 *
	 * @return void
	 */
	public function testThePublicCalendarIsAnonymousWithCalendarFieldsOnly(): void {
		$byId = $this->collectionsById();

		self::assertArrayHasKey(key: 'publicCalendar', array: $byId);
		$calendar = $byId['publicCalendar'];
		self::assertSame(expected: 'publication-payload', actual: $calendar['schema']);
		self::assertTrue(condition: $calendar['anonymous']);
		self::assertArrayNotHasKey(key: 'minTrust', array: $calendar, message: 'An anonymous entry with a minTrust is dropped fail-closed by portaliq');
		self::assertSame(
			expected: ['title', 'bodyName', 'meetingDate', 'meetingType', 'location', 'audiences', 'oriType'],
			actual: $calendar['fields']
		);
		self::assertSame(expected: ['oriType' => 'Vergadering'], actual: $calendar['defaultFilters']);
		// Portaliq reads an anonymous collection as the public may read it; the
		// filter keeps decisions out of the calendar.
		self::assertSame(expected: ['oriType' => 'Vergadering'], actual: $calendar['filter']);
		self::assertSame(expected: ['field' => 'meetingDate', 'direction' => 'asc'], actual: $calendar['defaultSort']);

	}//end testThePublicCalendarIsAnonymousWithCalendarFieldsOnly()

	/**
	 * Residents see live and recent broadcasts without an account, and the
	 * whitelist never holds a staff field (REQ-LSTR-008).
	 *
	 * @spec openspec/changes/archive/2026-10-10-live-public-livestream/specs/meeting-broadcast/spec.md#requirement-req-lstr-008-residents-see-live-and-recent-broadcasts-through-portaliq
	 *
	 * @return void
	 */
	public function testPublicBroadcastsAreAnonymousWithoutStaffFields(): void {
		$byId = $this->collectionsById();

		self::assertArrayHasKey(key: 'publicBroadcasts', array: $byId);
		$broadcasts = $byId['publicBroadcasts'];
		self::assertSame(expected: 'decidiq', actual: $broadcasts['register']);
		self::assertSame(expected: 'meeting-broadcast', actual: $broadcasts['schema']);
		self::assertTrue(condition: $broadcasts['anonymous']);
		self::assertTrue(condition: $broadcasts['listable']);
		self::assertArrayNotHasKey(key: 'minTrust', array: $broadcasts, message: 'An anonymous entry with a minTrust is dropped fail-closed by portaliq');
		self::assertSame(
			expected: ['title', 'eveningTitle', 'bodyName', 'scheduledDate', 'lifecycle', 'playerUrl', 'recordingUrl', 'captionTracks'],
			actual: $broadcasts['fields']
		);
		foreach (['previewUrl', 'testNote', 'testedBy', 'testResult', 'publicWindows'] as $staffField) {
			self::assertNotContains(needle: $staffField, haystack: $broadcasts['fields'], message: $staffField . ' is staff-only');
		}

		self::assertSame(expected: ['field' => 'scheduledDate', 'direction' => 'desc'], actual: $broadcasts['defaultSort']);

	}//end testPublicBroadcastsAreAnonymousWithoutStaffFields()

	/**
	 * Motions with a citizen advisory vote, read without an account (REQ-CAV-003).
	 *
	 * Only motions the griffie allowed citizen voting on are listed, and
	 * OpenRegister's Decision read rule already limits an anonymous caller to
	 * published decisions. The counts travel with the motion so the portal can
	 * show the result once the vote closes; nothing about who voted is listed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-10-participation-citizen-advisory-vote-on-motions/specs/citizen-participation/spec.md#requirement-req-cav-003-the-advisory-result-shows-apart-from-the-councils-vote
	 */
	public function testMotionsOpenForAdviceAreAnonymousWithTheirCounts(): void {
		$byId = $this->collectionsById();

		self::assertArrayHasKey(key: 'motionsOpenForAdvice', array: $byId);
		$motions = $byId['motionsOpenForAdvice'];
		self::assertSame(expected: 'decidiq', actual: $motions['register']);
		self::assertSame(expected: 'decision', actual: $motions['schema']);
		self::assertTrue(condition: $motions['anonymous']);
		self::assertTrue(condition: $motions['listable']);
		self::assertArrayNotHasKey(key: 'minTrust', array: $motions, message: 'An anonymous entry with a minTrust is dropped fail-closed by portaliq');
		self::assertSame(expected: ['citizenVotingAllowed' => true], actual: $motions['defaultFilters']);
		self::assertSame(expected: ['citizenVotingAllowed' => true], actual: $motions['filter']);
		self::assertSame(
			expected: ['title', 'text', 'motionType', 'citizenVotingStatus', 'citizenAdviceFor', 'citizenAdviceAgainst', 'citizenAdviceAbstain'],
			actual: $motions['fields']
		);
		foreach (['proposer', 'coSigners', 'externalReference', 'sourceApp'] as $field) {
			self::assertNotContains(needle: $field, haystack: $motions['fields']);
		}

	}//end testMotionsOpenForAdviceAreAnonymousWithTheirCounts()

	/**
	 * Residents read members' ancillary positions without an account, with the
	 * six public fields only; the read rule on the schema admits an anonymous
	 * caller to a position whose publicationDate has passed and to nothing else.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-baseline/spec.md#requirement-req-plb-007-residents-read-members-ancillary-positions-without-an-account
	 */
	public function testAncillaryPositionsAreAnonymousWithTheSixPublicFields(): void {
		$byId = $this->collectionsById();

		self::assertArrayHasKey(key: 'publicAncillaryPositions', array: $byId);
		$positions = $byId['publicAncillaryPositions'];
		self::assertSame(expected: 'decidiq', actual: $positions['register']);
		self::assertSame(expected: 'ancillary-position', actual: $positions['schema']);
		self::assertTrue(condition: $positions['anonymous']);
		self::assertTrue(condition: $positions['listable']);
		self::assertArrayNotHasKey(key: 'minTrust', array: $positions, message: 'An anonymous entry with a minTrust is dropped fail-closed by portaliq');
		self::assertSame(
			expected: ['person', 'organisation', 'role', 'remunerated', 'startDate', 'endDate'],
			actual: $positions['fields']
		);

		$schema = $this->schemasBySlug()['ancillary-position'];
		self::assertContains(
			needle: ['group' => 'public', 'match' => ['publicationDate' => ['$lte' => '$now']], 'crossOrganisation' => true],
			haystack: $schema['authorization']['read'],
			message: 'Only a published position is readable without an account'
		);

	}//end testAncillaryPositionsAreAnonymousWithTheSixPublicFields()

	/**
	 * Only `citizenNotifications` carries `kind: inbox`; the read collections do not.
	 *
	 * @return void
	 */
	public function testOnlyNotificationsCollectionIsInbox(): void {
		$byId = $this->collectionsById();

		self::assertArrayNotHasKey(key: 'kind', array: $byId['citizenReactions']);
		self::assertArrayNotHasKey(key: 'kind', array: $byId['citizenVotes']);
		self::assertArrayNotHasKey(key: 'kind', array: $byId['citizenBudgetProposals']);
		self::assertSame(expected: 'inbox', actual: $byId['citizenNotifications']['kind']);

	}//end testOnlyNotificationsCollectionIsInbox()

	/**
	 * The citizen manifest declares exactly `createReaction` and
	 * `createBudgetProposal`, both `minTrust: low` (REQ-DKPCA-004), and
	 * `castMotionAdvice` at `minTrust: substantial` (REQ-CAV-002), all
	 * `type: create`.
	 *
	 * @return void
	 */
	public function testCitizenManifestDeclaresExactlyTheFourCreateActions(): void {
		$actionsById = array_filter($this->actionsById(), static fn(array $action): bool => $action['type'] === 'create');

		self::assertSame(
			expected: ['createReaction', 'createBudgetProposal', 'castMotionAdvice', 'subscribeToPublications'],
			actual: array_keys($actionsById),
			message: 'Exactly the four documented citizen create actions, in order'
		);

		$minTrust = [
			'createReaction' => 'low',
			'createBudgetProposal' => 'low',
			'castMotionAdvice' => 'substantial',
			'subscribeToPublications' => 'low',
		];
		foreach ($actionsById as $actionId => $action) {
			self::assertSame(expected: $minTrust[$actionId], actual: $action['minTrust'], message: "{$actionId}: minimum trust level");
			self::assertSame(expected: 'decidiq', actual: $action['register']);
		}

	}//end testCitizenManifestDeclaresExactlyTheThreeCreateActions()

	/**
	 * `castMotionAdvice` (REQ-CAV-002, issue #1418): a resident signed in at
	 * trust level substantial gives voor, tegen or onthoud on a motion, and
	 * only while the motion's advisory vote is open. The voter id is stamped
	 * from the subject, never sent by the client.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-10-participation-citizen-advisory-vote-on-motions/specs/citizen-participation/spec.md#requirement-req-cav-002-a-verified-resident-gives-one-advisory-vote-while-it-is-open
	 */
	public function testCastMotionAdviceActionShape(): void {
		$actions = $this->actionsById();
		self::assertArrayHasKey(key: 'castMotionAdvice', array: $actions, message: 'A resident has no way to vote on a motion (#1418)');
		$action = $actions['castMotionAdvice'];

		self::assertSame(expected: 'citizen-vote', actual: $action['schema']);
		self::assertSame(expected: 'voterId', actual: $action['scopeField'], message: 'The voter is stamped from subjectRef, never client-writable');
		self::assertSame(expected: 'substantial', actual: $action['minTrust'], message: 'One vote per person needs a verified identity');
		self::assertSame(expected: ['motionId', 'voteValue'], actual: $action['fields']);
		self::assertArrayHasKey(key: 'castAt', array: $action['defaults']);
		self::assertSame(expected: 1, actual: $action['defaults']['weight']);
		self::assertFalse(condition: $action['defaults']['isProxy']);

		self::assertSame(
			expected: [
				'field' => 'motionId',
				'parentSchema' => 'decision',
				'statusField' => 'citizenVotingStatus',
				'statusValue' => 'open',
			],
			actual: $action['parentConstraint']
		);

	}//end testCastMotionAdviceActionShape()

	/**
	 * `createReaction` (REQ-DKPCA-001): exact client whitelist, scope field +
	 * defaults stamp the intake state, parent constraint requires an open
	 * consultation.
	 *
	 * @return void
	 */
	public function testCreateReactionActionShape(): void {
		$action = $this->actionsById()['createReaction'];

		self::assertSame(expected: 'consultation-reaction', actual: $action['schema']);
		self::assertSame(expected: 'submitterId', actual: $action['scopeField'], message: 'Scope is stamped from subjectRef, never client-writable');
		self::assertSame(expected: ['consultation', 'body'], actual: $action['fields']);
		self::assertSame(expected: 'pending', actual: $action['defaults']['moderationStatus']);
		self::assertArrayHasKey(key: 'submittedAt', array: $action['defaults']);
		self::assertNotSame(expected: '', actual: $action['defaults']['submittedAt']);

		foreach (['submitterId', 'moderationStatus', 'moderationReason', 'publicationDate', 'depublicationDate', 'voteCount'] as $forbidden) {
			self::assertNotContains(needle: $forbidden, haystack: $action['fields'], message: "createReaction must never client-whitelist {$forbidden}");
		}

		self::assertSame(
			expected: [
				'field' => 'consultation',
				'parentSchema' => 'public-consultation',
				'statusField' => 'status',
				'statusValue' => 'open',
			],
			actual: $action['parentConstraint']
		);

	}//end testCreateReactionActionShape()

	/**
	 * `createBudgetProposal` (REQ-DKPCA-002): exact client whitelist, scope
	 * field + defaults stamp the intake state (no `submittedAt` — the schema
	 * has none), parent constraint requires a submission-phase budget round.
	 *
	 * @return void
	 */
	public function testCreateBudgetProposalActionShape(): void {
		$action = $this->actionsById()['createBudgetProposal'];

		self::assertSame(expected: 'budget-proposal', actual: $action['schema']);
		self::assertSame(expected: 'submitter', actual: $action['scopeField'], message: 'Scope is stamped from subjectRef, never client-writable');
		self::assertSame(
			expected: ['participatoryBudget', 'title', 'description', 'requestedAmount', 'category'],
			actual: $action['fields']
		);
		self::assertSame(expected: ['status' => 'submitted'], actual: $action['defaults'], message: 'No submittedAt — budget-proposal has no such property');

		foreach (['submitter', 'status', 'votesFor', 'votesAgainst'] as $forbidden) {
			self::assertNotContains(needle: $forbidden, haystack: $action['fields'], message: "createBudgetProposal must never client-whitelist {$forbidden}");
		}

		self::assertSame(
			expected: [
				'field' => 'participatoryBudget',
				'parentSchema' => 'participatory-budget',
				'statusField' => 'status',
				'statusValue' => 'submission',
			],
			actual: $action['parentConstraint']
		);

	}//end testCreateBudgetProposalActionShape()

	/**
	 * Write-IDOR / lifecycle invariant (REQ-DKPCA-003): the scope field and
	 * every staff-only field are always in the server-side stamp
	 * (`scopeField`/`defaults`), never in either action's client whitelist —
	 * and a non-`citizen` audience still returns null.
	 *
	 * @return void
	 */
	public function testScopeAndStaffFieldsAreNeverClientWhitelisted(): void {
		$staffOnly = ['moderationReason', 'publicationDate', 'depublicationDate', 'voteCount', 'votesFor', 'votesAgainst'];

		foreach ($this->actionsById() as $actionId => $action) {
			self::assertNotContains(
				needle: $action['scopeField'],
				haystack: $action['fields'],
				message: "{$actionId}: scope field must never be client-writable"
			);

			foreach ($staffOnly as $forbidden) {
				self::assertNotContains(
					needle: $forbidden,
					haystack: $action['fields'],
					message: "{$actionId}: staff-only field '{$forbidden}' must never be client-writable"
				);
			}
		}

		self::assertNull(actual: $this->provider->getContribution(['audience' => 'client']));

	}//end testScopeAndStaffFieldsAreNeverClientWhitelisted()

	/**
	 * Register-drift pin: every scopeField and every projected field exists as a
	 * property on the declared schema in the shipped register JSON at HEAD.
	 *
	 * @return void
	 */
	public function testManifestMatchesShippedRegisterSchemas(): void {
		$propertiesBySlug = $this->schemaPropertiesBySlug();

		foreach ($this->collectionsById() as $collection) {
			$slug = $collection['schema'];
			self::assertArrayHasKey(key: $slug, array: $propertiesBySlug, message: "Schema slug '{$slug}' must exist in the register");

			$properties = $propertiesBySlug[$slug];

			foreach ($collection['fields'] as $field) {
				self::assertArrayHasKey(
					key: $field,
					array: $properties,
					message: "Projected field '{$field}' must exist on schema '{$slug}'"
				);
			}

			if (($collection['anonymous'] ?? false) === true) {
				continue;
			}

			self::assertArrayHasKey(
				key: $collection['scopeField'],
				array: $properties,
				message: "scopeField '{$collection['scopeField']}' must exist on schema '{$slug}'"
			);
		}

	}//end testManifestMatchesShippedRegisterSchemas()

	/**
	 * Register-drift pin for the create actions (REQ-DKPCA-001/002, tasks.md
	 * T07): every whitelisted + stamped field exists on the shipped schema,
	 * and each parent schema's status enum includes the required open state.
	 *
	 * @return void
	 */
	public function testCreateActionsMatchShippedRegisterSchemas(): void {
		$schemas = $this->schemasBySlug();

		foreach ($this->actionsById() as $actionId => $action) {
			$slug = $action['schema'];
			self::assertArrayHasKey(key: $slug, array: $schemas, message: "Schema slug '{$slug}' must exist in the register");

			$properties = ($schemas[$slug]['properties'] ?? []);

			self::assertArrayHasKey(
				key: $action['scopeField'],
				array: $properties,
				message: "{$actionId}: scopeField '{$action['scopeField']}' must exist on schema '{$slug}'"
			);

			foreach ($action['fields'] as $field) {
				self::assertArrayHasKey(
					key: $field,
					array: $properties,
					message: "{$actionId}: whitelisted field '{$field}' must exist on schema '{$slug}'"
				);
			}

			foreach (array_keys($action['defaults'] ?? []) as $field) {
				self::assertArrayHasKey(
					key: $field,
					array: $properties,
					message: "{$actionId}: stamped default field '{$field}' must exist on schema '{$slug}'"
				);
			}

			// A subscription follows bodies, not one open parent object.
			if (isset($action['parentConstraint']) === false) {
				self::assertStringStartsWith('publication-subscription', $slug, "{$actionId}: only the subscription actions go without a parent constraint");
				continue;
			}

			$constraint = $action['parentConstraint'];
			$parentSlug = $constraint['parentSchema'];
			$parentSchema = ($schemas[$parentSlug] ?? null);
			self::assertNotNull(actual: $parentSchema, message: "Parent schema slug '{$parentSlug}' must exist in the register");

			$statusProperty = ($parentSchema['properties'][$constraint['statusField']] ?? null);
			self::assertIsArray(actual: $statusProperty, message: "Parent schema '{$parentSlug}' must declare a '{$constraint['statusField']}' property");
			self::assertContains(
				needle: $constraint['statusValue'],
				haystack: ($statusProperty['enum'] ?? []),
				message: "Parent schema '{$parentSlug}' status enum must include '{$constraint['statusValue']}'"
			);
		}//end foreach

	}//end testCreateActionsMatchShippedRegisterSchemas()

	/**
	 * A resident subscribes on the portal per body and kind, and chooses how often; the subject
	 * reference is stamped by the portal, never sent by the client (REQ-PSD-001).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-publication/spec.md#requirement-req-psd-001-anyone-can-subscribe-per-body-and-kind-and-choose-how-often
	 */
	public function testResidentsSubscribeToPublications(): void {
		$action = ($this->actionsById()['subscribeToPublications'] ?? null);

		self::assertIsArray($action, 'The citizen contribution offers subscribeToPublications');
		self::assertSame('create', $action['type']);
		self::assertSame('publication-subscription', $action['schema']);
		self::assertSame('subscriberRef', $action['scopeField']);
		self::assertSame('low', $action['minTrust']);
		self::assertSame(['governanceBodies', 'kinds', 'frequency'], $action['fields']);
		self::assertSame(['active' => true], $action['defaults']);
		self::assertNotContains('subscriberUserId', $action['fields'], 'A resident cannot name a member account');
	}//end testResidentsSubscribeToPublications()

	/**
	 * A resident lists his own subscriptions and stops one; stopping sets `active` to false and
	 * changes nothing else (REQ-PSD-001).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-publication/spec.md#requirement-req-psd-001-anyone-can-subscribe-per-body-and-kind-and-choose-how-often
	 */
	public function testResidentsListAndStopTheirSubscriptions(): void {
		$collection = ($this->collectionsById()['citizenSubscriptions'] ?? null);
		self::assertIsArray($collection, 'The citizen contribution lists citizenSubscriptions');
		self::assertSame('publication-subscription', $collection['schema']);
		self::assertSame('subscriberRef', $collection['scopeField']);
		self::assertSame(['governanceBodies', 'kinds', 'frequency', 'active', 'lastSentAt'], $collection['fields']);
		self::assertArrayNotHasKey('kind', $collection, 'Subscriptions are not an inbox');

		$stop = ($this->actionsById()['unsubscribeFromPublications'] ?? null);
		self::assertIsArray($stop, 'The citizen contribution offers unsubscribeFromPublications');
		self::assertSame('update', $stop['type']);
		self::assertSame('publication-subscription', $stop['schema']);
		self::assertSame('subscriberRef', $stop['scopeField']);
		self::assertSame(['active'], $stop['fields']);
		self::assertSame(['active' => false], $stop['set']);
	}//end testResidentsListAndStopTheirSubscriptions()

	/**
	 * Resolve the citizen manifest's collections keyed by their id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function collectionsById(): array {
		$manifest = $this->provider->getContribution(self::CITIZEN_SUBJECT);
		$byId = [];
		foreach (($manifest['collections'] ?? []) as $collection) {
			$byId[$collection['id']] = $collection;
		}

		return $byId;
	}//end collectionsById()

	/**
	 * Resolve the citizen manifest's create actions keyed by their id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function actionsById(): array {
		$manifest = $this->provider->getContribution(self::CITIZEN_SUBJECT);
		$byId = [];
		foreach (($manifest['actions'] ?? []) as $action) {
			$byId[$action['id']] = $action;
		}

		return $byId;
	}//end actionsById()

	/**
	 * Build a map of schema slug => property-name => property, from the register as
	 * the importer merges it (base plus register.d fragments).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function schemaPropertiesBySlug(): array {
		$register = SettingsService::shippedRegisterDescriptor();

		$bySlug = [];
		foreach (($register['components']['schemas'] ?? []) as $schema) {
			$slug = ($schema['slug'] ?? '');
			if ($slug === '') {
				continue;
			}

			$bySlug[$slug] = ($schema['properties'] ?? []);
		}

		return $bySlug;
	}//end schemaPropertiesBySlug()

	/**
	 * Build a map of schema slug => full schema definition (properties + enum
	 * metadata), from the register as the importer merges it (base plus
	 * register.d fragments).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function schemasBySlug(): array {
		$register = SettingsService::shippedRegisterDescriptor();

		$bySlug = [];
		foreach (($register['components']['schemas'] ?? []) as $schema) {
			$slug = ($schema['slug'] ?? '');
			if ($slug === '') {
				continue;
			}

			$bySlug[$slug] = $schema;
		}

		return $bySlug;
	}//end schemasBySlug()

	/**
	 * Every word a visitor reads comes from decidiq's catalogue in the reader's
	 * language; ids, schema slugs and field names stay as they are.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function testLabelsAreReadInTheReadersLanguage(): void {
		$dutch    = $this->catalogue(locale: 'nl');
		$provider = new PortalContributionProvider(l10nFactory: $this->factoryFor(catalogue: $dutch));
		$manifest = $provider->getContribution(self::CITIZEN_SUBJECT);

		self::assertIsArray(actual: $manifest);
		self::assertSame(expected: 'Raad en inspraak', actual: $manifest['label']);

		$votes = $this->collection(manifest: $manifest, id: 'citizenVotes');
		self::assertSame(expected: 'Mijn stemmen', actual: $votes['label']);
		self::assertSame(expected: 'citizen-vote', actual: $votes['schema'], message: 'A schema slug is never translated');
		self::assertContains(needle: 'voteValue', haystack: $votes['fields'], message: 'A field name is never translated');
		self::assertSame(expected: 'Vergaderkalender', actual: $this->collection(manifest: $manifest, id: 'publicCalendar')['label']);
		self::assertSame(expected: ['oriType' => 'Vergadering'], actual: $this->collection(manifest: $manifest, id: 'publicCalendar')['defaultFilters']);
	}//end testLabelsAreReadInTheReadersLanguage()

	/**
	 * The council calendar's headings are declared, so a Dutch reader reads
	 * them in Dutch instead of the schema's English titles.
	 *
	 * @spec openspec/changes/archive/2026-11-25-council-calendar-columns-in-the-readers-language/specs/activity-calendar/spec.md#requirement-the-council-calendar-reads-in-the-readers-language
	 *
	 * @return void
	 */
	public function testTheCouncilCalendarHeadingsReadInTheReadersLanguage(): void {
		$provider = new PortalContributionProvider(l10nFactory: $this->factoryFor(catalogue: $this->catalogue(locale: 'nl')));
		$manifest = $provider->getContribution(self::CITIZEN_SUBJECT);
		self::assertIsArray(actual: $manifest);
		$calendar = $this->collection(manifest: $manifest, id: 'publicCalendar');

		$labels = array_map(static fn (array $config): string => $config['label'], $calendar['fieldConfigs']);
		self::assertSame(
			expected: ['title' => 'Vergadering', 'meetingDate' => 'Datum', 'bodyName' => 'Orgaan', 'meetingType' => 'Vergaderingstype', 'location' => 'Locatie', 'oriType' => 'Soort'],
			actual: $labels
		);
		self::assertSame(
			expected: ['meetingDate', 'title', 'bodyName', 'meetingType'],
			actual: array_column($calendar['columns'], 'field')
		);
		self::assertSame(expected: 'datetime', actual: $calendar['columns'][0]['render']);
		foreach (array_merge(array_column($calendar['columns'], 'field'), $calendar['detail']['fields']) as $field) {
			self::assertContains(needle: $field, haystack: $calendar['fields'], message: 'Only whitelisted fields are shown');
			self::assertArrayHasKey(key: $field, array: $calendar['fieldConfigs'], message: 'Every shown field has a declared label');
		}

	}//end testTheCouncilCalendarHeadingsReadInTheReadersLanguage()

	/**
	 * The meeting type and the kind of record read as words in the reader's
	 * language; the stored values they label stay as they are.
	 *
	 * @spec openspec/changes/archive/2026-11-25-council-calendar-meeting-type-in-the-readers-language/specs/activity-calendar/spec.md#requirement-the-council-calendar-names-the-meeting-type-in-the-readers-language
	 *
	 * @return void
	 */
	public function testTheCouncilCalendarNamesTheMeetingTypeInTheReadersLanguage(): void {
		$provider = new PortalContributionProvider(l10nFactory: $this->factoryFor(catalogue: $this->catalogue(locale: 'nl')));
		$manifest = $provider->getContribution(self::CITIZEN_SUBJECT);
		self::assertIsArray(actual: $manifest);
		$configs = $this->collection(manifest: $manifest, id: 'publicCalendar')['fieldConfigs'];

		self::assertSame(
			expected: [
				'regular' => 'Gewone vergadering',
				'extraordinary' => 'Extra vergadering',
				'committee' => 'Commissievergadering',
				'public hearing' => 'Openbare hoorzitting',
				'general_assembly' => 'Algemene vergadering',
			],
			actual: $configs['meetingType']['valueLabels']
		);
		self::assertSame(
			expected: ['Vergadering' => 'Vergadering', 'Besluit' => 'Besluit', 'Verslag' => 'Notulen'],
			actual: $configs['oriType']['valueLabels']
		);

		$english = $this->provider->getContribution(self::CITIZEN_SUBJECT);
		self::assertIsArray(actual: $english);
		self::assertSame(
			expected: 'Regular meeting',
			actual: $this->collection(manifest: $english, id: 'publicCalendar')['fieldConfigs']['meetingType']['valueLabels']['regular']
		);
	}//end testTheCouncilCalendarNamesTheMeetingTypeInTheReadersLanguage()

	/**
	 * A label added to the manifest without a Dutch entry in l10n/source/nl.json fails
	 * here, instead of reaching a Dutch resident in English.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function testEveryVisibleLabelHasADutchTranslation(): void {
		$english = $this->provider->getContribution(self::CITIZEN_SUBJECT);
		$dutch   = $this->catalogue(locale: 'nl');
		$source  = $this->catalogue(locale: 'en');

		self::assertIsArray(actual: $english);
		$missing = [];
		foreach ($this->visibleLabels(manifest: $english) as $label) {
			if (isset($dutch[$label]) === false || trim((string)$dutch[$label]) === '' || isset($source[$label]) === false) {
				$missing[] = $label;
			}
		}

		self::assertSame(expected: [], actual: $missing, message: 'Labels without an entry in l10n/source/en.json and l10n/source/nl.json');
	}//end testEveryVisibleLabelHasADutchTranslation()

	/**
	 * Without a factory the provider answers in the English source, as before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md
	 */
	public function testWithoutAFactoryTheSourceStays(): void {
		$manifest = $this->provider->getContribution(self::CITIZEN_SUBJECT);

		self::assertIsArray(actual: $manifest);
		self::assertSame(expected: 'My votes', actual: $this->collection(manifest: $manifest, id: 'citizenVotes')['label']);
	}//end testWithoutAFactoryTheSourceStays()

	/**
	 * One collection of a manifest by id.
	 *
	 * @param array<string, mixed> $manifest The manifest.
	 * @param string               $id       The collection id.
	 *
	 * @return array<string, mixed>
	 */
	private function collection(array $manifest, string $id): array {
		foreach ($manifest['collections'] as $collection) {
			if ($collection['id'] === $id) {
				return $collection;
			}
		}

		self::fail('No collection '.$id);
	}//end collection()

	/**
	 * The `label` and `group` strings of a manifest, at any depth outside machine keys.
	 *
	 * @param array<array-key, mixed> $manifest The manifest.
	 *
	 * @return array<int, string>
	 */
	private function visibleLabels(array $manifest): array {
		$labels = [];
		foreach ($manifest as $key => $value) {
			if ($key === 'valueLabels' && is_array($value) === true) {
				array_walk_recursive(
					$value,
					static function (mixed $label) use (&$labels): void {
						if (is_string($label) === true && $label !== '') {
							$labels[] = $label;
						}
					}
				);
				continue;
			}

			if (is_array($value) === true && in_array($key, ['fields', 'defaults', 'defaultFilters', 'defaultSort', 'parentConstraint', 'set'], true) === false) {
				$labels = array_merge($labels, $this->visibleLabels(manifest: $value));
				continue;
			}

			if (in_array($key, ['label', 'group'], true) === true && is_string($value) === true && $value !== '') {
				$labels[] = $value;
			}
		}

		return $labels;
	}//end visibleLabels()

	/**
	 * The shipped catalogue of one locale.
	 *
	 * @param string $locale The locale, e.g. `nl`.
	 *
	 * @return array<string, string>
	 */
	private function catalogue(string $locale): array {
		$file = dirname(__DIR__, 3).'/l10n/source/'.$locale.'.json';
		$json = json_decode((string)file_get_contents($file), true);

		return (array)($json['translations'] ?? []);
	}//end catalogue()

	/**
	 * A factory whose decidiq catalogue answers from the given map, and marks
	 * anything else it is asked, so a machine value sent through it shows.
	 *
	 * @param array<string, string> $catalogue Source to translation.
	 *
	 * @return IFactory
	 */
	private function factoryFor(array $catalogue): IFactory {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => (string)($catalogue[$text] ?? 'untranslated:'.$text));
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->with('decidiq')->willReturn($l10n);

		return $factory;
	}//end factoryFor()
	/**
	 * The confidential papers collection with the setting unset: substantial, scoped by the claim (REQ-PSH-003).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-voting-record-and-confidential-papers/specs/portal-contribution/spec.md#requirement-req-psh-003-confidential-papers-reach-only-a-named-reader-at-the-declared-trust-level
	 */
	public function testConfidentialPapersNeedTheDeclaredTrustAndANamedReader(): void {
		$papers = $this->createMock(ConfidentialPapersInterface::class);
		$papers->method('minTrust')->willReturn('substantial');
		$manifest = (new PortalContributionProvider(confidentialPapers: $papers))->getContribution(subject: ['audience' => 'citizen']);
		$byId = array_column($manifest['collections'], null, 'id');
		$collection = $byId['confidentialAgendaItems'];

		self::assertSame('agenda-item', $collection['schema']);
		self::assertSame('substantial', $collection['minTrust']);
		self::assertSame('decidiq.personId', $collection['scopeClaim']);
		self::assertSame('authorisedPersons', $collection['scopeField']);
		self::assertSame(['public' => false], $collection['defaultFilters']);
		self::assertSame(
			['label' => 'Papers', 'provider' => 'confidentialPapers', 'opened' => 'confidentialPaperOpened'],
			$collection['documents']
		);
	}//end testConfidentialPapersNeedTheDeclaredTrustAndANamedReader()

	/**
	 * The setting `high` raises the collection's trust; without the service it is high too.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-voting-record-and-confidential-papers/specs/portal-contribution/spec.md#requirement-req-psh-003-confidential-papers-reach-only-a-named-reader-at-the-declared-trust-level
	 */
	public function testAHighSettingRaisesTheConfidentialTrust(): void {
		$papers = $this->createMock(ConfidentialPapersInterface::class);
		$papers->method('minTrust')->willReturn('high');
		$withHigh = (new PortalContributionProvider(confidentialPapers: $papers))->getContribution(subject: ['audience' => 'citizen']);
		$withoutService = $this->provider->getContribution(subject: ['audience' => 'citizen']);

		self::assertSame('high', array_column($withHigh['collections'], null, 'id')['confidentialAgendaItems']['minTrust']);
		self::assertSame('high', array_column($withoutService['collections'], null, 'id')['confidentialAgendaItems']['minTrust']);
	}//end testAHighSettingRaisesTheConfidentialTrust()

	/**
	 * The documents provider and the opened hook hand over to the service, and answer safely without it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-portal-voting-record-and-confidential-papers/specs/portal-contribution/spec.md#requirement-req-psh-004-every-portal-opening-of-a-confidential-paper-is-in-decidiqs-audit-log-first
	 */
	public function testTheConfidentialPaperMethodsHandOverToTheService(): void {
		$subject = ['subjectRef' => 'portal-1', 'trust' => 'substantial', 'identityType' => 'digid', 'audience' => 'citizen'];
		$papers = $this->createMock(ConfidentialPapersInterface::class);
		$papers->expects(self::once())->method('papers')->with('item-1')->willReturn([['id' => 'doc-1']]);
		$papers->expects(self::once())->method('opened')->with('item-1', 'doc-1', $subject)->willReturn(true);
		$provider = new PortalContributionProvider(confidentialPapers: $papers);

		self::assertSame([['id' => 'doc-1']], $provider->confidentialPapers(itemId: 'item-1'));
		self::assertTrue($provider->confidentialPaperOpened(itemId: 'item-1', documentId: 'doc-1', subject: $subject));
		self::assertSame([], $this->provider->confidentialPapers(itemId: 'item-1'));
		self::assertFalse($this->provider->confidentialPaperOpened(itemId: 'item-1', documentId: 'doc-1', subject: $subject));
	}//end testTheConfidentialPaperMethodsHandOverToTheService()

	/**
	 * The provider docblock no longer calls DigiD and eHerkenning deferred.
	 *
	 * @return void
	 */
	public function testTheDocblockNoLongerDefersDigid(): void {
		$doc = (string)file_get_contents((string)(new ReflectionClass(PortalContributionProvider::class))->getFileName());

		self::assertDoesNotMatchRegularExpression('/DigiD\/eHerkenning is DEFERRED/i', $doc);
		self::assertStringContainsString('confidentialAgendaItems', $doc);
	}//end testTheDocblockNoLongerDefersDigid()

	/**
	 * A citizen contribution for a session signed in with a Nextcloud account
	 * lists the member action next to the citizen actions (REQ-DKPORT-006).
	 *
	 * @return void
	 */
	public function testANextcloudSessionGetsTheMemberAction(): void {
		$subject  = array_merge(self::CITIZEN_SUBJECT, ['subjectRef' => 'janneke', 'provider' => 'nextcloud']);
		$ids      = array_column($this->provider->getContribution($subject)['actions'], 'id');
		$citizen  = array_column((new \OCA\Decidiq\Portal\PortalActions())->citizenActions(), 'id');

		self::assertContains(needle: 'readWrittenRound', haystack: $ids);
		self::assertContains(needle: 'answerWrittenRound', haystack: $ids);
		self::assertSame(expected: array_merge($citizen, ['readWrittenRound', 'answerWrittenRound']), actual: $ids);
	}//end testANextcloudSessionGetsTheMemberAction()

	/**
	 * Any other way in lists only the citizen actions, without the member action.
	 *
	 * @return void
	 */
	public function testAnyOtherSessionGetsOnlyTheCitizenActions(): void {
		$citizen = array_column((new \OCA\Decidiq\Portal\PortalActions())->citizenActions(), 'id');
		foreach ([self::CITIZEN_SUBJECT, array_merge(self::CITIZEN_SUBJECT, ['provider' => 'digid'])] as $subject) {
			$ids = array_column($this->provider->getContribution($subject)['actions'], 'id');
			self::assertSame(expected: $citizen, actual: $ids);
			self::assertNotContains(needle: 'answerWrittenRound', haystack: $ids);
		}
	}//end testAnyOtherSessionGetsOnlyTheCitizenActions()

	/**
	 * REQ-AIL-006-S2: no portal collection of agenda items reads their links.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agenda-item-links/spec.md#requirement-req-ail-006-links-never-reach-the-public
	 */
	public function testNoAgendaItemCollectionReadsLinks(): void {
		$agendaItemCollections = array_filter(
			$this->collectionsById(),
			static fn (array $collection): bool => ($collection['schema'] ?? null) === 'agenda-item'
		);

		self::assertNotSame(expected: [], actual: $agendaItemCollections);
		foreach ($agendaItemCollections as $id => $collection) {
			self::assertIsArray(actual: ($collection['fields'] ?? null), message: "{$id} must list its fields");
			self::assertNotContains(needle: 'links', haystack: $collection['fields'], message: "{$id} must not read links");
		}

	}//end testNoAgendaItemCollectionReadsLinks()
}//end class
