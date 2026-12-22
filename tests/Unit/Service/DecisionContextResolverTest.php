<?php

/**
 * Unit tests for DecisionContextResolver::resolveDomain().
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/decision-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Decidiq\Lifecycle\DecisionTransitionGuard;
use OCA\Decidiq\Service\DecisionContextResolver;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Regression tests for #1291: the governance domain is read off the
 * governance BODY (the only schema that declares `domain`) and falls back to
 * the restricted default-deny policy, never to the permissive `operations`.
 *
 * @spec openspec/specs/decision-management/spec.md
 */
class DecisionContextResolverTest extends TestCase {

	/**
	 * Resolver under test.
	 *
	 * @var DecisionContextResolver
	 */
	private DecisionContextResolver $resolver;

	/**
	 * Mock OpenRegister ObjectService.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->resolver = new DecisionContextResolver(logger: $this->createMock(originalClassName: LoggerInterface::class));

	}//end setUp()

	/**
	 * Build an ObjectEntity mock that serializes to the given array.
	 *
	 * @param array<string, mixed> $data Object payload
	 *
	 * @return ObjectEntity&MockObject
	 */
	private function entity(array $data): ObjectEntity&MockObject {
		$entity = $this->createMock(originalClassName: ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;

	}//end entity()

	/**
	 * Wire `find()` to serve governance bodies keyed by id; any other lookup
	 * (or an unknown id) returns null.
	 *
	 * @param array<string, array<string, mixed>> $bodies Body payloads keyed by id
	 *
	 * @return void
	 */
	private function wireBodies(array $bodies): void {
		$this->objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use ($bodies) {
				$schema = $options?->schema;
				if ($schema !== 'governance-body' || isset($bodies[$id]) === false) {
					return null;
				}

				return $this->entity(data: $bodies[$id]);
			}
		);

	}//end wireBodies()

	/**
	 * Each policy domain declared on the meeting's governance body is returned
	 * verbatim — before #1291 every one of these resolved to `operations`.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function bodyDomainProvider(): array {
		return [
			'legislative' => ['legislative'],
			'association' => ['association'],
			'corporate' => ['corporate'],
			'operations' => ['operations'],
			'citizen' => ['citizen'],
		];

	}//end bodyDomainProvider()

	/**
	 * The domain comes from the governance body linked through the meeting.
	 *
	 * @param string $domain The body's declared domain
	 *
	 * @dataProvider bodyDomainProvider
	 *
	 * @return void
	 */
	public function testDomainIsReadFromTheMeetingsGovernanceBody(string $domain): void {
		$this->wireBodies(bodies: ['body-1' => ['id' => 'body-1', 'domain' => $domain]]);

		$resolved = $this->resolver->resolveDomain(
			objectService: $this->objectService,
			decision: ['id' => 'dec-1', 'meeting' => 'meet-1'],
			meeting: ['id' => 'meet-1', 'governanceBody' => 'body-1'],
		);

		self::assertSame(expected: $domain, actual: $resolved);

	}//end testDomainIsReadFromTheMeetingsGovernanceBody()

	/**
	 * A standalone decision carrying its own governanceBody resolves through
	 * it, and it wins over the meeting's body — the same precedence
	 * resolveGovernanceBodyId() uses for the process-template override, so the
	 * domain and the override always describe the same body.
	 *
	 * @return void
	 */
	public function testDecisionGovernanceBodyTakesPrecedenceLikeThePolicyOverride(): void {
		$this->wireBodies(
			bodies: [
				'body-dec' => ['id' => 'body-dec', 'domain' => 'corporate'],
				'body-meet' => ['id' => 'body-meet', 'domain' => 'legislative'],
			]
		);

		$decision = ['id' => 'dec-1', 'governanceBody' => 'body-dec'];
		$meeting = ['id' => 'meet-1', 'governanceBody' => 'body-meet'];

		self::assertSame(
			expected: 'corporate',
			actual: $this->resolver->resolveDomain(objectService: $this->objectService, decision: $decision, meeting: $meeting)
		);
		self::assertSame(
			expected: 'body-dec',
			actual: $this->resolver->resolveGovernanceBodyId(decision: $decision, meeting: $meeting)
		);
		self::assertSame(
			expected: 'corporate',
			actual: $this->resolver->resolveDomain(objectService: $this->objectService, decision: $decision, meeting: null)
		);

	}//end testDecisionGovernanceBodyTakesPrecedenceLikeThePolicyOverride()

