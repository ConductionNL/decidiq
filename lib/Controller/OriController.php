<?php

/**
 * Decidiq ORI API 1.4 Controller
 *
 * ORI-compliant JSON-LD endpoints at `/api/ori/v1/{resource}` for council
 * information transparency (REQ-ORI-001..004).
 *
 * @category Controller
 * @package  OCA\Decidiq\Controller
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
 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-11
 */

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCA\Decidiq\Kernel\Contracts\OriPersonPublicationRuleInterface;
use OCA\Decidiq\Kernel\Contracts\OriSerializerInterface;
use OCA\Decidiq\Kernel\Contracts\OriVotePublicationRuleInterface;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IRequest;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * ORI API 1.4 compatibility controller.
 *
 * Serializes Decidiq register objects per the VNG ORI specification. ORI is
 * versioned independently from the general v1 REST API (REQ-ORI-001) so its
 * URL and response envelope live in this dedicated controller.
 *
 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-11
 *
 * @psalm-api Called by Nextcloud's router, so psalm sees no caller of its public methods.
 */
class OriController extends CorsJsonController {
	use HttpStatuses;

	/**
	 * Map of ORI resource slug → register schema slug.
	 *
	 * @var array<string, string>
	 */
	private const RESOURCE_MAP = [
		'organizations' => 'governance-body',
		'persons' => 'person',
		'memberships' => 'membership',
		'events' => 'meeting',
		'agendaitems' => 'agenda-item',
		'motions' => 'decision',
		'amendments' => 'decision',
		'voteevents' => 'voting-round',
		'votes' => 'vote',
		'reports' => 'minutes',
		// Publish-decisions-via-opencatalogi task 5.2 — ORI harvest feed over the
		// derived, immutable PublicationPayload objects produced by the publication
		// flow. This is the harvest-able feed the deferred follow-up specifies: a
		// single ORI surface a national/OAI-PMH harvester can poll to discover all
		// published decisions/agendas/minutes without per-type endpoints. Visibility
		// is gated by the same RBAC published-predicate the payload schema declares
		// (publicationDate <= $now, not depublished).
		'publications' => 'publication-payload',
		// Commitments (followup-public-progress, fol-06) with their progress.
		// Public once publicationDate has passed (the schema's own published
		// predicate); the serializer carries an allow-list of public fields.
		'commitments' => 'governance-commitment',
	];

	/**
	 * ORI resource slugs that are now sourced from the unified `decision`
	 * schema (ADR-005). Maps the resource slug to the `decisionType`
	 * discriminator used to filter decisions down to that ORI resource.
	 *
	 * @var array<string, string>
	 */
	private const DECISION_TYPE_MAP = [
		'motions' => 'motion',
		'amendments' => 'amendment',
	];

	/**
	 * ORI resource slugs that must NOT be filtered by lifecycle.
	 *
	 * Membership and GovernanceBody are public reference data (Popolo
	 * org-relationship and organisation) and carry no lifecycle field. Adding a
	 * lifecycle=published filter would return zero objects (REQ-ORI-008).
	 *
	 * @var list<string>
	 */
	private const NO_LIFECYCLE_GATE = [
		'memberships',
		'organizations',
	];

	/**
	 * The object access of this request, made on first use.
	 *
	 * @var OriObjects|null
	 */
	private ?OriObjects $objects = null;

	/**
	 * ORI resources whose visibility is OriVotePublicationRule's, not a filter:
	 * `vote` and `voting-round` carry no lifecycle, so the published-lifecycle
	 * gate listed nothing and refused every id (bodies-member-profile-and-voting-record).
	 *
	 * @var list<string>
	 */
	private const RULED_RESOURCES = [
		'votes',
		'voteevents',
		'persons',
	];

