<?php

/**
 * Unit tests for the ORI events, memberships and persons resources and the
 * public access of the ORI endpoints.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Controller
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

namespace OCA\Decidiq\Tests\Unit\Controller;

use OCA\Decidiq\Controller\OriController;
use OCA\Decidiq\Service\OriPersonPublicationRule;
use OCA\Decidiq\Service\OriSerializer;
use OCA\Decidiq\Service\OriVotePublicationRule;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\IConfig;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClassConstant;
use ReflectionMethod;

/**
 * The ORI events list in Popolo field names, memberships and persons from
 * their own Popolo schemas in the unchanged envelope, and anonymous access.
 *
 * @spec openspec/specs/ori-api/spec.md
 */
class OriPopoloResourcesTest extends TestCase {

	/**
	 * Mock ObjectService.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * Mock person publication rule.
	 *
	 * @var OriPersonPublicationRule&MockObject
	 */
	private OriPersonPublicationRule&MockObject $personRule;

	/**
	 * The controller under test.
	 *
	 * @var OriController
	 */
	private OriController $controller;

	/**
	 * Set up mocks and the controller, without any user session.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->personRule = $this->createMock(OriPersonPublicationRule::class);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')
			->with('OCA\\OpenRegister\\Service\\ObjectService')
			->willReturn($this->objectService);

		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValueString')->willReturn('https://gemeente.example');

		$this->controller = new OriController(
			$this->createMock(IRequest::class),
			$config,
			$container,
			$this->createMock(LoggerInterface::class),
			new OriSerializer(),
			$this->createMock(OriVotePublicationRule::class),
			$this->personRule,
		);
	}//end setUp()

	/**
	 * Build a mock ObjectEntity returning $data from jsonSerialize().
	 *
	 * @param array<string,mixed> $data The serialized object.
	 *
	 * @return object
	 */
	private function makeEntity(array $data): object {
		$entity = $this->getMockBuilder(\OCA\OpenRegister\Db\ObjectEntity::class)
			->disableOriginalConstructor()
			->onlyMethods(['jsonSerialize'])
			->getMock();
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;
	}//end makeEntity()

	/**
	 * REQ-ORI-001-S1: five public meetings of one council come back as five ORI
	 * Events whose fields carry the Popolo names (title -> name, scheduledDate
	 * -> start_date, endDate -> end_date, lifecycle -> status, meetingType ->
	 * classification), read from the meeting schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-001-ori-meeting-endpoint
	 */
	public function testFiveMeetingsAreFiveEventsInPopoloFieldNames(): void {
		$meetings = [];
		for ($i = 1; $i <= 5; $i++) {
			$meetings[] = $this->makeEntity(
				data: [
					'uuid' => 'm-' . $i,
					'isPublic' => true,
					'lifecycle' => 'scheduled',
					'title' => 'Raadsvergadering ' . $i,
					'scheduledDate' => '2026-04-0' . $i . 'T19:30:00+02:00',
					'endDate' => '2026-04-0' . $i . 'T23:00:00+02:00',
					'location' => 'Stadhuis Delft',
					'meetingType' => 'council',
					'governanceBody' => 'gemeenteraad-delft',
				]
			);
		}

		$this->objectService->expects(self::once())->method('findAll')
			->with(self::callback(callback: fn (array $config): bool => ($config['filters']['schema'] ?? null) === 'meeting'))
			->willReturn($meetings);

		$body = $this->controller->index(resource: 'events')->getData();

		self::assertSame(expected: 'Event', actual: $body['@type']);
		self::assertSame(expected: 5, actual: $body['count']);
		self::assertCount(expectedCount: 5, haystack: $body['items']);
		self::assertSame(
			expected: [
				'@context' => OriSerializer::ORI_CONTEXT,
				'@type' => 'Event',
				'id' => 'm-3',
				'name' => 'Raadsvergadering 3',
				'start_date' => '2026-04-03T19:30:00+02:00',
				'end_date' => '2026-04-03T23:00:00+02:00',
				'location' => 'Stadhuis Delft',
				'status' => 'scheduled',
				'classification' => 'council',
			],
			actual: $body['items'][2]
		);
	}//end testFiveMeetingsAreFiveEventsInPopoloFieldNames()

