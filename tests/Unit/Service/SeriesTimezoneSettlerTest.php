<?php

/**
 * Unit tests for SeriesTimezoneSettler.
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

use OCA\Decidiq\Service\SeriesTimezoneSettler;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The settler fills the template timezone from its own value, its body, then its creator.
 *
 * @spec openspec/specs/meeting-series/spec.md#scenario-the-timezone-comes-from-the-body-then-from-the-creator
 */
final class SeriesTimezoneSettlerTest extends TestCase {

	/**
	 * A timezone already on the template is kept and nothing is looked up.
	 *
	 * @return void
	 */
	public function testAnExistingTemplateTimezoneIsKept(): void {
		$run = ['template' => ['timezone' => 'Europe/Paris', 'governanceBody' => 'b1'], 'objectService' => $this->objectService(body: ['timezone' => 'America/Curacao'])];

		$settled = $this->settler(userTimezone: 'Europe/Amsterdam')->settle(run: $run, actor: 'anna');

		$this->assertSame('Europe/Paris', $settled['template']['timezone']);
	}//end testAnExistingTemplateTimezoneIsKept()

	/**
	 * The body's timezone wins over the creator's.
	 *
	 * @return void
	 */
	public function testTheBodysTimezoneWinsOverTheCreators(): void {
		$run = ['template' => ['governanceBody' => 'b1'], 'objectService' => $this->objectService(body: ['timezone' => 'America/Curacao'])];

		$settled = $this->settler(userTimezone: 'Europe/Amsterdam')->settle(run: $run, actor: 'anna');

		$this->assertSame('America/Curacao', $settled['template']['timezone']);
	}//end testTheBodysTimezoneWinsOverTheCreators()

	/**
	 * A body without a timezone falls back to the creator's Nextcloud timezone.
	 *
	 * @return void
	 */
	public function testABodyWithoutATimezoneFallsBackToTheCreators(): void {
		$run = ['template' => ['governanceBody' => 'b1'], 'objectService' => $this->objectService(body: ['name' => 'Raad'])];

		$settled = $this->settler(userTimezone: 'Europe/Amsterdam')->settle(run: $run, actor: 'anna');

		$this->assertSame('Europe/Amsterdam', $settled['template']['timezone']);
	}//end testABodyWithoutATimezoneFallsBackToTheCreators()

	/**
	 * A body that cannot be read counts as absent; with no other timezone the series gets Europe/Amsterdam.
	 *
	 * @return void
	 */
	public function testAnUnreadableBodyAndNoUserTimezoneFallsBackToEuropeAmsterdam(): void {
		$run = ['template' => ['governanceBody' => 'b1'], 'objectService' => $this->objectService(body: null)];

		$settled = $this->settler(userTimezone: '')->settle(run: $run, actor: 'anna');

		$this->assertSame('Europe/Amsterdam', $settled['template']['timezone']);
	}//end testAnUnreadableBodyAndNoUserTimezoneFallsBackToEuropeAmsterdam()

	/**
	 * Without a body or creator timezone the instance's `default_timezone` is used.
	 *
	 * @return void
	 */
	public function testTheInstanceDefaultComesAfterTheCreator(): void {
		$run = ['template' => [], 'objectService' => $this->objectService(body: null)];

		$settled = $this->settler(userTimezone: '', instanceTimezone: 'Europe/Brussels')->settle(run: $run, actor: 'anna');

		$this->assertSame('Europe/Brussels', $settled['template']['timezone']);
	}//end testTheInstanceDefaultComesAfterTheCreator()

	/**
	 * A template without a body never reads one.
	 *
	 * @return void
	 */
	public function testATemplateWithoutABodyUsesTheCreators(): void {
		$run = ['template' => [], 'objectService' => $this->objectService(body: ['timezone' => 'America/Curacao'])];

		$settled = $this->settler(userTimezone: 'Europe/Amsterdam')->settle(run: $run, actor: 'anna');

		$this->assertSame('Europe/Amsterdam', $settled['template']['timezone']);
	}//end testATemplateWithoutABodyUsesTheCreators()

	/**
	 * A container that cannot provide the config counts as no creator or instance timezone.
	 *
	 * @return void
	 */
	public function testAContainerWithoutTheConfigGivesNoCreatorTimezone(): void {
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no config'));
		$settler = new SeriesTimezoneSettler($container, $this->createStub(LoggerInterface::class));

		$settled = $settler->settle(run: ['template' => [], 'objectService' => $this->objectService(body: null)], actor: 'anna');

		$this->assertSame('Europe/Amsterdam', $settled['template']['timezone']);
	}//end testAContainerWithoutTheConfigGivesNoCreatorTimezone()

	/**
	 * The settler over a container that holds the creator's timezone.
	 *
	 * @param string $userTimezone     The creator's Nextcloud timezone
	 * @param string $instanceTimezone The instance's `default_timezone`
	 *
	 * @return SeriesTimezoneSettler
	 */
	private function settler(string $userTimezone, string $instanceTimezone=''): SeriesTimezoneSettler {
		$config = $this->createStub(IConfig::class);
		$config->method('getUserValue')->willReturn($userTimezone);
		$config->method('getSystemValueString')->willReturn($instanceTimezone);
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturn($config);

		return new SeriesTimezoneSettler($container, $this->createStub(LoggerInterface::class));

	}//end settler()

	/**
	 * An object service whose body lookup returns the given payload, or throws when null.
	 *
	 * @param array<string, mixed>|null $body The body payload, or null for an unreadable body
	 *
	 * @return object
	 */
	private function objectService(?array $body): object {
		return new class($body) {

			/**
			 * @param array<string, mixed>|null $body The body payload
			 */
			public function __construct(private readonly ?array $body) {
			}//end __construct()

			/**
			 * Find the body.
			 *
			 * @return object The entity
			 */
			public function find(mixed ...$arguments): object {
				if ($this->body === null) {
					throw new RuntimeException('unreadable');
				}

				return new class($this->body) {

					/**
					 * @param array<string, mixed> $payload The payload
					 */
					public function __construct(private readonly array $payload) {
					}//end __construct()

					/**
					 * The payload.
					 *
					 * @return array<string, mixed>
					 */
					public function getObject(): array {
						return $this->payload;
					}//end getObject()
				};
			}//end find()
		};

	}//end objectService()
}//end class
