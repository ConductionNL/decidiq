<?php

/**
 * One route for an unversioned API path and its `/api/v1/` alias.
 *
 * @category  Middleware
 * @package   OCA\Decidiq\Middleware\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * @spec openspec/specs/api-contract/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Middleware\Support;

/**
 * Folds and unfolds a routes.php declaration that ApiPathAliases versions.
 *
 * @spec openspec/specs/api-contract/spec.md
 */
final class ApiRouteFolding {

	/**
	 * What the version variable of a folded route matches: nothing or `/v1`.
	 *
	 * @var string
	 */
	private const VERSION_REQUIREMENT = '(?:/v1)?';

	/**
	 * Overlap analysis between routes.
	 *
	 * @var ApiRouteOverlap
	 */
	private readonly ApiRouteOverlap $overlap;

	/**
	 * Construct the folding over an alias policy.
	 *
	 * @param ApiPathAliases $aliases Which routes get an alias, and what it is.
	 */
	public function __construct(
		private readonly ApiPathAliases $aliases,
	) {
		$this->overlap = new ApiRouteOverlap();
	}//end __construct()

	/**
	 * The same declaration as withVersionedAliases(), with fewer routes.
	 *
	 * Nextcloud unserializes the compiled route table of every enabled app on
	 * every request, so each route costs every request. Here an unversioned
	 * route and its `/api/v1/` alias become one route, `/api{action}/<path>`,
	 * whose `action` matches nothing or `/v1`, wherever that answers exactly
	 * the requests the pair answered:
	 *
	 * - a route declared before the last `/api/v1/` route keeps its alias at
	 *   the insertion point, so the declared versioned routes keep answering;
	 * - a route at or after the first route that could match a `/api/v1/`
	 *   path (a placeholder as its first segment, or right after `/api/`, such
	 *   as the SPA catch-all) keeps its alias, placed right before that route;
	 * - every route between them is folded: only routes that cannot match a
	 *   `/api/v1/` path sit between the insertion point and the folded route,
	 *   so its versioned form is answered in the same order as its alias was;
	 * - a route before the insertion point is folded too when no route between
	 *   it and the insertion point, and no alias kept before its own, could
	 *   answer a request its alias answers (see foldsEarly()), so moving its
	 *   versioned form up to the route itself changes no answer.
	 *
	 * Readers that list paths read the declaration through expanded().
	 *
	 * @param array<string,array<array-key,mixed>> $routes The declaration.
	 *
	 * @return array<string,array<array-key,mixed>> The declaration with folded routes and the remaining aliases.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	public function withVersionedPaths(array $routes): array {
		$fold = $this->initialFold(routes: $routes);
		foreach (array_keys($fold['original']) as $index) {
			$this->foldOne(fold: $fold, index: $index);
		}

		$routes['routes'] = self::mergedTable(fold: $fold);
		return $routes;
	}//end withVersionedPaths()

	/**
	 * The folding before any route is placed: the declared keys, the routes in
	 * order, the insertion point and the first version-capturing route.
	 *
	 * @param array<string,array<array-key,mixed>> $routes The declaration.
	 *
	 * @return array<string, mixed> The folding.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	private function initialFold(array $routes): array {
		$original = array_values($routes['routes'] ?? []);
		$insertAt = $this->aliases->insertionPoint(routes: $routes);
		return [
			'declared'  => $this->aliases->declaredKeys(routes: $routes),
			'original'  => $original,
			'insertAt'  => $insertAt,
			'capturing' => $this->firstVersionCapturing(routes: $original, from: $insertAt),
			'early'     => [],
			'late'      => [],
			'table'     => [],
		];
	}//end initialFold()

	/**
	 * Place one route of the declaration: kept as is, folded into its alias,
	 * or kept with its alias queued early or late.
	 *
	 * @param array<string, mixed> $fold  The folding so far (see withVersionedPaths()).
	 * @param int                  $index The route's index in the declaration.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	private function foldOne(array &$fold, int $index): void {
		$route  = $fold['original'][$index];
		$placed = $this->placeIn(fold: $fold, index: $index);
		if ($placed['place'] === 'folded') {
			$fold['table'][] = $this->folded(route: $route);
			return;
		}

		$fold['table'][] = $route;
		if ($placed['place'] === 'early' || $placed['place'] === 'late') {
			$fold[$placed['place']][] = $placed['alias'];
		}
	}//end foldOne()

	/**
	 * Where one route's alias goes (see placeOf()); `kept` when the route has
	 * no alias left to place.
	 *
	 * @param array<string, mixed> $fold  The folding so far.
	 * @param int                  $index The route's index in the declaration.
	 *
	 * @return array{place: string, alias: array<array-key, mixed>} The place and the alias.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	private function placeIn(array $fold, int $index): array {
		$route = $fold['original'][$index];
		$alias = $this->foldableAlias(fold: $fold, route: $route);
		if ($alias === []) {
			return ['place' => 'kept', 'alias' => []];
		}

		$position = [$index, $fold['insertAt'], $fold['capturing']];
		$place    = $this->placeOf(route: $route, alias: $alias, position: $position, context: [$fold['original'], $fold['early']]);
		return ['place' => $place, 'alias' => $alias];
	}//end placeIn()

	/**
	 * The route's versioned alias when it still needs placing; the empty
	 * array when it has none or the declaration already declares it.
	 *
	 * @param array<string, mixed>     $fold  The folding so far.
	 * @param array<array-key, mixed>  $route The route.
	 *
	 * @return array<array-key, mixed> The alias, or the empty array.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	private function foldableAlias(array $fold, array $route): array {
		$alias = $this->aliases->aliasOf(route: $route);
		if ($alias === null || isset($fold['declared'][$this->aliases->key(route: $alias)]) === true) {
			return [];
		}

		return $alias;
	}//end foldableAlias()

	/**
	 * The route table: the routes up to the insertion point, the early aliases,
	 * the routes up to the first version-capturing route, the late aliases, the rest.
	 *
	 * @param array<string, mixed> $fold The finished folding.
	 *
	 * @return list<array<array-key, mixed>> The routes.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	private static function mergedTable(array $fold): array {
		return array_merge(
			array_slice($fold['table'], 0, $fold['insertAt']),
			$fold['early'],
			array_slice($fold['table'], $fold['insertAt'], ($fold['capturing'] - $fold['insertAt'])),
			$fold['late'],
			array_slice($fold['table'], $fold['capturing'])
		);
	}//end mergedTable()

	/**
	 * Where a route's alias goes: early, folded into the route, or late.
	 *
	 * @param array<array-key,mixed>      $route    The route.
	 * @param array<array-key,mixed>      $alias    Its alias.
	 * @param array{0:int,1:int,2:int}    $position Route index, insertion point, first version-capturing index.
	 * @param array<int,mixed>            $context  All routes, aliases kept early so far.
	 *
	 * @return string One of early, folded, late.
	 */
	private function placeOf(array $route, array $alias, array $position, array $context): string {
		[$index, $insertAt, $capturing] = $position;
		[$original, $early]             = $context;
		$between = array_slice($original, ($index + 1), ($insertAt - $index - 1));
		if ($this->aliases->isRenamed(route: $route) === true
			|| ($index < $insertAt && $this->foldsEarly(alias: $alias, after: $between, aliases: $early) === false)
		) {
			return 'early';
		}

		if ($index < $capturing) {
			return 'folded';
		}

		return 'late';
	}//end placeOf()