	/**
	 * Memberships are read from the `membership` schema (never `participant`),
	 * without a lifecycle gate, and come back typed `Membership`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-006-ori-persons-and-memberships-sourced-from-popolo-schemas
	 */
	public function testMembershipsComeFromTheMembershipSchema(): void {
		$this->objectService->expects(self::once())->method('findAll')
			->with(
				self::callback(
					callback: fn (array $config): bool => ($config['filters']['register'] ?? null) === 'decidiq'
						&& ($config['filters']['schema'] ?? null) === 'membership'
						&& isset($config['filters']['lifecycle']) === false
				)
			)
			->willReturn(
				[
					$this->makeEntity(data: ['uuid' => 'ms-1', 'role' => 'member']),
					$this->makeEntity(data: ['uuid' => 'ms-2', 'role' => 'chair']),
				]
			);

		$body = $this->controller->index(resource: 'memberships')->getData();

		self::assertSame(expected: 'Membership', actual: $body['@type']);
		self::assertSame(expected: 2, actual: $body['count']);
		self::assertSame(expected: ['ms-1', 'ms-2'], actual: array_column($body['items'], 'id'));
		foreach ($body['items'] as $item) {
			self::assertSame(expected: 'Membership', actual: $item['@type']);
		}
	}//end testMembershipsComeFromTheMembershipSchema()

	/**
	 * The resource map sends persons to `person` and memberships to
	 * `membership`, and both lists keep the `@context`/`@type`/`count`/`items`
	 * envelope under the unchanged `/api/ori/v1/{resource}` route.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-006-ori-persons-and-memberships-sourced-from-popolo-schemas
	 */
	public function testPersonsAndMembershipsKeepTheirPathsAndEnvelope(): void {
		$map = (new ReflectionClassConstant(OriController::class, 'RESOURCE_MAP'))->getValue();
		self::assertSame(expected: 'person', actual: $map['persons']);
		self::assertSame(expected: 'membership', actual: $map['memberships']);

		$routes = (string)file_get_contents(dirname(__DIR__, 3) . '/appinfo/routes.php');
		self::assertMatchesRegularExpression(
			pattern: "#'ori\\#index',\s*'url' => '/api/ori/v1/\\{resource\\}',\s*'verb' => 'GET'#",
			string: $routes
		);

		$this->objectService->method('findAll')->willReturn([]);
		$this->personRule->method('persons')->willReturn([['id' => 'marie', 'name' => 'Marie Janssen']]);

		foreach (['persons' => 'Person', 'memberships' => 'Membership'] as $resource => $type) {
			$body = $this->controller->index(resource: $resource)->getData();
			self::assertSame(expected: ['@context', '@type', 'count', 'items'], actual: array_keys($body), message: $resource);
			self::assertSame(expected: OriSerializer::ORI_CONTEXT, actual: $body['@context'], message: $resource);
			self::assertSame(expected: $type, actual: $body['@type'], message: $resource);
		}
	}//end testPersonsAndMembershipsKeepTheirPathsAndEnvelope()

	/**
	 * REQ-ORI-005-S1: the ORI list and item endpoints are public pages without
	 * CSRF, so a caller with no session at all gets 200 with the events.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-005-ori-endpoint-public-access
	 */
	public function testAnAnonymousCallerGetsTheEvents(): void {
		foreach (['index', 'show', 'preflight', 'preflightItem'] as $method) {
			$reflection = new ReflectionMethod(OriController::class, $method);
			self::assertCount(expectedCount: 1, haystack: $reflection->getAttributes(PublicPage::class), message: $method);
			self::assertCount(expectedCount: 1, haystack: $reflection->getAttributes(NoCSRFRequired::class), message: $method);
		}

		$this->objectService->method('findAll')->willReturn(
			[$this->makeEntity(data: ['uuid' => 'm-1', 'isPublic' => true, 'lifecycle' => 'opened', 'title' => 'Raad'])]
		);

		$response = $this->controller->index(resource: 'events');
		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: 'Raad', actual: $response->getData()['items'][0]['name']);
	}//end testAnAnonymousCallerGetsTheEvents()
}//end class