	/**
	 * Map of ORI resource slug → ORI/Akoma Ntoso @type label.
	 *
	 * @var array<string, string>
	 */
	private const ORI_TYPE_MAP = [
		'organizations' => 'Organization',
		'persons' => 'Person',
		'memberships' => 'Membership',
		'events' => 'Event',
		'agendaitems' => 'AgendaItem',
		'motions' => 'Motion',
		'amendments' => 'Amendment',
		'voteevents' => 'VoteEvent',
		'votes' => 'Vote',
		'reports' => 'Report',
		// The publication-payload feed self-declares its ORI @type per item via the
		// payload's own `oriType` (Besluit / Vergadering / Verslag); this envelope
		// label describes the harvest collection.
		'publications' => 'Publication',
		'commitments' => OriSerializerInterface::COMMITMENT_TYPE,
	];

	/**
	 * ORI JSON-LD context URL.
	 */
	private const ORI_CONTEXT = OriSerializerInterface::ORI_CONTEXT;

	/**
	 * The ORI resource slug backed by derived PublicationPayload objects.
	 */
	private const PUBLICATIONS = OriSerializerInterface::PUBLICATIONS_RESOURCE;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request object
	 * @param IConfig $config The Nextcloud config service
	 * @param ContainerInterface $container The DI container
	 * @param LoggerInterface $logger PSR-3 logger
	 * @param OriSerializerInterface $serializer The ORI JSON-LD serializer
	 * @param OriVotePublicationRuleInterface $voteRule The publication rule for votes and vote events
	 * @param OriPersonPublicationRuleInterface $personRule The publication rule for persons
	 * @param IAppConfig|null $baseUrlConfig The app config holding the admin base URL override
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		IConfig $config,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly OriSerializerInterface $serializer,
		private readonly OriVotePublicationRuleInterface $voteRule,
		private readonly OriPersonPublicationRuleInterface $personRule,
		?IAppConfig $baseUrlConfig=null,
	) {
		parent::__construct(request: $request, config: $config, baseUrlConfig: $baseUrlConfig);

	}//end __construct()

	/**
	 * List ORI resources.
	 *
	 * ORI (Open Raads Informatie) is an OPEN DATA API by design: the ids are
	 * published resource identifiers, not credentials, and enumerating council
	 * decisions is the intended use rather than an attack. So these endpoints
	 * get a volume ceiling and deliberately NO #[BruteForceProtection] --
	 * there is no secret to guess, and a brute-force counter here would
	 * throttle exactly the consumers the standard exists to serve.
	 * See ADR-082 for the distinction.
	 *
	 * @param string $resource The ORI resource slug (e.g. `events`)
	 *
	 * @return JSONResponse JSON-LD list envelope or error
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-11
	 * @spec openspec/specs/public-publication/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function index(string $resource): JSONResponse {
		$schema = self::RESOURCE_MAP[$resource] ?? null;
		if ($schema === null) {
			return $this->errorResponse(message: 'Unknown resource', status: self::STATUS_NOT_FOUND);
		}

		if (in_array(needle: $resource, haystack: self::RULED_RESOURCES, strict: true) === true) {
			return $this->ruledIndex(resource: $resource);
		}

		try {
			$objects = $this->objects()->objectService()->findAll(
				[
					'limit' => 100,
					'filters' => $this->buildFilters(resource: $resource, schema: $schema),
				]
			);
			$objects = $this->objects()->meetingRule()->visibleObjects(resource: $resource, objects: ($objects ?? []));
		} catch (Throwable $e) {
			$this->logger->error(message: 'OriController index failed', context: ['resource' => $resource, 'exception' => $e]);
			return $this->errorResponse(message: 'Internal server error', status: self::STATUS_INTERNAL_SERVER_ERROR);
		}//end try

		$type = self::ORI_TYPE_MAP[$resource];
		$items = $this->serializer->serializeCollection(resource: $resource, type: $type, objects: $objects);

		return $this->collectionResponse(type: $type, items: $items);

	}//end index()

	/**
	 * Build the OpenRegister findAll() filter set for an ORI resource.
	 *
	 * #316: Only return published objects on public ORI endpoints — draft/closed/
	 * unpublished objects must not be visible to anonymous callers.
	 * ADR-005: motions/amendments are now `decision` objects discriminated by
	 * `decisionType`; decisions gate public visibility via `isPublished=public`
	 * (not the meeting `lifecycle=published` state used by other resources).
	 * OpenRegister resolves the register/schema context from INSIDE the `filters`
	 * array (ObjectService::prepareFindAllConfig) and takes a single config array
	 * — not named register:/schema:/params: arguments (the latter raised
	 * "Unknown named parameter $register").
	 *
	 * @param string $resource The ORI resource slug
	 * @param string $schema The resolved register schema slug
	 *
	 * @return array<string, mixed> The filter set
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-11
	 * @spec openspec/specs/public-publication/spec.md
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	private function buildFilters(string $resource, string $schema): array {
		$filters = [
			'register' => 'decidiq',
			'schema' => $schema,
		];

		if (in_array(needle: $resource, haystack: OriSerializerInterface::WINDOWED_RESOURCES, strict: true) === true) {
			// Publish-decisions-via-opencatalogi task 5.2 — the PublicationPayload
			// feed has no `lifecycle`/`isPublished` field; its anonymous visibility
			// is governed solely by the RBAC published-predicate the schema declares
			// (public group when publicationDate <= $now). OR enforces that rule for
			// anonymous callers; the serializer additionally filters the window in
			// PHP (defence-in-depth so a misconfigured RBAC rule cannot leak
			// future-dated or depublished payloads through the harvest feed).
			return $filters;
		}

		if ($this->objects()->meetingRule()->judges(resource: $resource) === true) {
			// REQ-ORI-008: a Meeting has no `published` state and an AgendaItem
			// no lifecycle; the meeting rule judges them object by object.
			return $this->objects()->meetingRule()->filters(resource: $resource, filters: $filters);
		}

		$decisionType = self::DECISION_TYPE_MAP[$resource] ?? null;
		if ($decisionType !== null) {
			// ADR-005: motion/amendment ORI resources are decisions gated by
			// `isPublished=public` and discriminated by `decisionType`.
			$filters['isPublished'] = 'public';
			$filters['decisionType'] = $decisionType;

			return $filters;
		}

		if (in_array(needle: $resource, haystack: self::NO_LIFECYCLE_GATE, strict: true) === false) {
			// Membership is public reference data without a lifecycle field (persons
			// go through OriPersonPublicationRule);
			// all other resources require the published lifecycle gate (#316).
			$filters['lifecycle'] = 'published';
		}

		return $filters;
	}//end buildFilters()

	/**
	 * Drop an object whose `decisionType` does not match the ORI resource.
	 *
	 * ADR-005 folded motion and amendment into the one `decision` schema, so
	 * `/motions/{id}` and `/amendments/{id}` resolve through the same schema and
	 * the schema no longer distinguishes them. index() narrows by `decisionType`
	 * (DECISION_TYPE_MAP); the detail endpoint must apply the same discriminator,
	 * or `/amendments/{id}` would serve a motion as an ORI Amendment.
	 *
	 * @param string $resource The ORI resource slug
	 * @param array<string, mixed>|null $object The serialized object, or null
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 *
	 * @return array<string, mixed>|null The object, or null when it is the wrong type
	 */
	private function narrowToDecisionType(string $resource, ?array $object): ?array {
		if ($object === null || isset(self::DECISION_TYPE_MAP[$resource]) === false) {
			return $object;
		}

		return $this->ofDecisionType(object: $object, decisionType: self::DECISION_TYPE_MAP[$resource]);
	}//end narrowToDecisionType()

	/**
	 * The object when it carries the decision type, else null.
	 *
	 * @param array<string, mixed> $object       The serialized object
	 * @param string               $decisionType The decision type the resource serves
	 *
	 * @return array<string, mixed>|null The object, or null when it is another type
	 */
	private function ofDecisionType(array $object, string $decisionType): ?array {
		if (($object['decisionType'] ?? null) !== $decisionType) {
			return null;
		}

		return $object;
	}//end ofDecisionType()

	/**
	 * Drop an object the collection endpoint would never have returned.
	 *
	 * The invariant: show() must never return an object index() would exclude.
	 * index() expresses anonymous visibility as OpenRegister filters in
	 * buildFilters(); this evaluates the same predicate against a fetched
	 * object, so the item endpoint and the collection endpoint cannot drift.
	 *
	 * It replaces isLifecycleBlocked(), which asked the wrong question two ways:
	 *
	 * - It gated `motions`/`amendments` on `lifecycle === 'published'`. Those are
	 *   `decision` objects, whose lifecycle enum has no `published` member, so
	 *   `/motions/{id}` and `/amendments/{id}` answered 404 for every motion,
	 *   public ones included. index() gates decisions on `isPublished=public`.
	 * - It fell open when the object carried no lifecycle/status field at all.
	 *   `vote`, `voting-round`, `agenda-item` and `governance-body` declare no
	 *   such property, so `/votes/{id}`, `/voteevents/{id}`, `/agendaitems/{id}`
	 *   and `/organizations/{id}` served the object to any anonymous caller
	 *   holding a UUID, while index() filters `lifecycle=published` and lists
	 *   nothing for those resources. Individual ballots were readable one UUID
	 *   at a time.
	 *
	 * Nothing downstream refuses either: the register-level authorization block
	 * grants `read` to `public`, and none of those four schemas declares its own.
	 *
	 * An absent gating field means withheld: the check fails closed, matching
	 * what index()'s filter does to an object that cannot satisfy it.
	 * PUBLICATIONS is excluded here and gated by isPayloadLive() in show(),
	 * mirroring buildFilters()'s own early return for that resource.
	 *
	 * @param string $resource The ORI resource slug
	 * @param array<string, mixed>|null $object The serialized object, or null
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return array<string, mixed>|null The object, or null when it is not publicly visible
	 */
	private function narrowToPublicVisibility(string $resource, ?array $object): ?array {
		if ($object === null || $this->isPubliclyVisible(resource: $resource, object: $object) === true) {
			return $object;
		}

		return null;
	}//end narrowToPublicVisibility()

	/**
	 * Whether an anonymous caller may see this object of an ORI resource.
	 *
	 * Publications are gated by isPayloadLive() in show(); memberships and
	 * governance bodies are public reference data; a commitment is public from
	 * its publication date on (its lifecycle is its progress); a decision by
	 * `isPublished`; a meeting or agenda item by the meeting rule (REQ-ORI-008);
	 * everything else by the `published` lifecycle. An absent gating field
	 * means withheld.
	 *
	 * @param string               $resource The ORI resource slug
	 * @param array<string, mixed> $object   The serialized object
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	private function isPubliclyVisible(string $resource, array $object): bool {
		if ($this->isUngated(resource: $resource) === true) {
			return true;
		}

		if ($resource === OriSerializerInterface::COMMITMENTS_RESOURCE) {
			return $this->serializer->isPayloadLive(object: $object);
		}

		if (isset(self::DECISION_TYPE_MAP[$resource]) === true) {
			return ($object['isPublished'] ?? null) === 'public';
		}

		if ($this->objects()->meetingRule()->judges(resource: $resource) === true) {
			return $this->objects()->meetingRule()->shows(resource: $resource, object: $object);
		}

		return ($object['lifecycle'] ?? null) === 'published';
	}//end isPubliclyVisible()

	/**
	 * Whether the resource is served without the lifecycle gate: the publications and the ungated resources.
	 *
	 * @param string $resource The ORI resource slug
	 *
	 * @return bool True when no lifecycle decides its visibility.
	 */
	private function isUngated(string $resource): bool {
		return ($resource === self::PUBLICATIONS || in_array(needle: $resource, haystack: self::NO_LIFECYCLE_GATE, strict: true) === true);
	}//end isUngated()

	/**
	 * The object access of this request, with the meeting and agenda-item rule.
	 *
	 * @return OriObjects
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	private function objects(): OriObjects {
		if ($this->objects === null) {
			$this->objects = new OriObjects(container: $this->container);
		}

		return $this->objects;
	}//end objects()

	/**
	 * Retrieve a single ORI resource by id.
	 *
	 * @param string $resource The ORI resource slug
	 * @param string $id The entity UUID
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-11
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return JSONResponse The JSON-LD entity or error
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	public function show(string $resource, string $id): JSONResponse {
		if (isset(self::RESOURCE_MAP[$resource]) === false) {
			return $this->errorResponse(message: 'Unknown resource', status: self::STATUS_NOT_FOUND);
		}

		if (in_array(needle: $resource, haystack: self::RULED_RESOURCES, strict: true) === true) {
			return $this->ruledShow(resource: $resource, id: $id);
		}

		try {
			$object = $this->visibleObject(resource: $resource, id: $id);
		} catch (Throwable $e) {
			$this->logger->error(message: 'OriController show failed', context: ['resource' => $resource, 'id' => $id, 'exception' => $e]);
			return $this->errorResponse(message: 'Internal server error', status: self::STATUS_INTERNAL_SERVER_ERROR);
		}//end try

		if ($object === null) {
			return $this->errorResponse(message: 'Not found', status: self::STATUS_NOT_FOUND);
		}

		return $this->objectResponse(resource: $resource, object: $object);
	}//end show()

	/**
	 * The object of the resource with this id, or null when it is missing, of
	 * another decision type, or not visible to an anonymous caller.
	 *
	 * @param string $resource The ORI resource slug
	 * @param string $id       The entity UUID
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	private function visibleObject(string $resource, string $id): ?array {
		$object = $this->objects()->find(id: $id, schema: self::RESOURCE_MAP[$resource]);
		$object = $this->narrowToDecisionType(resource: $resource, object: $object);

		return $this->narrowToPublicVisibility(resource: $resource, object: $object);
	}//end visibleObject()

	/**
	 * The JSON-LD answer for one visible object of the resource.
	 *
	 * @param string               $resource The ORI resource slug
	 * @param array<string, mixed> $object   The serialized, visible object
	 *
	 * @return JSONResponse
	 */
	private function objectResponse(string $resource, array $object): JSONResponse {
		$type = self::ORI_TYPE_MAP[$resource];

		if ($resource === self::PUBLICATIONS) {
			return $this->publicationResponse(object: $object, type: $type);
		}

		// #316's visibility gate is applied by narrowToPublicVisibility() above,
		// alongside the decisionType discriminator, so a withheld object and a
		// wrong-type object leave through the same 404 and the endpoint never
		// confirms that an unpublished object exists.
		return $this->jsonLdResponse(payload: $this->serializer->serialize(type: $type, object: $object));
	}//end objectResponse()

	/**
	 * The JSON-LD answer for one publication payload, 404 while it is not live.
	 *
	 * @param array<string, mixed> $object The serialized payload
	 * @param string               $type   The ORI type to serialize it as
	 *
	 * @return JSONResponse
	 */
	private function publicationResponse(array $object, string $type): JSONResponse {
		// PublicationPayload visibility is the RBAC published-predicate window
		// (publicationDate <= $now, not depublished). A future-dated or
		// depublished payload is not-found for anonymous callers — return 404
		// (not 403) so the endpoint never confirms an unpublished payload exists.
		if ($this->serializer->isPayloadLive(object: $object) === false) {
			return $this->errorResponse(message: 'Not found', status: self::STATUS_NOT_FOUND);
		}

		return $this->jsonLdResponse(
			payload: $this->serializer->serializePayload(object: $object, fallbackType: $type)
		);
	}//end publicationResponse()

	/**
	 * List votes or vote events through the publication rule.
	 *
	 * `votes` accepts `?voter={personId}`.
	 *
	 * @param string $resource `votes` or `voteevents`
	 *
	 * @return JSONResponse JSON-LD list envelope or error
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-mpr-006-the-public-ori-api-returns-public-votes-with-their-voter
	 */
	private function ruledIndex(string $resource): JSONResponse {
		$type = self::ORI_TYPE_MAP[$resource];
		try {
			$rows = $this->ruledRows(resource: $resource);
		} catch (Throwable $e) {
			$this->logger->error(message: 'OriController index failed', context: ['resource' => $resource, 'exception' => $e]);
			return $this->errorResponse(message: 'Internal server error', status: self::STATUS_INTERNAL_SERVER_ERROR);
		}

		$items = [];
		foreach ($rows as $row) {
			$items[] = $this->serializer->serializeAllowed(type: $type, fields: $row);
		}

		return $this->collectionResponse(type: $type, items: $items);
	}//end ruledIndex()

	/**
	 * The rows a ruled collection publishes.
	 *
	 * @param string $resource `votes`, `voteevents` or `persons`
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-007-the-public-ori-api-names-public-role-holders-only
	 */
	private function ruledRows(string $resource): array {
		if ($resource === 'persons') {
			return $this->personRule->persons();
		}

		if ($resource === 'voteevents') {
			return $this->voteRule->voteEvents();
		}

		$voter = $this->request->getParam('voter');
		if (is_string($voter) === false) {
			$voter = null;
		}

		return $this->voteRule->votes(voter: $voter);
	}//end ruledRows()

	/**
	 * One vote or vote event through the publication rule; anything the rule
	 * withholds is not found, so the endpoint never confirms it exists.
	 *
	 * @param string $resource `votes` or `voteevents`
	 * @param string $id       The object id
	 *
	 * @return JSONResponse The JSON-LD entity or error
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-mpr-006-the-public-ori-api-returns-public-votes-with-their-voter
	 */
	private function ruledShow(string $resource, string $id): JSONResponse {
		try {
			$row = $this->objects()->ruledRow(
				lookup: fn (): ?array => match ($resource) {
					'votes' => $this->voteRule->vote(voteId: $id),
					'persons' => $this->personRule->person(personId: $id),
					default => $this->voteRule->voteEvent(roundId: $id),
				}
			);
		} catch (Throwable $e) {
			$this->logger->error(message: 'OriController show failed', context: ['resource' => $resource, 'id' => $id, 'exception' => $e]);
			return $this->errorResponse(message: 'Internal server error', status: self::STATUS_INTERNAL_SERVER_ERROR);
		}

		if ($row === null) {
			return $this->errorResponse(message: 'Not found', status: self::STATUS_NOT_FOUND);
		}

		return $this->jsonLdResponse(payload: $this->serializer->serializeAllowed(type: self::ORI_TYPE_MAP[$resource], fields: $row));
	}//end ruledShow()

	/**
	 * Wrap a payload in a CORS-decorated JSON-LD response.
	 *
	 * @param array<string, mixed> $payload The JSON-LD body
	 *
	 * @return JSONResponse The decorated response
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-11
	 */
	private function jsonLdResponse(array $payload): JSONResponse {
		$response = new JSONResponse($payload);
		$response->addHeader(name: 'Content-Type', value: 'application/ld+json');
		$this->applyCorsHeaders(response: $response);

		return $response;
	}//end jsonLdResponse()

	/**
	 * Wrap serialized items in the JSON-LD collection envelope.
	 *
	 * @param string $type The ORI @type of the collection
	 * @param array<int, array<string, mixed>> $items The serialized items
	 *
	 * @return JSONResponse The decorated response
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-11
	 */
	private function collectionResponse(string $type, array $items): JSONResponse {
		return $this->jsonLdResponse(
			payload: [
				'@context' => self::ORI_CONTEXT,
				'@type' => $type,
				'count' => count($items),
				'items' => $items,
			]
		);
	}//end collectionResponse()

	/**
	 * CORS preflight handler for the list endpoint.
	 *
	 * @param string $resource The ORI resource slug
	 *
	 * @return JSONResponse HTTP 200 with Access-Control-* headers
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-1.4
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 240, period: 60)]
	public function preflight(string $resource): JSONResponse {
		unset($resource);

		return $this->preflightResponse();
	}//end preflight()

	/**
	 * CORS preflight handler for the item endpoint.
	 *
	 * The browser sends one preflight before each cross-origin call, so the
	 * AnonRateLimit ceiling is deliberately looser than on the data endpoints
	 * it precedes.
	 *
	 * @param string $resource The ORI resource slug
	 * @param string $id The entity UUID
	 *
	 * @return JSONResponse HTTP 200 with Access-Control-* headers
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-1.4
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 240, period: 60)]
	public function preflightItem(string $resource, string $id): JSONResponse {
		unset($resource, $id);

		return $this->preflightResponse();
	}//end preflightItem()
}//end class
