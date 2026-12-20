<?php

/**
 * Decidiq Public REST API Controller
 *
 * Thin pass-through over OpenRegister ObjectService that exposes
 * governance entities at `/api/v1/{resource}` per the Dutch
 * REST-API Design Rules (REQ-API-001, REQ-API-002, REQ-API-003).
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
 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-1
 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Controller;

use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Public REST API for Decidiq governance entities.
 *
 * Authentication is delegated to Nextcloud session tokens and (when present)
 * the built-in `oauth2` app. Scope enforcement is read against the per-schema
 * OAuthScope register entries declared by `lib/Settings/decidesk_register.json`
 * — Decidiq does not implement custom token validation (REQ-OAUTH-002).
 *
 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-1
 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-2
 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-9
 */
class ApiController extends CorsJsonController {
	use HttpStatuses;

	/**
	 * Map of public REST resource slug → register schema slug.
	 *
	 * @var array<string, string>
	 */
	private const RESOURCE_MAP = [
		'governance-bodies' => 'governance-body',
		'persons' => 'participant',
		'memberships' => 'participant',
		'meetings' => 'meeting',
		'motions' => 'decision',
		'voting-rounds' => 'voting-round',
		'votes' => 'vote',
		'agenda-items' => 'agenda-item',
		'minutes' => 'minutes',
		'decisions' => 'decision',
		'action-items' => 'action-item',
		'amendments' => 'decision',
	];

	/**
	 * REST resource slugs sourced from the unified `decision` schema (ADR-005).
	 *
	 * `motion` and `amendment` are no longer schemas — they are `decisionType`
	 * discriminator values on `Decision`. The slug alone can no longer select
	 * the resource, so these entries carry the discriminator the list must
	 * filter on and the detail lookup must verify. `decisions` is deliberately
	 * absent: it is the whole supertype and is not narrowed by a type.
	 *
	 * @var array<string, string>
	 */
	private const RESOURCE_DECISION_TYPES = [
		'motions' => 'motion',
		'amendments' => 'amendment',
	];

	/**
	 * Per resource: the query parameters it filters on (REQ-API-002), mapped
	 * to the schema property they narrow.
	 *
	 * An allowlist: any other query parameter is ignored, so a caller can
	 * never widen or replace the register, schema or decisionType narrowing.
	 * A property listed in RANGE_FILTERS takes `[gte]` / `[lte]` bounds; every
	 * other one takes one plain value.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const RESOURCE_FILTERS = [
		'governance-bodies' => ['domain' => 'domain', 'bodyType' => 'bodyType'],
		'persons' => ['email' => 'email'],
		'memberships' => ['role' => 'role', 'party' => 'party'],
		'meetings' => ['lifecycle' => 'lifecycle', 'meetingType' => 'meetingType', 'scheduledDate' => 'scheduledDate'],
		'motions' => ['lifecycle' => 'lifecycle', 'motionType' => 'motionType'],
		'voting-rounds' => ['result' => 'result'],
		'votes' => ['votingRoundId' => 'votingRound'],
		'agenda-items' => ['itemType' => 'itemType'],
		'minutes' => ['lifecycle' => 'lifecycle'],
	];

	/**
	 * Filter parameters that take a date range instead of a single value.
	 *
	 * @var array<int, string>
	 */
	private const RANGE_FILTERS = ['scheduledDate'];

	/**
	 * REST resource slugs this API accepts WRITES for.
	 *
	 * An allowlist rather than a denylist: a new entry in `RESOURCE_MAP` is
	 * readable by default and writable only by a deliberate addition here.
	 *
	 * @var array<int, string>
	 */
	private const RESOURCE_WRITABLE = [
		'governance-bodies',
	];

