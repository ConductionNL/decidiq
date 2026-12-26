<?php

/**
 * Unit tests for OriController — the ORI harvest feed over published payloads.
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
use OCA\Decidiq\Service\OriSerializer;
use OCA\Decidiq\Service\OriPersonPublicationRule;
use OCA\Decidiq\Service\OriVotePublicationRule;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\IConfig;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for the OriController `publications` ORI harvest resource.
 *
 * publish-decisions-via-opencatalogi task 5.2 — the harvest feed must surface a
 * PublicationPayload only inside its RBAC published-predicate window: visible
 * once `publicationDate <= now`, never before that date, and gone once
 * `depublicationDate` is in the past. The feed must self-declare each item's ORI
 * `@type` from the payload `oriType` and carry only the allow-list, PII-free
 * fields the payload schema constructs.
 *
 * @spec openspec/changes/archive/2026-06-15-publish-decisions-via-opencatalogi/specs/public-publication/spec.md
 */
class OriControllerTest extends TestCase {

	/**
	 * Mock IRequest.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Mock IConfig.
	 *
	 * @var IConfig&MockObject
	 */
	private IConfig&MockObject $config;

	/**
	 * Mock ContainerInterface.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Mock ObjectService.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * Mock LoggerInterface.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The controller under test.
	 *
	 * @var OriController
	 */
	private OriController $controller;

	/**
	 * Set up mocks and the controller.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->config = $this->createMock(IConfig::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->container->method('get')
			->with('OCA\\OpenRegister\\Service\\ObjectService')
			->willReturn($this->objectService);

		$this->config->method('getSystemValueString')->willReturn('https://gemeente.example');

		$this->controller = new OriController(
			$this->request,
			$this->config,
			$this->container,
			$this->logger,
			new OriSerializer(),
			$this->createMock(OriVotePublicationRule::class),
			$this->createMock(OriPersonPublicationRule::class),
		);

	}//end setUp()

	/**
	 * Build a mock ObjectEntity returning $data from jsonSerialize().
	 *
	 * @param array<string,mixed> $data The serialized payload.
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
	 * A Besluit payload published in the past (and not depublished) appears on
	 * the harvest feed, self-declares oriType=Besluit, and carries no UID/PII.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-15-publish-decisions-via-opencatalogi/specs/public-publication/spec.md
	 */
	public function testLivePublicationAppearsOnFeed(): void {
		$past = (new \DateTimeImmutable('-1 day'))->format(\DateTimeInterface::ATOM);

		$this->objectService->method('findAll')->willReturn(
			[
				$this->makeEntity(
					[
						'uuid' => 'pub-1',
						'oriType' => 'Besluit',
						'schemaOrgType' => 'ChooseAction',
						'title' => 'Vaststelling Programmabegroting 2026',
						'text' => 'De raad besluit.',
						'outcome' => 'adopted',
						'voteTotals' => ['for' => 30, 'against' => 5, 'abstain' => 0],
						'bodyName' => 'Gemeenteraad Amsterdam',
						'publicationDate' => $past,
					]
				),
			]
		);

		$response = $this->controller->index(resource: 'publications');
		self::assertSame(Http::STATUS_OK, $response->getStatus());

		$body = $response->getData();
		self::assertSame(1, $body['count']);
		$item = $body['items'][0];

		self::assertSame('Besluit', $item['@type']);
		self::assertSame('Besluit', $item['oriType']);
		self::assertSame('pub-1', $item['id']);
		self::assertSame('Vaststelling Programmabegroting 2026', $item['name']);
		self::assertSame('adopted', $item['outcome']);
		self::assertSame(['for' => 30, 'against' => 5, 'abstain' => 0], $item['vote_totals']);
		self::assertSame('Gemeenteraad Amsterdam', $item['body']);

		// PII guard: a payload never carries voter identities, UIDs, or contact
		// details — the feed must not surface any such field.
		self::assertArrayNotHasKey('email', $item);
		self::assertArrayNotHasKey('@self', $item);
		self::assertArrayNotHasKey('uid', $item);

	}//end testLivePublicationAppearsOnFeed()