	/**
	 * A relation-shaped body reference (`{id: ...}`) resolves the same way.
	 *
	 * @return void
	 */
	public function testRelationShapedBodyReferenceResolves(): void {
		$this->wireBodies(bodies: ['body-1' => ['id' => 'body-1', 'domain' => 'legislative']]);

		$resolved = $this->resolver->resolveDomain(
			objectService: $this->objectService,
			decision: ['id' => 'dec-1'],
			meeting: ['id' => 'meet-1', 'governanceBody' => ['id' => 'body-1']],
		);

		self::assertSame(expected: 'legislative', actual: $resolved);

	}//end testRelationShapedBodyReferenceResolves()

	/**
	 * `domain` written onto the decision or meeting is ignored: neither schema
	 * declares it, and honouring it would let a writer downgrade the policy.
	 *
	 * @return void
	 */
	public function testUndeclaredDomainOnDecisionAndMeetingIsIgnored(): void {
		$this->wireBodies(bodies: ['body-1' => ['id' => 'body-1', 'domain' => 'legislative']]);

		$withBody = $this->resolver->resolveDomain(
			objectService: $this->objectService,
			decision: ['id' => 'dec-1', 'domain' => 'operations'],
			meeting: ['id' => 'meet-1', 'domain' => 'operations', 'governanceBody' => 'body-1'],
		);
		self::assertSame(expected: 'legislative', actual: $withBody);

		$withoutBody = $this->resolver->resolveDomain(
			objectService: $this->objectService,
			decision: ['id' => 'dec-1', 'domain' => 'operations'],
			meeting: ['id' => 'meet-1', 'domain' => 'operations'],
		);
		self::assertSame(expected: DecisionContextResolver::UNRESOLVED_DOMAIN, actual: $withoutBody);

	}//end testUndeclaredDomainOnDecisionAndMeetingIsIgnored()

	/**
	 * No linked body at all: restricted, and no lookup is attempted.
	 *
	 * @return void
	 */
	public function testNoGovernanceBodyFallsBackToRestricted(): void {
		$this->objectService->expects($this->never())->method('find');

		self::assertSame(
			expected: DecisionContextResolver::UNRESOLVED_DOMAIN,
			actual: $this->resolver->resolveDomain(objectService: $this->objectService, decision: ['id' => 'dec-1'], meeting: null)
		);
		self::assertSame(
			expected: DecisionContextResolver::UNRESOLVED_DOMAIN,
			actual: $this->resolver->resolveDomain(
				objectService: $this->objectService,
				decision: ['id' => 'dec-1', 'governanceBody' => ''],
				meeting: ['id' => 'meet-1', 'governanceBody' => null]
			)
		);

	}//end testNoGovernanceBodyFallsBackToRestricted()

	/**
	 * A body the session user cannot read (find() returns null) falls back to
	 * restricted.
	 *
	 * @return void
	 */
	public function testUnreadableBodyFallsBackToRestricted(): void {
		$this->wireBodies(bodies: []);

		$resolved = $this->resolver->resolveDomain(
			objectService: $this->objectService,
			decision: ['id' => 'dec-1'],
			meeting: ['id' => 'meet-1', 'governanceBody' => 'body-gone'],
		);

		self::assertSame(expected: DecisionContextResolver::UNRESOLVED_DOMAIN, actual: $resolved);

	}//end testUnreadableBodyFallsBackToRestricted()

	/**
	 * A deleted body (find() throws DoesNotExistException) falls back to
	 * restricted.
	 *
	 * @return void
	 */
	public function testMissingBodyFallsBackToRestricted(): void {
		$this->objectService->method('find')->willThrowException(new DoesNotExistException('gone'));

		$resolved = $this->resolver->resolveDomain(
			objectService: $this->objectService,
			decision: ['id' => 'dec-1', 'governanceBody' => 'body-gone'],
			meeting: null,
		);

		self::assertSame(expected: DecisionContextResolver::UNRESOLVED_DOMAIN, actual: $resolved);

	}//end testMissingBodyFallsBackToRestricted()

	/**
	 * A body without a usable domain value falls back to restricted.
	 *
	 * @return void
	 */
	public function testBodyWithoutDomainFallsBackToRestricted(): void {
		$this->wireBodies(
			bodies: [
				'no-domain' => ['id' => 'no-domain'],
				'empty' => ['id' => 'empty', 'domain' => ''],
				'not-a-string' => ['id' => 'not-a-string', 'domain' => ['operations']],
			]
		);

		foreach (['no-domain', 'empty', 'not-a-string'] as $bodyId) {
			self::assertSame(
				expected: DecisionContextResolver::UNRESOLVED_DOMAIN,
				actual: $this->resolver->resolveDomain(
					objectService: $this->objectService,
					decision: ['id' => 'dec-1', 'governanceBody' => $bodyId],
					meeting: null
				),
				message: "Body '$bodyId' should resolve to the restricted fallback."
			);
		}

	}//end testBodyWithoutDomainFallsBackToRestricted()