	/**
	 * Map of public REST resource slug → required OAuth scope.
	 *
	 * ⚠️ DECORATIVE. This constant is referenced by no method in this class, so
	 * no request has ever been checked against it. It reads as an access
	 * control and is not one. Do not add an entry here believing it will gate
	 * anything, and do not cite it in a spec as the guard on a route — the
	 * write path below delegates authorization to OpenRegister's RBAC for
	 * exactly this reason.
	 *
	 * @var array<string, string>
	 */
	private const SCOPE_MAP = [
		'governance-bodies' => 'governance-bodies:read',
		'persons' => 'governance-bodies:read',
		'memberships' => 'governance-bodies:read',
		'meetings' => 'meetings:read',
		'agenda-items' => 'meetings:read',
		'minutes' => 'meetings:read',
		'decisions' => 'meetings:read',
		'action-items' => 'meetings:read',
		'motions' => 'motions:read',
		'amendments' => 'motions:read',
		'voting-rounds' => 'votes:read',
		'votes' => 'votes:read',
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request object
	 * @param IUserSession $userSession The user session
	 * @param IConfig $config The Nextcloud config service
	 * @param ContainerInterface $container The DI container (for ObjectService lookup)
	 * @param LoggerInterface $logger PSR-3 logger
	 * @param IAppConfig|null $baseUrlConfig The app config holding the admin base URL override
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		IConfig $config,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		?IAppConfig $baseUrlConfig=null,
	) {
		parent::__construct(request: $request, config: $config, baseUrlConfig: $baseUrlConfig);

	}//end __construct()

	/**
	 * List entities for a public REST resource.
	 *
	 * @param string $resource The REST resource slug (e.g. `meetings`)
	 *
	 * @return JSONResponse Paginated list envelope or error
	 *
	 * @no-admin-idor-exempt Scoped in OpenRegister: ObjectService::findAll() runs as the session user with RBAC and
	 *   multitenancy on (defaults _rbac=true, _multitenancy=true), so the list holds only objects that user may read.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-2
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(string $resource): JSONResponse {
		$schema = self::RESOURCE_MAP[$resource] ?? null;
		if ($schema === null) {
			return $this->errorResponse(message: 'Unknown resource', status: self::STATUS_NOT_FOUND);
		}

		if ($this->userSession->getUser() === null) {
			return $this->errorResponse(message: 'Unauthorized', status: self::STATUS_UNAUTHORIZED);
		}

		$page = (int)$this->request->getParam(key: '_page', default: 1);
		$limit = (int)$this->request->getParam(key: '_limit', default: 25);
		if ($this->validPage(page: $page, limit: $limit) === false) {
			return $this->errorResponse(message: 'Invalid pagination parameters', status: self::STATUS_BAD_REQUEST);
		}

		$fieldFilters = $this->requestedFilters(resource: $resource);
		if (is_string($fieldFilters) === true) {
			return $this->errorResponse(
				message: "Invalid value for parameter '".$fieldFilters."'",
				status: self::STATUS_BAD_REQUEST
			);
		}

		try {
			$list = $this->fetchPage(
				resource: $resource,
				schema: $schema,
				paging: ['filters' => $fieldFilters, 'page' => $page, 'limit' => $limit]
			);
		} catch (Throwable $e) {
			$this->logger->error(message: 'ApiController index failed', context: ['resource' => $resource, 'exception' => $e]);
			return $this->errorResponse(message: 'Internal server error', status: self::STATUS_INTERNAL_SERVER_ERROR);
		}

		$response = new JSONResponse(
			[
				'total' => $list['total'],
				'page' => $page,
				'pages' => $list['pages'],
				'results' => ($list['results'] ?? []),
			]
		);
		$this->applyCorsHeaders(response: $response);

		return $response;
	}//end index()

	/**
	 * Read one page of a resource's objects and count them.
	 *
	 * ObjectService::findAll() takes a single $config array. The previous
	 * named-argument form (register:/schema:/params:) threw "Unknown named
	 * parameter", and `params:` was never a real key at all, so every list
	 * request returned a 500. Register/schema are read from inside `filters`;
	 * limit/offset are top-level config keys.
	 *
	 * @param string                                                         $resource The resource name.
	 * @param string                                                         $schema   The schema it maps to.
	 * @param array{filters: array<string, mixed>, page: int, limit: int} $paging   Field filters and the page asked for.
	 *
	 * @return array{results: mixed, total: int, pages: int} The page of results, the count and the page count.
	 */
	private function fetchPage(string $resource, string $schema, array $paging): array {
		$objectService = (new ApiObjects(container: $this->container))->objectService();
		$results       = $objectService->findAll(
			[
				'filters' => array_merge($paging['filters'], $this->listFilters(resource: $resource, schema: $schema)),
				'limit' => $paging['limit'],
				'offset' => (((int)$paging['page'] - 1) * (int)$paging['limit']),
			]
		);
		$total = $this->countOf(results: $results);
		$limit = max(1, (int)$paging['limit']);

		return [
			'results' => $results,
			'total' => $total,
			'pages' => intdiv(($total + $limit - 1), $limit),
		];

	}//end fetchPage()

