<?php

/**
 * Unit tests for ApiPathAliases::withVersionedPaths() and ::expanded().
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Unit\Middleware\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/api-contract/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Middleware\Support;

use OCA\Decidiq\Middleware\Support\ApiPathAliases;
use PHPUnit\Framework\TestCase;

/**
 * Folding an unversioned route and its `/api/v1/` alias into one route.
 *
 * @spec openspec/specs/api-contract/spec.md
 */
class ApiPathAliasesFoldedTest extends TestCase {

	/**
	 * A declaration with routes before the declared versioned routes (one that
	 * a versioned route could shadow, one it cannot), plain routes, the SPA
	 * catch-all and a route after it.
	 *
	 * @return array<string,array<int,array<string,mixed>>>
	 */
	private static function declaration(): array {
		return [
			'routes' => [
				['name' => 'early#update', 'url' => '/api/early/{id}/parts', 'verb' => 'PUT'],
				['name' => 'blocked#show', 'url' => '/api/blocked/{id}/parts', 'verb' => 'GET'],
				['name' => 'rest#show', 'url' => '/api/v1/{resource}/{id}/parts', 'verb' => 'GET', 'requirements' => ['resource' => '[a-z\-]+']],
				['name' => 'things#index', 'url' => '/api/things/{id}/parts', 'verb' => 'GET', 'requirements' => ['id' => '\d+']],
				['name' => 'dashboard#page', 'url' => '/', 'verb' => 'GET'],
				['name' => 'dashboard#catchAll', 'url' => '/{path}', 'verb' => 'GET', 'requirements' => ['path' => '.+'], 'defaults' => ['path' => '']],
				['name' => 'late#show', 'url' => '/api/late/x/y', 'verb' => 'GET'],
			],
		];
	}//end declaration()

	/**
	 * Routes fold where the folded route answers the same requests; the others keep their alias.
	 *
	 * @return void
	 */
	public function testRoutesFoldWhereTheyAnswerTheSameRequests(): void {
		$folded = (new ApiPathAliases())->withVersionedPaths(routes: self::declaration());

		$this->assertSame(
			expected: [
				'PUT /api{action}/early/{id}/parts',
				'GET /api/blocked/{id}/parts',
				'GET /api/v1/{resource}/{id}/parts',
				'GET /api/v1/blocked/{id}/parts',
				'GET /api{action}/things/{id}/parts',
				'GET /',
				'GET /api/v1/late/x/y',
				'GET /{path}',
				'GET /api/late/x/y',
			],
			actual: array_map(
				static fn (array $route): string => $route['verb'].' '.$route['url'],
				$folded['routes']
			)
		);
		$this->assertSame(expected: ['id' => '\d+', 'action' => '(?:/v1)?'], actual: $folded['routes'][4]['requirements']);
		$this->assertSame(expected: ['action' => ''], actual: $folded['routes'][4]['defaults']);
		$this->assertSame(expected: 'things#index', actual: $folded['routes'][4]['name']);
		$this->assertArrayNotHasKey(key: 'postfix', array: $folded['routes'][4]);
	}//end testRoutesFoldWhereTheyAnswerTheSameRequests()

	/**
	 * A placeholder whose requirement can span segments blocks an earlier route from folding.
	 *
	 * @return void
	 */
	public function testASegmentSpanningPlaceholderBlocksAnEarlyFold(): void {
		$declaration = [
			'routes' => [
				['name' => 'early#update', 'url' => '/api/early/{id}/parts', 'verb' => 'PUT'],
				['name' => 'rest#wide', 'url' => '/api/v1/{rest}', 'verb' => 'PUT', 'requirements' => ['rest' => '.+']],
			],
		];

		$folded = (new ApiPathAliases())->withVersionedPaths(routes: $declaration);

		$this->assertSame(
			expected: ['/api/early/{id}/parts', '/api/v1/{rest}', '/api/v1/early/{id}/parts'],
			actual: array_column($folded['routes'], 'url')
		);
	}//end testASegmentSpanningPlaceholderBlocksAnEarlyFold()

	/**
	 * A versioned route whose literal segment differs from the alias cannot
	 * answer the alias's requests, so the earlier route still folds early.
	 *
	 * @return void
	 */
	public function testADifferentLiteralSegmentDoesNotBlockAnEarlyFold(): void {
		$declaration = [
			'routes' => [
				['name' => 'early#update', 'url' => '/api/early/{id}/parts', 'verb' => 'PUT'],
				['name' => 'rest#other', 'url' => '/api/v1/other/{id}/parts', 'verb' => 'PUT'],
			],
		];

		$folded = (new ApiPathAliases())->withVersionedPaths(routes: $declaration);

		$this->assertSame(
			expected: ['/api{action}/early/{id}/parts', '/api/v1/other/{id}/parts'],
			actual: array_column($folded['routes'], 'url')
		);
	}//end testADifferentLiteralSegmentDoesNotBlockAnEarlyFold()

	/**
	 * An earlier route that kept its alias blocks a later one from folding when their aliases overlap.
	 *
	 * @return void
	 */
	public function testAKeptAliasBlocksALaterRouteThatItOverlaps(): void {
		$declaration = [
			'routes' => [
				['name' => 'blocked#show', 'url' => '/api/blocked/{id}/parts', 'verb' => 'GET'],
				['name' => 'rest#wide', 'url' => '/api/v1/{resource}/{id}/parts', 'verb' => 'GET'],
				['name' => 'blocked#fixed', 'url' => '/api/blocked/x/parts', 'verb' => 'GET'],
				['name' => 'rest#other', 'url' => '/api/v1/other/x/y', 'verb' => 'GET'],
			],
		];

		$folded = (new ApiPathAliases())->withVersionedPaths(routes: $declaration);

		$this->assertSame(
			expected: [
				'/api/blocked/{id}/parts',
				'/api/v1/{resource}/{id}/parts',
				'/api/blocked/x/parts',
				'/api/v1/other/x/y',
				'/api/v1/blocked/{id}/parts',
				'/api/v1/blocked/x/parts',
			],
			actual: array_column($folded['routes'], 'url')
		);
	}//end testAKeptAliasBlocksALaterRouteThatItOverlaps()

	/**
	 * Expanded, the folded declaration is exactly the declaration with aliases.
	 *
	 * @return void
	 */
	public function testExpandedGivesTheAliasedDeclaration(): void {
		$aliases = new ApiPathAliases();

		$this->assertSame(
			expected: $aliases->withVersionedAliases(routes: self::declaration()),
			actual: $aliases->expanded(routes: $aliases->withVersionedPaths(routes: self::declaration()))
		);
	}//end testExpandedGivesTheAliasedDeclaration()

	/**
	 * The shipped routes.php folds, has fewer routes, and expands to one route per path again.
	 *
	 * @return void
	 */
	public function testTheShippedDeclarationFolds(): void {
		$declared = require dirname(__DIR__, 4).'/appinfo/routes.php';
		$expanded = (new ApiPathAliases())->expanded(routes: $declared);

		$folded = array_filter(
			$declared['routes'],
			static fn (array $route): bool => str_starts_with('/'.ltrim((string) $route['url'], '/'), ApiPathAliases::FOLDED_PREFIX)
		);
		$this->assertNotSame(expected: [], actual: $folded);
		$this->assertSame(expected: count($expanded['routes']), actual: (count($declared['routes']) + count($folded)));
		foreach ($expanded['routes'] as $route) {
			$this->assertStringNotContainsString(needle: '{action}', haystack: (string) $route['url']);
		}
	}//end testTheShippedDeclarationFolds()
}//end class