	/**
	 * A future-dated publication (publicationDate in the future) is NOT visible
	 * on the anonymous harvest feed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-15-publish-decisions-via-opencatalogi/specs/public-publication/spec.md
	 */
	public function testFutureDatedPublicationIsHidden(): void {
		$future = (new \DateTimeImmutable('+10 days'))->format(\DateTimeInterface::ATOM);

		$this->objectService->method('findAll')->willReturn(
			[
				$this->makeEntity(
					[
						'uuid' => 'pub-future',
						'oriType' => 'Besluit',
						'title' => 'Embargoed decision',
						'publicationDate' => $future,
					]
				),
			]
		);

		$response = $this->controller->index(resource: 'publications');
		$body = $response->getData();

		self::assertSame(0, $body['count']);
		self::assertSame([], $body['items']);

	}//end testFutureDatedPublicationIsHidden()

	/**
	 * A depublished publication (depublicationDate in the past) is gone from the
	 * harvest feed even though publicationDate is in the past.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-15-publish-decisions-via-opencatalogi/specs/public-publication/spec.md
	 */
	public function testDepublishedPublicationIsHidden(): void {
		$past = (new \DateTimeImmutable('-10 days'))->format(\DateTimeInterface::ATOM);
		$depublishPast = (new \DateTimeImmutable('-1 day'))->format(\DateTimeInterface::ATOM);

		$this->objectService->method('findAll')->willReturn(
			[
				$this->makeEntity(
					[
						'uuid' => 'pub-withdrawn',
						'oriType' => 'Verslag',
						'title' => 'Withdrawn minutes',
						'publicationDate' => $past,
						'depublicationDate' => $depublishPast,
					]
				),
			]
		);

		$response = $this->controller->index(resource: 'publications');
		$body = $response->getData();

		self::assertSame(0, $body['count']);

	}//end testDepublishedPublicationIsHidden()

	/**
	 * A scheduled depublication still in the future does not hide a live payload.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-15-publish-decisions-via-opencatalogi/specs/public-publication/spec.md
	 */
	public function testFutureDepublicationStaysVisible(): void {
		$past = (new \DateTimeImmutable('-2 days'))->format(\DateTimeInterface::ATOM);
		$future = (new \DateTimeImmutable('+5 days'))->format(\DateTimeInterface::ATOM);

		$this->objectService->method('findAll')->willReturn(
			[
				$this->makeEntity(
					[
						'uuid' => 'pub-scheduled',
						'oriType' => 'Vergadering',
						'title' => 'Agenda with scheduled depublication',
						'meetingDate' => $past,
						'agendaItems' => [['oriType' => 'AgendaPunt', 'title' => 'Item 1']],
						'publicationDate' => $past,
						'depublicationDate' => $future,
					]
				),
			]
		);

		$response = $this->controller->index(resource: 'publications');
		$body = $response->getData();

		self::assertSame(1, $body['count']);
		$item = $body['items'][0];
		self::assertSame('Vergadering', $item['@type']);
		self::assertSame($past, $item['meeting_date']);
		self::assertSame([['oriType' => 'AgendaPunt', 'title' => 'Item 1']], $item['agenda_items']);

	}//end testFutureDepublicationStaysVisible()

	/**
	 * A payload with no publicationDate at all (never published) is not visible.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-15-publish-decisions-via-opencatalogi/specs/public-publication/spec.md
	 */
	public function testNeverPublishedPayloadIsHidden(): void {
		$this->objectService->method('findAll')->willReturn(
			[
				$this->makeEntity(
					[
						'uuid' => 'pub-draft',
						'oriType' => 'Besluit',
						'title' => 'Drafted but not published',
					]
				),
			]
		);

		$response = $this->controller->index(resource: 'publications');
		self::assertSame(0, $response->getData()['count']);

	}//end testNeverPublishedPayloadIsHidden()