	/**
	 * Wire `find()` to serve bodies and decision templates keyed by id.
	 *
	 * @param array<string, array<string, mixed>> $bodies    Body payloads keyed by id
	 * @param array<string, array<string, mixed>> $templates Template payloads keyed by id
	 *
	 * @return void
	 */
	private function wireBodiesAndTemplates(array $bodies, array $templates): void {
		$this->objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use ($bodies, $templates) {
				$rows = match ($options?->schema) {
					'governance-body' => $bodies,
					'decision-template' => $templates,
					default => [],
				};
				if (isset($rows[$id]) === false) {
					return null;
				}

				return $this->entity(data: $rows[$id]);
			}
		);

	}//end wireBodiesAndTemplates()

	/**
	 * A readable body that names no domain takes the template's lifecycle
	 * domain (REQ-DCDH-011); a body that names one keeps it; an unknown
	 * template value, an unreadable template or none stays restricted.
	 *
	 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md#requirement-req-dcdh-011-a-decision-template-carries-its-decisions-kind-and-default-lifecycle-domain
	 *
	 * @return void
	 */
	public function testSilentBodyTakesTheTemplatesLifecycleDomain(): void {
		$this->wireBodiesAndTemplates(
			bodies: [
				'silent' => ['id' => 'silent'],
				'named' => ['id' => 'named', 'domain' => 'corporate'],
			],
			templates: [
				'tpl-legislative' => ['id' => 'tpl-legislative', 'context' => 'legislative'],
				'tpl-unknown' => ['id' => 'tpl-unknown', 'context' => 'municipality'],
				'tpl-none' => ['id' => 'tpl-none'],
			]
		);

		$cases = [
			['silent', 'tpl-legislative', 'legislative'],
			['named', 'tpl-legislative', 'corporate'],
			['silent', 'tpl-unknown', DecisionContextResolver::UNRESOLVED_DOMAIN],
			['silent', 'tpl-none', DecisionContextResolver::UNRESOLVED_DOMAIN],
			['silent', 'tpl-unreadable', DecisionContextResolver::UNRESOLVED_DOMAIN],
			['silent', null, DecisionContextResolver::UNRESOLVED_DOMAIN],
			['unreadable-body', 'tpl-legislative', DecisionContextResolver::UNRESOLVED_DOMAIN],
		];
		foreach ($cases as [$bodyId, $templateId, $expected]) {
			self::assertSame(
				expected: $expected,
				actual: $this->resolver->resolveDomain(
					objectService: $this->objectService,
					decision: ['id' => 'dec-1', 'governanceBody' => $bodyId, 'type' => $templateId],
					meeting: null
				),
				message: "Body '$bodyId' with template '" . (string) $templateId . "'."
			);
		}

	}//end testSilentBodyTakesTheTemplatesLifecycleDomain()

	/**
	 * A template lookup that throws (no read rights, a broken register) is
	 * treated as no template: a silent body stays restricted and the error
	 * does not escape (REQ-DCDH-011).
	 *
	 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md#requirement-req-dcdh-011-a-decision-template-carries-its-decisions-kind-and-default-lifecycle-domain
	 *
	 * @return void
	 */
	public function testATemplateLookupThatThrowsStaysRestricted(): void {
		$this->objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) {
				if ($options?->schema === 'decision-template') {
					throw new \RuntimeException('no read rights on the template');
				}

				return $this->entity(data: ['id' => $id]);
			}
		);

		self::assertSame(
			expected: DecisionContextResolver::UNRESOLVED_DOMAIN,
			actual: $this->resolver->resolveDomain(
				objectService: $this->objectService,
				decision: ['id' => 'dec-1', 'governanceBody' => 'silent', 'type' => 'tpl-legislative'],
				meeting: null
			)
		);

	}//end testATemplateLookupThatThrowsStaysRestricted()

	/**
	 * The fallback value, and body presets outside the policy table, map to
	 * the guard's restricted default-deny policy, never to `operations`.
	 *
	 * @return void
	 */
	public function testFallbackAndUnknownPresetsGetTheRestrictedPolicy(): void {
		$guard = new DecisionTransitionGuard();
		$operations = $guard->getDomainPolicy(domain: 'operations');
		$legislative = $guard->getDomainPolicy(domain: 'legislative');

		foreach ([DecisionContextResolver::UNRESOLVED_DOMAIN, 'municipal', 'water-board'] as $domain) {
			$policy = $guard->getDomainPolicy(domain: $domain);
			self::assertNotSame(expected: $operations, actual: $policy, message: "'$domain' must not get the operations policy.");
			self::assertTrue(condition: $policy['quorumEnforced']);
			self::assertFalse(condition: $policy['allowDecideWithoutVote']);
			self::assertSame(expected: $legislative['chairOnlyTransitions'], actual: $policy['chairOnlyTransitions']);
		}

	}//end testFallbackAndUnknownPresetsGetTheRestrictedPolicy()

	/**
	 * The decision is read as the caller: OpenRegister's find() with RBAC and
	 * multitenancy left on. DecisionAuthorityController::show relies on it to
	 * answer 404 for a decision the caller may not read (gate-7 exemption).
	 *
	 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md#requirement-the-decisions-leaf-says-whether-the-drafter-may-take-the-decision
	 *
	 * @return void
	 */
	public function testTheDecisionIsReadWithTheCallersRights(): void {
		$this->objectService->expects($this->once())->method('find')
			->with(
				'd-1',
				$this->callback(callback: static fn (ObjectFindOptions $options): bool => $options->register === 'decidiq' && $options->schema === 'decision'),
				true,
				true
			)
			->willReturn($this->entity(data: ['id' => 'd-1']));

		self::assertSame(expected: ['id' => 'd-1'], actual: $this->resolver->loadDecision(objectService: $this->objectService, decisionId: 'd-1'));

	}//end testTheDecisionIsReadWithTheCallersRights()

	/**
	 * A decision OpenRegister will not show the caller is no decision.
	 *
	 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md#requirement-the-decisions-leaf-says-whether-the-drafter-may-take-the-decision
	 *
	 * @return void
	 */
	public function testADecisionTheCallerCannotReadIsNull(): void {
		$this->objectService->method('find')->willThrowException(new DoesNotExistException('not permitted'));

		self::assertNull(actual: $this->resolver->loadDecision(objectService: $this->objectService, decisionId: 'd-x'));

	}//end testADecisionTheCallerCannotReadIsNull()

	/**
	 * A linked meeting that does not exist, thrown or null, resolves to null;
	 * a found one is its serialised array.
	 *
	 * @return void
	 */
	public function testLinkedMeetingLookup(): void {
		$this->objectService->method('find')->willReturnCallback(
			fn (int|string $id): ?ObjectEntity => match ($id) {
				'gone' => throw new DoesNotExistException('gone'),
				'found' => $this->entity(['id' => 'found', 'title' => 'Raad']),
				default => null,
			}
		);

		self::assertNull($this->resolver->resolveLinkedMeeting(objectService: $this->objectService, decision: ['meeting' => 'gone']));
		self::assertNull($this->resolver->resolveLinkedMeeting(objectService: $this->objectService, decision: ['meeting' => ['id' => 'missing']]));
		self::assertNull($this->resolver->resolveLinkedMeeting(objectService: $this->objectService, decision: []));
		self::assertSame(
			['id' => 'found', 'title' => 'Raad'],
			$this->resolver->resolveLinkedMeeting(objectService: $this->objectService, decision: ['relations' => ['Meeting' => ['found']]])
		);
	}//end testLinkedMeetingLookup()

	/**
	 * A chair participant that does not exist is null; a null lookup is also logged.
	 *
	 * @return void
	 */
	public function testChairParticipantLookupFailures(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'Decidiq DecisionLifecycleService: chair participant not found',
			['chairParticipantId' => 'p-missing']
		);
		$resolver = new DecisionContextResolver(logger: $logger);
		$this->objectService->method('find')->willReturnCallback(
			static fn (int|string $id): ?ObjectEntity => ($id === 'p-gone' ? throw new DoesNotExistException('gone') : null)
		);

		self::assertNull($resolver->resolveChairUserId(objectService: $this->objectService, meeting: ['chair' => 'p-gone']));
		self::assertNull($resolver->resolveChairUserId(objectService: $this->objectService, meeting: ['chair' => ['id' => 'p-missing']]));
		self::assertNull($resolver->resolveChairUserId(objectService: $this->objectService, meeting: null));
	}//end testChairParticipantLookupFailures()

	/**
	 * The chair's Nextcloud uid is the participant's nextcloudUserId, and its owner when none is set.
	 *
	 * @return void
	 */
	public function testChairUserIdPrefersNextcloudUserIdOverOwner(): void {
		$both  = $this->entity(data: ['nextcloudUserId' => 'chair-uid', 'owner' => 'owner-uid']);
		$owner = $this->entity(data: ['owner' => 'owner-uid']);
		$this->objectService->method('find')->willReturnOnConsecutiveCalls($both, $owner);

		$bothUid  = $this->resolver->resolveChairUserId(objectService: $this->objectService, meeting: ['chair' => 'p-both']);
		$ownerUid = $this->resolver->resolveChairUserId(objectService: $this->objectService, meeting: ['chair' => 'p-owner']);

		self::assertSame(expected: 'chair-uid', actual: $bothUid);
		self::assertSame(expected: 'owner-uid', actual: $ownerUid);
	}//end testChairUserIdPrefersNextcloudUserIdOverOwner()
}//end class
