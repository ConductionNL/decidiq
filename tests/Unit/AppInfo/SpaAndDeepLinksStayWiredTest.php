<?php

/**
 * The single-page app is served by the dashboard page and its catch-all, and
 * the manifest names where each object type's deep link opens.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/apphost-adoption/spec.md#scenario-spa-and-settings-surfaces-unchanged-after-adoption
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\AppInfo;

use OCA\Decidiq\Middleware\Support\ApiPathAliases;
use PHPUnit\Framework\TestCase;

/**
 * The SPA routes and the manifest deep links.
 */
class SpaAndDeepLinksStayWiredTest extends TestCase {

	/**
	 * The declared routes.
	 *
	 * @return array<int, array<string, mixed>> The route entries.
	 */
	private function routes(): array {
		$file = (new ApiPathAliases())->expanded(routes: include dirname(__DIR__, 3) . '/appinfo/routes.php');

		return $file['routes'];
	}//end routes()

	/**
	 * The deep links the manifest declares.
	 *
	 * @return array<int, array<string, string>> The deep-link entries.
	 */
	private function deepLinks(): array {
		$manifest = json_decode(
			json: (string)file_get_contents(dirname(__DIR__, 3) . '/src/manifest.json'),
			associative: true
		);

		return $manifest['deepLinks'];
	}//end deepLinks()

	/**
	 * The app opens on the dashboard page, the settings surface keeps its routes,
	 * and the SPA catch-all comes last so it never shadows a real route.
	 *
	 * @return void
	 */
	public function testTheSpaIsServedByThePageAndTheCatchAllComesLast(): void {
		$routes = $this->routes();
		$names  = array_column($routes, 'name');

		$page = array_search('dashboard#page', $names, true);
		self::assertNotFalse($page, 'the app opens on dashboard#page');
		self::assertSame('/', $routes[$page]['url']);
		self::assertSame('GET', $routes[$page]['verb']);

		foreach (['settings#index', 'settings#create', 'settings#load'] as $name) {
			self::assertContains($name, $names, $name . ' is still routed');
		}

		$last = $routes[(count($routes) - 1)];
		self::assertSame('dashboard#catchAll', $last['name']);
		self::assertSame('/{path}', $last['url']);
		// OpenRegister's Routes::standard() keeps api/ out of the catch-all; the
		// local fallback used without OpenRegister matches every path.
		self::assertContains(needle: $last['requirements']['path'] ?? null, haystack: ['(?!api/).+', '.+']);
	}//end testTheSpaIsServedByThePageAndTheCatchAllComesLast()

	/**
	 * Every deep link names its register and schema, opens inside the app on its
	 * own hash route with the object's uuid, and no two share a schema.
	 *
	 * @return void
	 */
	public function testEveryDeepLinkOpensItsObjectInsideTheApp(): void {
		$links = $this->deepLinks();
		self::assertNotEmpty($links, 'the manifest declares deep links');

		$seen = [];
		foreach ($links as $link) {
			$schema = $link['schemaSlug'];
			self::assertSame('decidiq', $link['registerSlug'], $schema);
			self::assertMatchesRegularExpression('#^/apps/decidiq/\#/[a-z-]+/\{uuid\}$#', $link['urlTemplate'], $schema);
			self::assertNotSame('', trim($link['displayName']), $schema);
			self::assertArrayNotHasKey($schema, $seen, $schema . ' has one deep link');
			$seen[$schema] = true;
		}

		self::assertArrayHasKey('meeting', $seen);
		self::assertArrayHasKey('decision', $seen);
	}//end testEveryDeepLinkOpensItsObjectInsideTheApp()
}//end class
