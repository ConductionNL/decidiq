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
	 * Construct the folding over an alias policy.
	 *
	 * @param ApiPathAliases $aliases Which routes get an alias, and what it is.
	 */
	public function __construct(
		private readonly ApiPathAliases $aliases,
	) {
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
		$declared  = $this->aliases->declaredKeys(routes: $routes);
		$original  = array_values($routes['routes'] ?? []);
		$insertAt  = $this->aliases->insertionPoint(routes: $routes);
		$capturing = $this->firstVersionCapturing(routes: $original, from: $insertAt);

		$early = [];
		$late  = [];
		$table = [];
		foreach ($original as $index => $route) {
			$alias = $this->aliases->aliasOf(route: $route);
			if ($alias === null || isset($declared[$this->aliases->key(route: $alias)]) === true) {
				$table[] = $route;
				continue;
			}

			$between = array_slice($original, ($index + 1), ($insertAt - $index - 1));
			if ($this->aliases->isRenamed(route: $route) === true
				|| ($index < $insertAt && $this->foldsEarly(alias: $alias, after: $between, aliases: $early) === false)
			) {
				$early[] = $alias;
				$table[] = $route;
				continue;
			}

			if ($index < $capturing) {
				$table[] = $this->folded(route: $route);
				continue;
			}

			$late[]  = $alias;
			$table[] = $route;
		}

		$routes['routes'] = array_merge(
			array_slice($table, 0, $insertAt),
			$early,
			array_slice($table, $insertAt, ($capturing - $insertAt)),
			$late,
			array_slice($table, $capturing)
		);

		return $routes;
	}//end withVersionedPaths()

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
			fn (array $route): bool => $this->mayMatchVersioned(route: $route) === true
		);

		return ($this->overlapsAny(alias: $alias, routes: $versioned) === false
			&& $this->overlapsAny(alias: $alias, routes: $aliases) === false);
	}//end foldsEarly()

	/**
	 * Whether the alias could answer a request any of the routes could.
	 *
	 * @param array<array-key,mixed>            $alias  The route's alias.
	 * @param array<int,array<array-key,mixed>> $routes The routes to compare it with.
	 *
	 * @return bool True when one overlaps.
	 */
	private function overlapsAny(array $alias, array $routes): bool {
		foreach ($routes as $route) {
			if ($this->mayOverlap(left: $alias, right: $route) === true) {
				return true;
			}
		}

		return false;
	}//end overlapsAny()

	/**
	 * Whether a route could answer a `/api/v1/` path: one declared under it, or one with a placeholder that could hold `v1`.
	 *
	 * @param array<array-key,mixed> $route The route.
	 *
	 * @return bool True when it could.
	 */
	private function mayMatchVersioned(array $route): bool {
		$segments = explode('/', ltrim((string) ($route['url'] ?? ''), '/'));
		$first    = $segments[0];
		$second   = ($segments[1] ?? '');

		return str_contains($first, '{') === true
			|| ($first === 'api' && ($second === 'v1' || str_contains($second, '{') === true));
	}//end mayMatchVersioned()

	/**
	 * Whether two routes could answer the same request, erring towards yes.
	 *
	 * Different verbs never do. A placeholder whose requirement could match a
	 * `/` counts as overlapping anything; otherwise paths of
	 * a different segment count never overlap, and equal counts overlap unless
	 * some segment is a different literal on both sides.
	 *
	 * @param array<array-key,mixed> $left  One route.
	 * @param array<array-key,mixed> $right The other route.
	 *
	 * @return bool True when they could.
	 */
	private function mayOverlap(array $left, array $right): bool {
		if (strtoupper((string) ($left['verb'] ?? 'GET')) !== strtoupper((string) ($right['verb'] ?? 'GET'))) {
			return false;
		}

		if ($this->spansSegments(route: $left) === true || $this->spansSegments(route: $right) === true) {
			return true;
		}

		return self::segmentsMayOverlap(
			one: explode('/', ltrim((string) ($left['url'] ?? ''), '/')),
			two: explode('/', ltrim((string) ($right['url'] ?? ''), '/'))
		);
	}//end mayOverlap()

	/**
	 * Whether two split paths could match one request: same segment count, and
	 * no position where both are different literals.
	 *
	 * @param list<string> $one The segments of one path.
	 * @param list<string> $two The segments of the other path.
	 *
	 * @return bool True when they could.
	 */
	private static function segmentsMayOverlap(array $one, array $two): bool {
		if (count($one) !== count($two)) {
			return false;
		}

		foreach ($one as $index => $segment) {
			if (self::differentLiterals(segment: $segment, other: $two[$index]) === true) {
				return false;
			}
		}

		return true;
	}//end segmentsMayOverlap()

	/**
	 * Whether two path segments are both literals and not the same one.
	 *
	 * @param string $segment One segment.
	 * @param string $other   The segment at the same position in the other path.
	 *
	 * @return bool True when neither is a placeholder and they differ.
	 */
	private static function differentLiterals(string $segment, string $other): bool {
		return $segment !== $other && str_contains($segment, '{') === false && str_contains($other, '{') === false;
	}//end differentLiterals()

	/**
	 * Whether a placeholder of a route could match more than one path segment.
	 *
	 * Erring towards yes: only a requirement without `.`, `/`, a negated class
	 * or an upper-case escape (`\S`, `\W`, `\D`, ...) is known to stay
	 * inside one segment.
	 *
	 * @param array<array-key,mixed> $route The route.
	 *
	 * @return bool True when one could.
	 */
	private function spansSegments(array $route): bool {
		foreach (($route['requirements'] ?? []) as $requirement) {
			if ($this->escapesSegment(requirement: (string) $requirement) === true) {
				return true;
			}
		}

		return false;
	}//end spansSegments()

	/**
	 * Whether one requirement could match across a `/`.
	 *
	 * @param string $requirement The requirement pattern.
	 *
	 * @return bool True when it could.
	 */
	private function escapesSegment(string $requirement): bool {
		return (str_contains($requirement, '.') === true
			|| str_contains($requirement, '/') === true
			|| str_contains($requirement, '[^') === true
			|| preg_match('#\\\\[A-Z]#', $requirement) === 1);
	}//end escapesSegment()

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
		$aliases = [];
		foreach (($routes['routes'] ?? []) as $route) {
			$alias = $this->aliases->aliasOf(route: $route);
			if ($alias !== null && $this->isFolded(route: $route) === false) {
				$aliases[serialize($alias)] = true;
			}
		}

		$plain = [];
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
