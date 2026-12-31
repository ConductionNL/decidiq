<?php

/**
 * Unit tests for PublicBaseUrl and the CORS/health answers that use it.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Controller\HealthController;
use OCA\Decidiq\Service\PublicBaseUrl;
use OCP\AppFramework\Http\Response;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionProperty;
use RuntimeException;

/**
 * Tests for the reverse proxy base URL (REQ-PROXY-001) and CORS origin (REQ-PROXY-002).
 *
 *
 * @spec openspec/specs/p4-integration/spec.md#requirement-req-proxy-001
 * @spec openspec/specs/p4-integration/spec.md#requirement-req-proxy-002
 */
#[CoversClass(\OCA\Decidiq\Service\PublicBaseUrl::class)]
#[CoversClass(\OCA\Decidiq\Controller\CorsJsonController::class)]
#[CoversClass(\OCA\Decidiq\Controller\HealthController::class)]
class PublicBaseUrlTest extends TestCase {

	/**
	 * Override, overwrite.cli.url and the expected base URL.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function resolveCases(): array {
		return [
			'nothing configured'          => ['', '', ''],
			'cli url only'                => ['', 'https://gemeente.amsterdam.nl/intranet', 'https://gemeente.amsterdam.nl/intranet'],
			'cli url trailing slash'      => ['', 'https://raad.gemeente.nl/', 'https://raad.gemeente.nl'],
			'override wins'               => [' https://raad.gemeente.nl/ ', 'http://10.0.0.5', 'https://raad.gemeente.nl'],
			'invalid override falls back' => ['raad.gemeente.nl', 'https://raad.gemeente.nl', 'https://raad.gemeente.nl'],
			'star is no url'              => ['', '*', ''],
			'other scheme refused'        => ['javascript:alert(1)', 'ftp://raad.gemeente.nl', ''],
		];
	}//end resolveCases()

	/**
	 * The override wins, an invalid value is skipped, no trailing slash.
	 *
	 * @param string $override The admin override
	 * @param string $cliUrl   overwrite.cli.url
	 * @param string $expected The expected base URL
	 *
	 * @return void
	 */
	#[DataProvider('resolveCases')]
	public function testResolve(string $override, string $cliUrl, string $expected): void {
		self::assertSame($expected, (new PublicBaseUrl())->resolve(override: $override, cliUrl: $cliUrl));
	}//end testResolve()

	/**
	 * URL and the expected origin.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function originCases(): array {
		return [
			'path dropped'         => ['https://gemeente.amsterdam.nl/intranet', 'https://gemeente.amsterdam.nl'],
			'host lower-cased'     => ['HTTPS://Raad.Gemeente.NL', 'https://raad.gemeente.nl'],
			'default port dropped' => ['https://raad.gemeente.nl:443/x', 'https://raad.gemeente.nl'],
			'other port kept'      => ['http://raad.gemeente.nl:8080/x', 'http://raad.gemeente.nl:8080'],
			'http default dropped' => ['http://raad.gemeente.nl:80/x', 'http://raad.gemeente.nl'],
			'https keeps 80'       => ['https://raad.gemeente.nl:80/x', 'https://raad.gemeente.nl:80'],
			'other scheme refused' => ['ftp://raad.gemeente.nl/x', ''],
			'empty'                => ['', ''],
			'relative'             => ['/intranet', ''],
			'no host'              => ['http:///intranet', ''],
			'port without host'    => ['http://:80', ''],
		];
	}//end originCases()

	/**
	 * An Access-Control-Allow-Origin value is an origin, not a URL.
	 *
	 * @param string $url      The URL
	 * @param string $expected The expected origin
	 *
	 * @return void
	 */
	#[DataProvider('originCases')]
	public function testOriginOf(string $url, string $expected): void {
		self::assertSame($expected, (new PublicBaseUrl())->originOf(url: $url));
	}//end testOriginOf()

	/**
	 * Behind a proxy: health reports the base URL, CORS allows only its origin;
	 * the admin override replaces overwrite.cli.url in both.
	 *
	 * @return void
	 * @spec openspec/specs/p4-integration/spec.md#scenario-api-urls-use-configured-base-url
	 * @spec openspec/specs/p4-integration/spec.md#scenario-cors-origin-uses-overridden-domain
	 */
	public function testHealthAndCorsFollowTheConfiguredBaseUrl(): void {
		$request = $this->createMock(IRequest::class);

		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturnCallback(
			static fn (string $key, string $default = ''): string => ($key === 'overwrite.cli.url' ? 'https://gemeente.amsterdam.nl/intranet' : $default)
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('not registered'));

		$override  = '';
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use (&$override): string {
				if ($key === PublicBaseUrl::OVERRIDE_KEY) {
					return $override;
				}

				return '1.2.3';
			}
		);

		$health   = new HealthController($request, $config, $container, $appConfig);
		$response = $health->index();
		self::assertSame('https://gemeente.amsterdam.nl/intranet', $response->getData()['baseUrl']);
		self::assertSame('https://gemeente.amsterdam.nl', $this->allowedOrigin(response: $response));

		$override = 'https://raad.gemeente.nl/';
		$response = $health->index();
		self::assertSame('https://raad.gemeente.nl', $response->getData()['baseUrl']);
		self::assertSame('https://raad.gemeente.nl', $this->allowedOrigin(response: $response));
	}//end testHealthAndCorsFollowTheConfiguredBaseUrl()

	/**
	 * The Access-Control-Allow-Origin header the controller set.
	 *
	 * @param Response $response The response.
	 *
	 * @return string The header value.
	 */
	private function allowedOrigin(Response $response): string {
		$headers = (array)(new ReflectionProperty(Response::class, 'headers'))->getValue($response);

		return (string)($headers['Access-Control-Allow-Origin'] ?? '');
	}//end allowedOrigin()
}//end class