	/**
	 * Whether the page and page size are in range: page from 1, limit 1 to 100.
	 *
	 * @param int $page  The requested page.
	 * @param int $limit The requested page size.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-2
	 */
	private function validPage(int $page, int $limit): bool {
		return $limit <= 100 && $limit >= 1 && $page >= 1;
	}//end validPage()

	/**
	 * The property filters the request asks for, or the name of the first
	 * parameter whose value is malformed.
	 *
	 * A plain filter takes one non-empty string. A range filter takes an
	 * array of `gte` and/or `lte` bounds, each a date (YYYY-MM-DD) or an
	 * ISO 8601 date-time; any other shape is malformed.
	 *
	 * @param string $resource The API resource.
	 *
	 * @return array<string, mixed>|string The filters, or the bad parameter's name.
	 *
	 * @spec openspec/specs/p4-integration/spec.md#requirement-req-api-002
	 * @spec openspec/specs/p4-integration/spec.md#requirement-req-api-003
	 */
	private function requestedFilters(string $resource): array|string {
		$filters = [];
		foreach ((self::RESOURCE_FILTERS[$resource] ?? []) as $param => $property) {
			$value = $this->request->getParam(key: $param);
			if ($value === null) {
				continue;
			}

			if (in_array($param, self::RANGE_FILTERS, true) === true) {
				$range = $this->dateRange(value: $value);
				if ($range === null) {
					return $param;
				}

				$filters[$property] = $range;
				continue;
			}

			if (is_string($value) === false || trim($value) === '') {
				return $param;
			}

			$filters[$property] = $value;
		}//end foreach

		return $filters;
	}//end requestedFilters()

	/**
	 * A validated `[gte]` / `[lte]` date range, or null when malformed.
	 *
	 * @param mixed $value The raw query value (PHP parses `x[gte]=` into an array).
	 *
	 * @return array<string, string>|null
	 *
	 * @spec openspec/specs/p4-integration/spec.md#requirement-req-api-002
	 */
	private function dateRange(mixed $value): ?array {
		if (is_array($value) === false || $value === []) {
			return null;
		}

		$range = [];
		foreach ($value as $operator => $bound) {
			if (in_array($operator, ['gte', 'lte'], true) === false || $this->isDateBound(bound: $bound) === false) {
				return null;
			}

			$range[$operator] = $this->boundOf(operator: $operator, bound: $bound);
		}

		return $range;
	}//end dateRange()

	/**
	 * A date-only upper bound includes that whole day: a meeting at 19:30 on
	 * the 30th is "within June" (spec: Date range filter).
	 *
	 * @param string $operator The range operator, gte or lte.
	 * @param string $bound    The validated date bound.
	 *
	 * @return string The bound to filter on.
	 */
	private function boundOf(string $operator, string $bound): string {
		if ($operator === 'lte' && strlen($bound) === 10) {
			return $bound.'T23:59:59';
		}

		return $bound;

	}//end boundOf()

