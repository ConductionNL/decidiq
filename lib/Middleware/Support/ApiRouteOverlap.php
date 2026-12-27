<?php

/**
 * Whether two API routes could answer the same request.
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
 * Conservative overlap analysis of route declarations, erring towards yes.
 *
 * @spec openspec/specs/api-contract/spec.md
 */
final class ApiRouteOverlap {

	/**
	 * Whether the alias could answer a request any of the routes could.
	 *
	 * @param array<array-key,mixed>            $alias  The route's alias.
	 * @param array<int,array<array-key,mixed>> $routes The routes to compare it with.
	 *
	 * @return bool True when one overlaps.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	public function overlapsAny(array $alias, array $routes): bool {
		foreach ($routes as $route) {
			if (self::mayOverlap(left: $alias, right: $route) === true) {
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
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	public function mayMatchVersioned(array $route): bool {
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
	private static function mayOverlap(array $left, array $right): bool {
		if (strtoupper((string) ($left['verb'] ?? 'GET')) !== strtoupper((string) ($right['verb'] ?? 'GET'))) {
			return false;
		}

		if (self::spansSegments(route: $left) === true || self::spansSegments(route: $right) === true) {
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
	private static function spansSegments(array $route): bool {
		foreach (($route['requirements'] ?? []) as $requirement) {
			if (self::escapesSegment(requirement: (string) $requirement) === true) {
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
	private static function escapesSegment(string $requirement): bool {
		return (str_contains($requirement, '.') === true
			|| str_contains($requirement, '/') === true
			|| str_contains($requirement, '[^') === true
			|| preg_match('#\\\\[A-Z]#', $requirement) === 1);
	}//end escapesSegment()
}//end class