	/**
	 * Whether a route declared before the insertion point may answer its `/api/v1/` form in place.
	 *
	 * Its alias used to sit at the insertion point, after every route between
	 * the two and after the aliases of the routes before it. Folded, the route
	 * answers the versioned form at its own position, which is the same answer
	 * only when none of those could answer a request the alias answers.
	 *
	 * @param array<array-key,mixed>            $alias   The route's alias.
	 * @param array<int,array<array-key,mixed>> $after   The routes between the route and the insertion point.
	 * @param array<int,array<array-key,mixed>> $aliases The aliases kept at the insertion point so far.
	 *
	 * @return bool True when folding the route changes no answer.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	private function foldsEarly(array $alias, array $after, array $aliases): bool {
		$versioned = array_filter(
			$after,
			fn (array $route): bool => $this->overlap->mayMatchVersioned(route: $route) === true
		);

		return ($this->overlap->overlapsAny(alias: $alias, routes: $versioned) === false
			&& $this->overlap->overlapsAny(alias: $alias, routes: $aliases) === false);
	}//end foldsEarly()

	/**
	 * The declaration withVersionedPaths() folded, as withVersionedAliases() gives it.
	 *
	 * For readers that list paths (tests, documentation): every folded route
	 * is its unversioned route again, and its alias is back at the insertion point.
	 *
	 * @param array<string,array<array-key,mixed>> $routes A declaration from withVersionedPaths().
	 *
	 * @return array<string,array<array-key,mixed>> The declaration with one route per path.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	public function expanded(array $routes): array {
		$aliases = $this->aliasIndex(routes: $routes);
		$plain   = [];
		foreach (array_values($routes['routes'] ?? []) as $route) {
			if ($this->isFolded(route: $route) === true) {
				$plain[] = $this->unfolded(route: $route);
				continue;
			}

			if (isset($aliases[serialize($route)]) === false) {
				$plain[] = $route;
			}
		}

		$routes['routes'] = $plain;

		return $this->aliases->withVersionedAliases(routes: $routes);
	}//end expanded()

	/**
	 * The serialised aliases of the routes that are not folded, as an index.
	 *
	 * @param array<string, mixed> $routes The route document.
	 *
	 * @return array<string, bool>
	 */
	private function aliasIndex(array $routes): array {
		$aliases = [];
		foreach (($routes['routes'] ?? []) as $route) {
			$alias = $this->aliases->aliasOf(route: $route);
			if ($alias !== null && $this->isFolded(route: $route) === false) {
				$aliases[serialize($alias)] = true;
			}
		}

		return $aliases;
	}//end aliasIndex()