	/**
	 * Whether a raw range bound is a well-formed ISO date or date-time on a real calendar day.
	 *
	 * @param mixed $bound The raw bound.
	 *
	 * @return bool
	 */
	private function isDateBound(mixed $bound): bool {
		if (is_string($bound) === false
			|| preg_match('/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?)?$/', $bound) !== 1
		) {
			return false;
		}

		return checkdate((int)substr($bound, 5, 2), (int)substr($bound, 8, 2), (int)substr($bound, 0, 4));
	}//end isDateBound()

	/**
	 * The list filters for a resource.
	 *
	 * ADR-005: /motions and /amendments are decisions narrowed by the
	 * decisionType discriminator, not by their own (retired) schema.
	 *
	 * @param string $resource The API resource.
	 * @param string $schema   Its schema.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-2
	 */
	private function listFilters(string $resource, string $schema): array {
		$filters = [
			'register' => 'decidiq',
			'schema' => $schema,
		];
		$decisionType = (self::RESOURCE_DECISION_TYPES[$resource] ?? null);
		if ($decisionType !== null) {
			$filters['decisionType'] = $decisionType;
		}

		return $filters;
	}//end listFilters()

	/**
	 * The number of results, 0 when findAll() did not answer a list.
	 *
	 * @param mixed $results What findAll() returned.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-2
	 */
	private function countOf(mixed $results): int {
		if (is_array($results) === true) {
			return count($results);
		}

		return 0;
	}//end countOf()

	/**
	 * The object when it has the decision type the resource stands for, otherwise null.
	 *
	 * @param string                    $resource The REST resource slug.
	 * @param array<string, mixed>|null $object   The serialized object, or null.
	 *
	 * @return array<string, mixed>|null
	 */
	private function ofResourceType(string $resource, ?array $object): ?array {
		$decisionType = (self::RESOURCE_DECISION_TYPES[$resource] ?? null);
		if ($object !== null && $decisionType !== null && ($object['decisionType'] ?? null) !== $decisionType) {
			return null;
		}

		return $object;
	}//end ofResourceType()