	/**
	 * show() returns 404 for a future-dated payload (not 403 — never confirm an
	 * unpublished payload exists).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-15-publish-decisions-via-opencatalogi/specs/public-publication/spec.md
	 */
	public function testShowFutureDatedPayloadIs404(): void {
		$future = (new \DateTimeImmutable('+3 days'))->format(\DateTimeInterface::ATOM);

		$this->objectService->method('find')->willReturn(
			$this->makeEntity(
				[
					'uuid' => 'pub-future',
					'oriType' => 'Besluit',
					'title' => 'Embargoed',
					'publicationDate' => $future,
				]
			)
		);

		$response = $this->controller->show(resource: 'publications', id: 'pub-future');
		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());

	}//end testShowFutureDatedPayloadIs404()

	/**
	 * A resource slug the API does not serve is a 404 before any object is read.
	 *
	 * @return void
	 */
	public function testShowOfAnUnknownResourceIs404WithoutReadingAnObject(): void {
		$this->objectService->expects($this->never())->method('find');

		$response = $this->controller->show(resource: 'no-such-resource', id: 'x-1');

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame('Unknown resource', ($response->getData()['error']['message'] ?? $response->getData()['message'] ?? null));
	}//end testShowOfAnUnknownResourceIs404WithoutReadingAnObject()

	/**
	 * show() returns 404 — not 500 — when OpenRegister's published-predicate RBAC
	 * hides the payload by making find() THROW instead of returning null.
	 *
	 * The test above only covers the case where the row comes back and the
	 * not-live branch rejects it. On a real instance the anonymous caller never
	 * gets the row at all: find() raises DoesNotExistException, which the blanket
	 * Throwable catch turned into HTTP 500. A 500 is itself a disclosure here — it
	 * separates "exists but hidden" from "unknown id", which is exactly what this
	 * endpoint must never confirm.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-15-publish-decisions-via-opencatalogi/specs/public-publication/spec.md
	 */
	public function testShowIs404WhenFindThrowsDoesNotExist(): void {
		$this->objectService->method('find')->willThrowException(
			new \OCP\AppFramework\Db\DoesNotExistException(
				"Object with identifier 'pub-hidden' not found in any magic table"
			)
		);

		$response = $this->controller->show(resource: 'publications', id: 'pub-hidden');
		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame('Not found', $response->getData()['message']);

	}//end testShowIs404WhenFindThrowsDoesNotExist()

	/**
	 * show() returns the ORI JSON-LD entity for a live payload.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-15-publish-decisions-via-opencatalogi/specs/public-publication/spec.md
	 */
	public function testShowLivePayloadReturnsEntity(): void {
		$past = (new \DateTimeImmutable('-1 day'))->format(\DateTimeInterface::ATOM);

		$this->objectService->method('find')->willReturn(
			$this->makeEntity(
				[
					'uuid' => 'pub-live',
					'oriType' => 'Besluit',
					'title' => 'Live decision',
					'publicationDate' => $past,
				]
			)
		);

		$response = $this->controller->show(resource: 'publications', id: 'pub-live');
		self::assertSame(Http::STATUS_OK, $response->getStatus());

		$body = $response->getData();
		self::assertSame('Besluit', $body['@type']);
		self::assertSame('pub-live', $body['id']);
		self::assertSame('Live decision', $body['name']);

	}//end testShowLivePayloadReturnsEntity()

	/**
	 * An unknown ORI resource slug returns 404.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-11
	 */
	public function testUnknownResourceIs404(): void {
		$response = $this->controller->index(resource: 'nonexistent');
		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());

	}//end testUnknownResourceIs404()

	/**
	 * Read the headers the controller itself set on a response.
	 *
	 * `Response::getHeaders()` merges in framework headers by asking
	 * `\OC::$server` for the request, and `\OC` does not exist in a standalone
	 * unit run. For a CORS preflight the status is not the contract, so this
	 * reads the private `headers` array that `Response::addHeader()` writes to.
	 *
	 * @param \OCP\AppFramework\Http\Response $response The response to inspect.
	 *
	 * @return array<string, string> The controller-set headers.
	 */
	private function controllerHeaders(\OCP\AppFramework\Http\Response $response): array {
		$property = new \ReflectionProperty(\OCP\AppFramework\Http\Response::class, 'headers');
		$property->setAccessible(true);

		return (array)$property->getValue($response);
	}//end controllerHeaders()

	/**
	 * The harvest-feed list preflight answers 200 with an empty body and the
	 * full CORS header triple.
	 *
	 * The ORI feed exists to be read cross-origin by harvesters and by
	 * browser-based catalogue clients; without these headers the preflight
	 * succeeds at the status line and the real GET is never sent.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-1.4
	 */
	public function testPreflightReturnsCorsHeaders(): void {
		$response = $this->controller->preflight(resource: 'publications');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame([], $response->getData());

		$headers = $this->controllerHeaders($response);
		self::assertSame('https://gemeente.example', $headers['Access-Control-Allow-Origin']);
		self::assertSame('GET, OPTIONS', $headers['Access-Control-Allow-Methods']);
		self::assertStringContainsString('Authorization', $headers['Access-Control-Allow-Headers']);

	}//end testPreflightReturnsCorsHeaders()

	/**
	 * The item preflight (`/api/ori/v1/{resource}/{id}`) carries the same
	 * header triple as the list preflight.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-05-11-p4-integration/tasks.md#task-1.4
	 */
	public function testPreflightItemReturnsCorsHeaders(): void {
		$response = $this->controller->preflightItem(resource: 'publications', id: 'pub-1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame([], $response->getData());

		$headers = $this->controllerHeaders($response);
		self::assertSame('https://gemeente.example', $headers['Access-Control-Allow-Origin']);
		self::assertSame('GET, OPTIONS', $headers['Access-Control-Allow-Methods']);

	}//end testPreflightItemReturnsCorsHeaders()

	/**
	 * Drive show() with one stored object and report the HTTP status.
	 *
	 * @param string              $resource The ORI resource slug.
	 * @param array<string,mixed> $object   The stored object as OR would return it.
	 *
	 * @return int The response status.
	 */
	private function showStatus(string $resource, array $object): int {
		$this->objectService->method('find')->willReturn($this->makeEntity(data: $object));

		return $this->controller->show(resource: $resource, id: 'uuid-under-test')->getStatus();

	}//end showStatus()

	/**
	 * A `vote` carries no lifecycle field, and index() filters `lifecycle=published`,
	 * so the collection never returns one. The item endpoint is `#[PublicPage]`, so
	 * before the visibility gate an anonymous caller holding a UUID could read an
	 * individual ballot that the collection refused to list.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	public function testShowWithholdsAnObjectWithNoLifecycleField(): void {
		self::assertSame(
			expected: Http::STATUS_NOT_FOUND,
			actual: $this->showStatus(resource: 'votes', object: ['uuid' => 'vote-1', 'choice' => 'for', 'voter' => 'alice'])
		);

	}//end testShowWithholdsAnObjectWithNoLifecycleField()

	/**
	 * The same fail-closed rule covers the other lifecycle-less schemas reachable
	 * through show(): voting-round, agenda-item and governance-body.
	 *
	 * @param string $resource The ORI resource slug.
	 *
	 * @return void
	 *
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	#[DataProvider('lifecyclelessResourceProvider')]
	public function testShowWithholdsEveryLifecyclelessResource(string $resource): void {
		self::assertSame(
			expected: Http::STATUS_NOT_FOUND,
			actual: $this->showStatus(resource: $resource, object: ['uuid' => 'obj-1', 'title' => 'Not listable'])
		);

	}//end testShowWithholdsEveryLifecyclelessResource()

	/**
	 * Resources whose schema declares no lifecycle/status property.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function lifecyclelessResourceProvider(): array {
		return [
			'voting round'    => ['voteevents'],
			'agenda item'     => ['agendaitems'],
			'meeting'         => ['events'],
		];

	}//end lifecyclelessResourceProvider()

	/**
	 * A store whose find() answers by schema: the agenda item or meeting asked for.
	 *
	 * @param array<string, array<string, array<string,mixed>>> $bySchema schema => id => object
	 *
	 * @return void
	 */
	private function storeBySchema(array $bySchema): void {
		$this->objectService->method('find')->willReturnCallback(
			function (string $id, $options) use ($bySchema) {
				$object = ($bySchema[$options->schema][$id] ?? null);
				if ($object === null) {
					throw new \OCP\AppFramework\Db\DoesNotExistException('not found');
				}

				return $this->makeEntity(data: $object);
			}
		);
	}//end storeBySchema()

	/**
	 * Every governance body is public reference data (REQ-ORI-008).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public function testShowServesEveryGovernanceBody(): void {
		self::assertSame(
			expected: Http::STATUS_OK,
			actual: $this->showStatus(resource: 'organizations', object: ['uuid' => 'gb-1', 'name' => 'Gemeenteraad'])
		);
	}//end testShowServesEveryGovernanceBody()

	/**
	 * The organizations list asks OpenRegister for no lifecycle it cannot have.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public function testOrganizationsListIsNotLifecycleFiltered(): void {
		$this->objectService->expects(self::once())->method('findAll')
			->with(
				self::callback(
					callback: fn (array $config): bool => isset($config['filters']['lifecycle']) === false
						&& $config['filters']['schema'] === 'governance-body'
				)
			)
			->willReturn([$this->makeEntity(data: ['uuid' => 'gb-1', 'name' => 'Gemeenteraad'])]);

		self::assertSame(expected: 1, actual: $this->controller->index(resource: 'organizations')->getData()['count']);
	}//end testOrganizationsListIsNotLifecycleFiltered()

	/**
	 * Scenario: ORI organizations endpoint returns JSON-LD. The list answers
	 * application/ld+json with an @context, and every governance body is an
	 * ORI Organization with its own @context, @type and fields.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/p4-integration/spec.md
	 */
	public function testOriOrganizationsEndpointReturnsJsonLd(): void {
		$this->objectService->method('findAll')->willReturn(
			[
				$this->makeEntity(data: ['uuid' => 'gb-1', 'name' => 'Gemeenteraad']),
				$this->makeEntity(data: ['uuid' => 'gb-2', 'name' => 'College van B&W']),
			]
		);

		$response = $this->controller->index(resource: 'organizations');
		$data     = $response->getData();

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: 'application/ld+json', actual: $this->controllerHeaders($response)['Content-Type']);
		self::assertArrayHasKey(key: '@context', array: $data);
		self::assertSame(expected: 2, actual: $data['count']);
		foreach ($data['items'] as $index => $item) {
			self::assertArrayHasKey(key: '@context', array: $item);
			self::assertSame(expected: 'Organization', actual: $item['@type']);
			self::assertSame(expected: ['gb-1', 'gb-2'][$index], actual: $item['id']);
			self::assertSame(expected: ['Gemeenteraad', 'College van B&W'][$index], actual: $item['name']);
		}

	}//end testOriOrganizationsEndpointReturnsJsonLd()

	/**
	 * A scheduled public meeting is listed and served; a draft one is not (REQ-ORI-008).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public function testEventsListsPublicMeetingsLeftDraft(): void {
		$this->objectService->expects(self::once())->method('findAll')
			->with(
				self::callback(
					callback: fn (array $config): bool => ($config['filters']['isPublic'] ?? null) === true
						&& isset($config['filters']['lifecycle']) === false
				)
			)
			->willReturn(
				[
					$this->makeEntity(data: ['uuid' => 'm-1', 'isPublic' => true, 'lifecycle' => 'scheduled', 'title' => 'Raad']),
					$this->makeEntity(data: ['uuid' => 'm-2', 'isPublic' => true, 'lifecycle' => 'draft', 'title' => 'Concept']),
					$this->makeEntity(data: ['uuid' => 'm-3', 'isPublic' => true, 'lifecycle' => 'cancelled', 'title' => 'Vervallen']),
				]
			);

		$body = $this->controller->index(resource: 'events')->getData();
		self::assertSame(expected: 1, actual: $body['count']);
	}//end testEventsListsPublicMeetingsLeftDraft()

	/**
	 * The item endpoint of events applies the collection's predicate.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public function testShowEventByTheSameRule(): void {
		$this->storeBySchema(
			bySchema: [
				'meeting' => [
					'm-1' => ['uuid' => 'm-1', 'isPublic' => true, 'lifecycle' => 'closed'],
					'm-2' => ['uuid' => 'm-2', 'isPublic' => true, 'lifecycle' => 'draft'],
					'm-3' => ['uuid' => 'm-3', 'isPublic' => false, 'lifecycle' => 'closed'],
				],
			]
		);

		self::assertSame(expected: Http::STATUS_OK, actual: $this->controller->show(resource: 'events', id: 'm-1')->getStatus());
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $this->controller->show(resource: 'events', id: 'm-2')->getStatus());
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $this->controller->show(resource: 'events', id: 'm-3')->getStatus());
	}//end testShowEventByTheSameRule()

	/**
	 * REQ-ORI-005-S1: the events list needs no session. The list action is a
	 * public page without a CSRF token, so Nextcloud lets an anonymous GET
	 * through, and that GET answers 200 with the public meeting in it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-005-ori-endpoint-public-access
	 */
	public function testTheEventsListIsPublicAndAnswersAnonymously(): void {
		$method = new \ReflectionMethod(objectOrMethod: OriController::class, method: 'index');
		self::assertCount(expectedCount: 1, haystack: $method->getAttributes(PublicPage::class));
		self::assertCount(expectedCount: 1, haystack: $method->getAttributes(NoCSRFRequired::class));

		$this->objectService->method('findAll')->willReturn(
			[$this->makeEntity(data: ['uuid' => 'm-1', 'isPublic' => true, 'lifecycle' => 'scheduled', 'title' => 'Raad'])]
		);

		$response = $this->controller->index(resource: 'events');
		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: 1, actual: $response->getData()['count']);
		self::assertSame(expected: 'm-1', actual: $response->getData()['items'][0]['id']);
	}//end testTheEventsListIsPublicAndAnswersAnonymously()

	/**
	 * Agenda items of a public meeting are listed unless confidential; items of a
	 * draft meeting or of no meeting never are (REQ-ORI-008).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public function testAgendaItemsListFollowsItsMeeting(): void {
		$this->storeBySchema(
			bySchema: [
				'meeting' => [
					'open' => ['uuid' => 'open', 'isPublic' => true, 'lifecycle' => 'opened'],
					'draft' => ['uuid' => 'draft', 'isPublic' => true, 'lifecycle' => 'draft'],
				],
			]
		);
		$this->objectService->method('findAll')->willReturn(
			[
				$this->makeEntity(data: ['uuid' => 'a-1', 'meeting' => 'open', 'title' => 'Opening']),
				$this->makeEntity(data: ['uuid' => 'a-2', 'meeting' => 'open', 'confidentiality' => 'confidential', 'title' => 'Besloten']),
				$this->makeEntity(data: ['uuid' => 'a-3', 'meeting' => 'open', 'public' => false, 'title' => 'Niet openbaar']),
				$this->makeEntity(data: ['uuid' => 'a-4', 'meeting' => 'draft', 'title' => 'Concept']),
				$this->makeEntity(data: ['uuid' => 'a-5', 'title' => 'Los']),
				$this->makeEntity(data: ['uuid' => 'a-6', 'meeting' => 'gone', 'title' => 'Verweesd']),
			]
		);

		$body = $this->controller->index(resource: 'agendaitems')->getData();
		self::assertSame(expected: 1, actual: $body['count']);
	}//end testAgendaItemsListFollowsItsMeeting()

	/**
	 * The item endpoint of agendaitems applies the collection's predicate.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public function testShowAgendaItemByTheSameRule(): void {
		$this->storeBySchema(
			bySchema: [
				'meeting' => [
					'open' => ['uuid' => 'open', 'isPublic' => true, 'lifecycle' => 'adjourned'],
					'draft' => ['uuid' => 'draft', 'isPublic' => true, 'lifecycle' => 'draft'],
				],
				'agenda-item' => [
					'a-1' => ['uuid' => 'a-1', 'meeting' => 'open', 'confidentiality' => 'public'],
					'a-2' => ['uuid' => 'a-2', 'meeting' => 'open', 'confidentiality' => 'confidential'],
					'a-3' => ['uuid' => 'a-3', 'meeting' => 'draft'],
				],
			]
		);

		self::assertSame(expected: Http::STATUS_OK, actual: $this->controller->show(resource: 'agendaitems', id: 'a-1')->getStatus());
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $this->controller->show(resource: 'agendaitems', id: 'a-2')->getStatus());
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $this->controller->show(resource: 'agendaitems', id: 'a-3')->getStatus());
	}//end testShowAgendaItemByTheSameRule()

	/**
	 * A decision is gated on `isPublished`, not on `lifecycle` — an `internal` or
	 * `confidential` motion is withheld even when its lifecycle is terminal.
	 *
	 * @param string $isPublished The publication state under test.
	 *
	 * @return void
	 *
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	#[DataProvider('nonPublicDecisionProvider')]
	public function testShowWithholdsANonPublicDecision(string $isPublished): void {
		self::assertSame(
			expected: Http::STATUS_NOT_FOUND,
			actual: $this->showStatus(
				resource: 'motions',
				object: [
					'uuid'         => 'dec-1',
					'decisionType' => 'motion',
					'lifecycle'    => 'enacted',
					'isPublished'  => $isPublished,
					'title'        => 'Confidential land purchase',
				]
			)
		);

	}//end testShowWithholdsANonPublicDecision()

	/**
	 * The two non-public values of the Decision `isPublished` enum.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function nonPublicDecisionProvider(): array {
		return [
			'internal (the schema default)' => ['internal'],
			'confidential'                  => ['confidential'],
		];

	}//end nonPublicDecisionProvider()

	/**
	 * Positive control for the gate: a public motion IS served. Without this the
	 * suite would pass just as well if show() denied everything — which is exactly
	 * what the replaced isLifecycleBlocked() did to motions, since `published` is
	 * not a member of the Decision lifecycle enum.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	public function testShowServesAPublicMotion(): void {
		self::assertSame(
			expected: Http::STATUS_OK,
			actual: $this->showStatus(
				resource: 'motions',
				object: [
					'uuid'         => 'dec-2',
					'decisionType' => 'motion',
					'lifecycle'    => 'enacted',
					'isPublished'  => 'public',
					'title'        => 'Motie vreemd aan de orde van de dag',
				]
			)
		);

	}//end testShowServesAPublicMotion()

	/**
	 * Second positive control: `memberships` is deliberately ungated public reference
	 * data (NO_LIFECYCLE_GATE), and must keep passing through.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	public function testShowStillServesUngatedReferenceData(): void {
		self::assertSame(
			expected: Http::STATUS_OK,
			actual: $this->showStatus(resource: 'memberships', object: ['uuid' => 'm-1', 'role' => 'member'])
		);

	}//end testShowStillServesUngatedReferenceData()

	/**
	 * Third positive control: minutes DO declare `published` in their lifecycle
	 * enum, so a published report is served while a draft one is withheld.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	public function testShowServesPublishedMinutesAndWithholdsDrafts(): void {
		self::assertSame(
			expected: Http::STATUS_OK,
			actual: $this->showStatus(resource: 'reports', object: ['uuid' => 'm-1', 'lifecycle' => 'published', 'title' => 'Verslag'])
		);

	}//end testShowServesPublishedMinutesAndWithholdsDrafts()

	/**
	 * Draft minutes remain withheld — the behaviour isLifecycleBlocked() already
	 * had for this resource must not regress.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	public function testShowWithholdsDraftMinutes(): void {
		self::assertSame(
			expected: Http::STATUS_NOT_FOUND,
			actual: $this->showStatus(resource: 'reports', object: ['uuid' => 'm-2', 'lifecycle' => 'draft', 'title' => 'Concept'])
		);

	}//end testShowWithholdsDraftMinutes()

	/**
	 * A controller whose vote rule throws, to prove the ruled resources fail closed.
	 *
	 * @param \Throwable $error What the rule throws
	 *
	 * @return OriController
	 */
	private function controllerWithFailingVoteRule(\Throwable $error): OriController {
		$rule = $this->createMock(OriVotePublicationRule::class);
		$rule->method('votes')->willThrowException($error);
		$rule->method('vote')->willThrowException($error);
		$rule->method('voteEvents')->willThrowException($error);
		$rule->method('voteEvent')->willThrowException($error);

		return new OriController(
			$this->request,
			$this->config,
			$this->container,
			$this->logger,
			new OriSerializer(),
			$rule,
			$this->createMock(OriPersonPublicationRule::class),
		);
	}//end controllerWithFailingVoteRule()

	/**
	 * A vote rule that cannot read answers 500 on the list and by id, never a partial list.
	 *
	 * @return void
	 */
	public function testAFailingVoteRuleAnswers500(): void {
		$controller = $this->controllerWithFailingVoteRule(error: new \RuntimeException('store down'));
		$this->logger->expects($this->exactly(4))->method('error');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $controller->index(resource: 'votes')->getStatus());
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $controller->index(resource: 'voteevents')->getStatus());
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $controller->show(resource: 'votes', id: 'v-1')->getStatus());
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $controller->show(resource: 'voteevents', id: 'r-1')->getStatus());
	}//end testAFailingVoteRuleAnswers500()

	/**
	 * A vote the store reports as gone is not found by id.
	 *
	 * @return void
	 */
	public function testAVoteTheStoreCannotFindIsNotFound(): void {
		$controller = $this->controllerWithFailingVoteRule(error: new \OCP\AppFramework\Db\DoesNotExistException('gone'));

		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->show(resource: 'votes', id: 'v-1')->getStatus());
	}//end testAVoteTheStoreCannotFindIsNotFound()

	/**
	 * A resource with a lifecycle (reports) is listed only when published.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	public function testReportsListIsLifecycleFiltered(): void {
		$this->objectService->expects(self::once())->method('findAll')
			->with(
				self::callback(
					callback: fn (array $config): bool => ($config['filters']['lifecycle'] ?? null) === 'published'
						&& $config['filters']['schema'] === 'minutes'
				)
			)
			->willReturn([$this->makeEntity(data: ['uuid' => 'min-1', 'lifecycle' => 'published', 'title' => 'Notulen'])]);

		self::assertSame(expected: 1, actual: $this->controller->index(resource: 'reports')->getData()['count']);
	}//end testReportsListIsLifecycleFiltered()

	/**
	 * A public motion asked for as an amendment is not found: the discriminator holds on the detail endpoint.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/motion-amendment/spec.md
	 */
	public function testShowWithholdsAMotionAskedForAsAnAmendment(): void {
		self::assertSame(
			expected: Http::STATUS_NOT_FOUND,
			actual: $this->showStatus(
				resource: 'amendments',
				object: ['uuid' => 'dec-2', 'decisionType' => 'motion', 'lifecycle' => 'enacted', 'isPublished' => 'public']
			)
		);
	}//end testShowWithholdsAMotionAskedForAsAnAmendment()
}//end class
