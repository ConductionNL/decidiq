<?php

/**
 * Unit tests for DecisionRequestedListener.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/decidesk-decision-events/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Listener;

use OCA\Decidiq\Event\DecisionRequestedEvent;
use OCA\Decidiq\Listener\DecisionRequestedListener;
use OCA\Decidiq\Service\DecisionIntegrationService;
use OCA\OpenRegister\Service\Lifecycle\KeepLifecycleStatesScope;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The listener maps a DecisionRequestedEvent onto createDecision(). The
 * delegation context MUST travel with it: dossiq sends the ask itself as
 * `context.question`, and createDecision() derives the schema-required `text`
 * from it. Dropping the context left flow-raised decisions without a text,
 * schema-invalid from birth (observed live: decision 7f2dc8f4).
 *
 *
 * @spec openspec/specs/decidesk-decision-events/spec.md
 */
#[CoversClass(\OCA\Decidiq\Listener\DecisionRequestedListener::class)]
#[UsesClass(\OCA\Decidiq\Event\DecisionRequestedEvent::class)]
class DecisionRequestedListenerTest extends TestCase {

	/**
	 * The listener forwards subject/provenance fields, recognised body fields
	 * AND the delegation context onto createDecision(), then writes the
	 * resolved decisionId back onto the event.
	 *
	 * @spec openspec/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testHandleForwardsDelegationContext(): void {
		$event = new DecisionRequestedEvent(
			sourceApp: 'dossiq',
			subjectRegister: 'dossiq',
			subjectSchema: 'case',
			subjectId: 'case-9',
			subjectLabel: 'Vergunning Hoofdstraat 12',
			decisionType: 'advice',
			actorId: 'alice',
			payload: [
				'title' => 'Vergunning Hoofdstraat 12',
				'context' => [
					'question' => 'Kan de vergunning worden verleend?',
					'advisor' => 'jan',
				],
			],
			externalReference: 'case-9',
		);

		$captured = null;
		$integration = $this->createMock(DecisionIntegrationService::class);
		$integration->method('createDecision')->willReturnCallback(
			function (array $decisionData) use (&$captured): array {
				$captured = $decisionData;
				return ['success' => true, 'decisionId' => 'dec-1', 'created' => true];
			}
		);

		$listener = new DecisionRequestedListener(
			integrationService: $integration,
			logger: $this->createMock(LoggerInterface::class),
		);

		$listener->handle($event);

		self::assertIsArray($captured);
		self::assertSame('advice', $captured['decisionType']);
		self::assertSame('dossiq', $captured['sourceApp']);
		self::assertSame(
			['question' => 'Kan de vergunning worden verleend?', 'advisor' => 'jan'],
			$captured['context'] ?? null,
			'The delegation context must reach createDecision(), or the derived text has nothing to derive from'
		);
		self::assertTrue($event->isHandled());
		self::assertSame('dec-1', $event->getDecisionId());

	}//end testHandleForwardsDelegationContext()

	/**
	 * A record block in the payload reaches createDecision() as `record`.
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testHandleForwardsTheRecordBlock(): void {
		$record = [
			'besluittype' => 'https://ztc.example/besluittypen/1',
			'responsibleOrganisation' => '002220647',
		];
		$event = new DecisionRequestedEvent(
			sourceApp: 'dossiq',
			subjectRegister: 'dossiq',
			subjectSchema: 'case',
			subjectId: 'case-9',
			decisionType: 'zgw-besluit',
			actorId: 'alice',
			payload: ['title' => 'Vergunning verleend', 'decisionDate' => '2026-11-20', 'record' => $record],
			externalReference: 'besluit-1',
		);

		$captured = null;
		$integration = $this->createMock(type: DecisionIntegrationService::class);
		$integration->method('createDecision')->willReturnCallback(
			function (array $decisionData) use (&$captured): array {
				$captured = $decisionData;
				return ['success' => true, 'decisionId' => 'dec-3', 'created' => true];
			}
		);

		(new DecisionRequestedListener(
			integrationService: $integration,
			logger: $this->createMock(type: LoggerInterface::class),
		))->handle($event);

		self::assertIsArray(actual: $captured);
		self::assertSame(expected: $record, actual: $captured['record'] ?? null);
		self::assertSame(expected: '2026-11-20', actual: $captured['decisionDate']);
		self::assertTrue(condition: $event->isHandled());

	}//end testHandleForwardsTheRecordBlock()

	/**
	 * The governance body the delegating app names reaches createDecision(),
	 * so its domain policy governs the decision (decision 30 Nov 2026: a gate
	 * approval dossiq raised named none and resolved to the restricted domain).
	 * A blank one is not forwarded.
	 *
	 * @spec openspec/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testHandleForwardsTheGovernanceBody(): void {
		$captured = [];
		$integration = $this->createMock(type: DecisionIntegrationService::class);
		$integration->method('createDecision')->willReturnCallback(
			function (array $decisionData) use (&$captured): array {
				$captured[] = $decisionData;
				return ['success' => true, 'decisionId' => 'dec-4', 'created' => true];
			}
		);
		$listener = new DecisionRequestedListener(
			integrationService: $integration,
			logger: $this->createMock(type: LoggerInterface::class),
		);

		foreach ([' body-ops-1 ', '  '] as $body) {
			$listener->handle(new DecisionRequestedEvent(
				sourceApp: 'dossiq',
				subjectRegister: 'dossiq',
				subjectSchema: 'case',
				subjectId: 'case-9',
				decisionType: 'zgw-besluit',
				actorId: 'alice',
				payload: ['governanceBody' => $body],
				externalReference: 'case-9',
			));
		}

		self::assertSame(expected: 'body-ops-1', actual: $captured[0]['governanceBody'] ?? null);
		self::assertArrayNotHasKey(key: 'governanceBody', array: $captured[1]);

	}//end testHandleForwardsTheGovernanceBody()

	/**
	 * A payload without a context array forwards no context key at all — the
	 * service falls back to its documented source-naming sentence.
	 *
	 * @spec openspec/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testHandleWithoutContextForwardsNone(): void {
		$event = new DecisionRequestedEvent(
			sourceApp: 'dossiq',
			subjectRegister: 'dossiq',
			subjectSchema: 'case',
			subjectId: 'case-42',
			decisionType: 'bezwaar-decision',
			actorId: 'alice',
			payload: [],
			externalReference: 'case-42',
		);

		$captured = null;
		$integration = $this->createMock(DecisionIntegrationService::class);
		$integration->method('createDecision')->willReturnCallback(
			function (array $decisionData) use (&$captured): array {
				$captured = $decisionData;
				return ['success' => true, 'decisionId' => 'dec-2', 'created' => true];
			}
		);

		$listener = new DecisionRequestedListener(
			integrationService: $integration,
			logger: $this->createMock(LoggerInterface::class),
		);

		$listener->handle($event);

		self::assertIsArray($captured);
		self::assertArrayNotHasKey('context', $captured);

	}//end testHandleWithoutContextForwardsNone()

	/**
	 * A record of a decision already taken is created inside OpenRegister's
	 * KeepLifecycleStatesScope, so its `decided` state is not refused as a
	 * non-initial start; a request without a record is created outside it.
	 * Observed live: every ZGW besluit dossiq's BRC raised answered 503.
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testOnlyARecordIsCreatedInsideTheKeepStatesScope(): void {
		$scopes = [];
		$integration = $this->createMock(type: DecisionIntegrationService::class);
		$integration->method('createDecision')->willReturnCallback(
			function () use (&$scopes): array {
				$scopes[] = KeepLifecycleStatesScope::isActive();
				return ['success' => true, 'decisionId' => 'dec-5', 'created' => true];
			}
		);
		$listener = new DecisionRequestedListener(
			integrationService: $integration,
			logger: $this->createMock(type: LoggerInterface::class),
		);

		$payloads = [
			['title' => 'Vergunning verleend', 'decisionDate' => '2026-11-20', 'record' => ['besluittype' => 'https://ztc.example/besluittypen/1']],
			['title' => 'Kan de vergunning worden verleend?'],
		];
		foreach ($payloads as $payload) {
			$event = new DecisionRequestedEvent(
				sourceApp: 'dossiq',
				subjectRegister: 'dossiq',
				subjectSchema: 'case',
				subjectId: 'case-9',
				decisionType: 'zgw-besluit',
				actorId: 'alice',
				payload: $payload,
				externalReference: 'besluit-1',
			);
			$listener->handle($event);
			self::assertSame(expected: 'dec-5', actual: $event->getDecisionId());
		}

		self::assertSame(expected: [true, false], actual: $scopes);
		self::assertFalse(condition: KeepLifecycleStatesScope::isActive(), message: 'The scope must end with the create');

	}//end testOnlyARecordIsCreatedInsideTheKeepStatesScope()

	/**
	 * A refused record create still ends the scope and leaves the event unhandled.
	 *
	 * @spec openspec/changes/archive/2026-11-29-a-zgw-besluit-is-a-taken-decision/specs/decidesk-decision-events/spec.md
	 *
	 * @return void
	 */
	public function testARefusedRecordCreateEndsTheScopeUnhandled(): void {
		$integration = $this->createMock(type: DecisionIntegrationService::class);
		$integration->method('createDecision')->willThrowException(new \RuntimeException('refused'));
		$event = new DecisionRequestedEvent(
			sourceApp: 'dossiq',
			subjectRegister: 'dossiq',
			subjectSchema: 'case',
			subjectId: 'case-9',
			decisionType: 'zgw-besluit',
			actorId: 'alice',
			payload: ['title' => 'Vergunning verleend', 'record' => ['besluittype' => 'https://ztc.example/besluittypen/1']],
			externalReference: 'besluit-1',
		);

		(new DecisionRequestedListener(
			integrationService: $integration,
			logger: $this->createMock(type: LoggerInterface::class),
		))->handle($event);

		self::assertFalse(condition: $event->isHandled());
		self::assertFalse(condition: KeepLifecycleStatesScope::isActive());

	}//end testARefusedRecordCreateEndsTheScopeUnhandled()

	/**
	 * Any other event is ignored: nothing is created and nothing is logged.
	 *
	 * @return void
	 */
	public function testAnyOtherEventIsIgnored(): void {
		$integration = $this->createMock(DecisionIntegrationService::class);
		$integration->expects(self::never())->method('createDecision');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method(self::anything());

		(new DecisionRequestedListener(integrationService: $integration, logger: $logger))->handle(new Event());
	}//end testAnyOtherEventIsIgnored()
}//end class