	/**
	 * Retrieve a single entity by id.
	 *
	 * @param string $resource The REST resource slug
	 * @param string $id The entity UUID
	 *
	 * @return JSONResponse The serialized entity or error
	 *
	 * @no-admin-idor-exempt Scoped in OpenRegister: ApiObjects::find() calls ObjectService::find() as the session
	 *   user with RBAC on (default _rbac=true); an object the user may not read is refused there.
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-2
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function show(string $resource, string $id): JSONResponse {
		$schema = self::RESOURCE_MAP[$resource] ?? null;
		if ($schema === null) {
			return $this->errorResponse(message: 'Unknown resource', status: self::STATUS_NOT_FOUND);
		}

		if ($this->userSession->getUser() === null) {
			return $this->errorResponse(message: 'Unauthorized', status: self::STATUS_UNAUTHORIZED);
		}

		try {
			$object = (new ApiObjects(container: $this->container))->find(id: $id, schema: $schema);

			// ADR-005: /motions/{id} and /amendments/{id} resolve through the
			// unified decision schema, so the id alone no longer proves the
			// resource type — a decision of the wrong type is Not Found here,
			// exactly as it was when each type had its own schema.
			$object = $this->ofResourceType(resource: $resource, object: $object);
		} catch (Throwable $e) {
			$this->logger->error(message: 'ApiController show failed', context: ['resource' => $resource, 'id' => $id, 'exception' => $e]);
			return $this->errorResponse(message: 'Internal server error', status: self::STATUS_INTERNAL_SERVER_ERROR);
		}//end try

		if ($object === null) {
			return $this->errorResponse(message: 'Not found', status: self::STATUS_NOT_FOUND);
		}

		$response = new JSONResponse($object);
		$this->applyCorsHeaders(response: $response);

		return $response;
	}//end show()

	/**
	 * Create or update a governance body.
	 *
	 * THE ONLY WRITABLE RESOURCE HERE, deliberately. Another app needs a
	 * supported way to place a governance body in decidiq — an objection
	 * advisory committee is a governance body, and the alternative is a second
	 * committee schema in the consuming app, or that app reaching into this
	 * register directly, which ADR-022 and ADR-066 both forbid. Nothing else
	 * becomes writable: `RESOURCE_WRITABLE` is checked before `RESOURCE_MAP`.
	 *
	 * AUTHORIZATION IS OPENREGISTER'S. The write goes through `ObjectService`
	 * as the acting user, so it is subject to the same RBAC that governs the
	 * register's own UI. This is not the design that looks obvious from reading
	 * this class: `SCOPE_MAP` above reads like a scope control and enforces
	 * NOTHING — it is declared and referenced by no method, so no request has
	 * ever been checked against it. Guarding this path with a
	 * `governance-bodies:write` scope would have named a gate that does not
	 * exist. The posture otherwise matches `integration#createDecision`, the
	 * cross-app write that already exists: authenticated, no admin gate.
	 *
	 * @param string $resource The REST resource slug; only `governance-bodies`.
	 *
	 * @return JSONResponse The stored entity, or an error.
	 *
	 * @no-admin-idor-exempt Scoped in OpenRegister: write() saves through ObjectService::saveObject() as the session
	 *   user, whose RBAC refusal (NotAuthorizedException) is answered 403.
	 *
	 * @spec openspec/changes/archive/2026-11-24-objection-advisory-committee/specs/objection-advisory-committee/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function create(string $resource): JSONResponse {
		return $this->write(resource: $resource, id: null);
	}//end create()

	/**
	 * Update a governance body.
	 *
	 * A SEPARATE METHOD from create() only because a route `name` is the route
	 * IDENTIFIER: two entries sharing one name collide, and the collision does
	 * not surface as a duplicate-route warning — it throws while the table is
	 * built, taking down EVERY route in the app. Measured on the running
	 * instance: the whole /api/v1 surface answered 500, including endpoints this
	 * change never touched.
	 *
	 * PUT REPLACES, it does not patch. The body must carry every required
	 * property or OpenRegister rejects it — measured: a body of
	 * `{name, active}` comes back 400 naming `bodyType` and `domain` as
	 * missing. That is the safe direction (a partial update is refused rather
	 * than silently blanking fields), but a caller expecting PATCH semantics
	 * will meet it, so it is stated here rather than discovered.
	 *
	 * @param string $resource The REST resource slug; only `governance-bodies`.
	 * @param string $id The entity UUID to update.
	 *
	 * @return JSONResponse The stored entity, or an error.
	 *
	 * @no-admin-idor-exempt Scoped in OpenRegister: write() saves through ObjectService::saveObject() as the session
	 *   user, whose RBAC refusal (NotAuthorizedException) is answered 403.
	 *
	 * @spec openspec/changes/archive/2026-11-24-objection-advisory-committee/specs/objection-advisory-committee/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function update(string $resource, string $id): JSONResponse {
		return $this->write(resource: $resource, id: $id);
	}//end update()

	/**
	 * Shared create/update implementation.
	 *
	 * @param string $resource The REST resource slug.
	 * @param string|null $id The entity UUID when updating, or null to create.
	 *
	 * @return JSONResponse The stored entity, or an error.
	 */
	private function write(string $resource, ?string $id): JSONResponse {
		$refusal = $this->writeRefusal(resource: $resource);
		if ($refusal !== null) {
			return $refusal;
		}

		$body = $this->request->getParams();
		unset($body['resource'], $body['id'], $body['_route']);
		if ($body === []) {
			return $this->errorResponse(message: 'Empty body', status: self::STATUS_BAD_REQUEST);
		}

		$outcome = $this->saveBody(write: ['resource' => $resource, 'id' => $id, 'body' => $body]);
		if ($outcome instanceof JSONResponse) {
			return $outcome;
		}

		return $this->writeResponse(outcome: $outcome, id: $id);
	}//end write()