	/**
	 * Whether a route is a folded route.
	 *
	 * @param array<array-key,mixed> $route The route.
	 *
	 * @return bool True when its url starts with the folded prefix.
	 */
	private function isFolded(array $route): bool {
		return str_starts_with('/'.ltrim((string) ($route['url'] ?? ''), '/'), ApiPathAliases::FOLDED_PREFIX) === true;
	}//end isFolded()

	/**
	 * The position of the first route at or after a position that could match a `/api/v1/` path.
	 *
	 * Such a route has a placeholder as its first segment, or right after `/api/`.
	 *
	 * @param array<int,array<array-key,mixed>> $routes The routes, in order.
	 * @param int                               $from   The first position to look at.
	 *
	 * @return int The position, or the number of routes when there is none.
	 */
	private function firstVersionCapturing(array $routes, int $from): int {
		$count = count($routes);
		for ($index = $from; $index < $count; $index++) {
			$segments = explode('/', ltrim((string) ($routes[$index]['url'] ?? ''), '/'));
			$first    = $segments[0];
			$second   = ($segments[1] ?? '');
			if (str_contains($first, '{') === true || ($first === 'api' && str_contains($second, '{') === true)) {
				return $index;
			}
		}

		return $count;
	}//end firstVersionCapturing()

	/**
	 * One route answering both the unversioned path and its `/api/v1/` form.
	 *
	 * @param array<array-key,mixed> $route An unversioned API route.
	 *
	 * @return array<array-key,mixed> The folded route.
	 */
	private function folded(array $route): array {
		$url   = (string) ($route['url'] ?? '');
		$slash = '';
		if (str_starts_with($url, '/') === true) {
			$slash = '/';
		}

		$route['url']          = $slash.ltrim(ApiPathAliases::FOLDED_PREFIX, '/').substr(ltrim($url, '/'), strlen('api'));
		$route['requirements'] = (($route['requirements'] ?? []) + [ApiPathAliases::VERSION_VARIABLE => self::VERSION_REQUIREMENT]);
		$route['defaults']     = (($route['defaults'] ?? []) + [ApiPathAliases::VERSION_VARIABLE => '']);

		return $route;
	}//end folded()

	/**
	 * The unversioned route a folded route came from.
	 *
	 * @param array<array-key,mixed> $route A folded route.
	 *
	 * @return array<array-key,mixed> The unversioned route.
	 */
	private function unfolded(array $route): array {
		$url   = (string) $route['url'];
		$slash = '';
		if (str_starts_with($url, '/') === true) {
			$slash = '/';
		}

		$route['url'] = $slash.'api'.substr(ltrim($url, '/'), (strlen(ApiPathAliases::FOLDED_PREFIX) - 1));
		unset($route['requirements'][ApiPathAliases::VERSION_VARIABLE], $route['defaults'][ApiPathAliases::VERSION_VARIABLE]);

		foreach (['requirements', 'defaults'] as $part) {
			if (($route[$part] ?? null) === []) {
				unset($route[$part]);
			}
		}

		return $route;
	}//end unfolded()
}//end class