	/**
	 * Why a write may not go ahead: an unknown resource (404) or no signed-in user (401); null when it may.
	 *
	 * @param string $resource The REST resource slug.
	 *
	 * @return JSONResponse|null The refusal.
	 */
	private function writeRefusal(string $resource): ?JSONResponse {
		if (in_array($resource, self::RESOURCE_WRITABLE, true) === false) {
			return $this->errorResponse(message: 'Unknown resource', status: self::STATUS_NOT_FOUND);
		}

		if ($this->userSession->getUser() === null) {
			return $this->errorResponse(message: 'Unauthorized', status: self::STATUS_UNAUTHORIZED);
		}

		return null;
	}//end writeRefusal()

	/**
	 * Save the body as the resource's schema; a failed save answers 400 (logged).
	 *
	 * @param array{resource: string, id: string|null, body: array<string, mixed>} $write The resource, the id when updating, and the body.
	 *
	 * @return array<string, mixed>|JSONResponse The save outcome, or the error response.
	 */
	private function saveBody(array $write): array|JSONResponse {
		// No `?? null` guard here, deliberately: RESOURCE_WRITABLE is a subset of
		// RESOURCE_MAP, so writeRefusal() has already proved this key exists.
		// A defensive null branch would be unreachable, and phpstan says so.
		// The containment is an INVARIANT, not a hope — ApiControllerWriteTest
		// asserts it, so adding a writable slug without a schema mapping fails a
		// test rather than 500ing a request.
		$schema = self::RESOURCE_MAP[$write['resource']];
		try {
			return (new ApiObjects(container: $this->container))->save(body: $write['body'], schema: $schema, id: $write['id']);
		} catch (Throwable $e) {
			// A schema-validation rejection and an infrastructure failure arrive
			// the same way here, so the message says which fields were rejected
			// rather than claiming the server broke.
			$this->logger->error(
				message: 'ApiController write failed',
				context: ['resource' => $write['resource'], 'id' => $write['id'], 'exception' => $e]
			);
			return $this->errorResponse(message: $e->getMessage(), status: self::STATUS_BAD_REQUEST);
		}//end try
	}//end saveBody()

	/**
	 * The answer to a save: 403 when it was refused, else the stored entity (201 created, 200 updated).
	 *
	 * @param array<string, mixed> $outcome The save outcome.
	 * @param string|null          $id      The entity UUID when updating, or null when creating.
	 *
	 * @return JSONResponse The response.
	 */
	private function writeResponse(array $outcome, ?string $id): JSONResponse {
		if (isset($outcome['refused']) === true) {
			return $this->errorResponse(message: $outcome['refused'], status: self::STATUS_FORBIDDEN);
		}

		$status = self::STATUS_CREATED;
		if ($id !== null) {
			$status = self::STATUS_OK;
		}

		$response = new JSONResponse(($outcome['stored'] ?? null), $status);
		$this->applyCorsHeaders(response: $response);

		return $response;
	}//end writeResponse()

	/**
	 * CORS preflight handler for `/api/v1/{resource}`.
	 *
	 * Public like OriController's: a browser sends the preflight without
	 * credentials, so a signed-in-only preflight answers 401 and blocks every
	 * cross-origin call. It answers no data, only the CORS headers.
	 *
	 * @param string $resource The REST resource slug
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

		$response = new JSONResponse([], self::STATUS_OK);
		$this->applyCorsHeaders(response: $response);

		return $response;
	}//end preflight()

	/**
	 * CORS preflight handler for `/api/v1/{resource}/{id}`.
	 *
	 * @param string $resource The REST resource slug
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

		$response = new JSONResponse([], self::STATUS_OK);
		$this->applyCorsHeaders(response: $response);

		return $response;
	}//end preflightItem()
}//end class
