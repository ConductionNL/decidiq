<?php

/**
 * Unit tests for the governance domain a meeting's stage gates use.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/meeting-workflow/spec.md#requirement-req-mwf-002-domain-specific-workflow-presets
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Lifecycle\MeetingTransitionGuard;
use OCA\Decidiq\Service\GovernanceScopeGuard;
use OCA\Decidiq\Service\MeetingCostService;
use OCA\Decidiq\Service\MeetingService;
use OCA\Decidiq\Service\WorkflowService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The meeting's governance body decides which workflow preset applies, so a
 * council chair can pause and adjourn while an operational team cannot.
 *
 * @spec openspec/specs/meeting-workflow/spec.md#requirement-req-mwf-002-domain-specific-workflow-presets
 */
class MeetingDomainFromBodyTest extends TestCase {

	/**
	 * The stage actions offered for an opened meeting of a body, with the real workflow presets.
	 *
	 * @param array<string, mixed>|null $body    The governance body, null when it cannot be read
	 * @param array<string, mixed>      $meeting Extra meeting fields
	 *
	 * @return list<string>
	 */
	private function actionsFor(?array $body, array $meeting = ['governanceBody' => 'body-1']): array {
		$objectService = $this->createMock(type: ObjectServiceInterface::class);
		$objectService->method('find')->willReturnCallback(
			function (...$args) use ($body, $meeting) {
				$id = ($args['id'] ?? $args[0]);
				if ($id === 'meeting-1') {
					return $this->entity(data: ['lifecycle' => 'opened'] + $meeting);
				}

				if ($body === null) {
					throw new RuntimeException('not readable');
				}

				return $this->entity(data: $body);
			}
		);
		$scopeGuard = $this->createMock(type: GovernanceScopeGuard::class);
		$scopeGuard->method('isInBodyScope')->willReturn(true);
		$logger = $this->createMock(type: LoggerInterface::class);

		$service = new MeetingService(
			container: $this->createMock(type: ContainerInterface::class),
			logger: $logger,
			workflowService: new WorkflowService(),
			transitionGuard: $this->createMock(type: MeetingTransitionGuard::class),
			meetingCostService: new MeetingCostService(logger: $logger, objectService: $objectService),
			scopeGuard: $scopeGuard,
			objectService: $objectService,
		);

		return $service->availableActionsFor(meetingId: 'meeting-1', userId: 'chair-uid')['actions'];

	}//end actionsFor()

	/**
	 * An entity double answering with the given object.
	 *
	 * @param array<string, mixed> $data The object
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data): ObjectEntity {
		$entity = $this->createMock(type: ObjectEntity::class);
		$entity->method('getObject')->willReturn($data);
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;

	}//end entity()

	/**
	 * Bodies and the stage actions an opened meeting of theirs offers.
	 *
	 * @return array<string, array{0: array<string, mixed>|null, 1: list<string>}>
	 */
	public static function bodies(): array {
		return [
			'legislative domain pauses and adjourns' => [['domain' => 'legislative'], ['pause', 'adjourn', 'close']],
			'a council in a municipality is legislative' => [['domain' => 'municipality', 'bodyType' => 'legislative'], ['pause', 'adjourn', 'close']],
			'an association adjourns only' => [['domain' => 'association'], ['adjourn', 'close']],
			'an executive board is corporate' => [['domain' => 'municipality', 'bodyType' => 'executive-board'], ['close']],
			'operations domain neither' => [['domain' => 'operations', 'bodyType' => 'legislative'], ['close']],
			'a body naming no preset is restricted' => [['domain' => 'municipality', 'bodyType' => 'advisory-body'], ['close']],
			'an unreadable body is restricted' => [null, ['close']],
			'the workflowTemplate wins over the domain' => [['domain' => 'legislative', 'workflowTemplate' => 'association'], ['adjourn', 'close']],
			'the workflowTemplate wins over the body type' => [
				['domain' => 'municipality', 'bodyType' => 'legislative', 'workflowTemplate' => 'corporate'],
				['close'],
			],
			'a workflowTemplate that is no preset falls back to the domain' => [
				['domain' => 'legislative', 'workflowTemplate' => 'custom'],
				['pause', 'adjourn', 'close'],
			],
		];

	}//end bodies()

	/**
	 * The body's domain, else its type, picks the preset.
	 *
	 * @param array<string, mixed>|null $body     The governance body
	 * @param list<string>              $expected The actions offered
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-workflow/spec.md#requirement-req-mwf-002-domain-specific-workflow-presets
	 */
	#[DataProvider('bodies')]
	public function testTheBodyPicksTheWorkflowPreset(?array $body, array $expected): void {
		self::assertSame(expected: $expected, actual: $this->actionsFor(body: $body));

	}//end testTheBodyPicksTheWorkflowPreset()

	/**
	 * A meeting without a body keeps the operations preset; a domain on the meeting wins.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/meeting-workflow/spec.md#requirement-req-mwf-002-domain-specific-workflow-presets
	 */
	public function testAMeetingWithoutABodyOrWithItsOwnDomain(): void {
		self::assertSame(expected: ['close'], actual: $this->actionsFor(body: null, meeting: []));
		self::assertSame(
			expected: ['pause', 'adjourn', 'close'],
			actual: $this->actionsFor(body: ['domain' => 'operations'], meeting: ['governanceBody' => 'body-1', 'domain' => 'legislative'])
		);

	}//end testAMeetingWithoutABodyOrWithItsOwnDomain()

	/**
	 * A body without a workflowTemplate gets the template its domain names.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governance-bodies/spec.md#scenario-req-gbd-001-s1-set-workflowtemplate-on-body-creation
	 */
	public function testABodyWithoutATemplateFollowsItsDomain(): void {
		self::assertSame(expected: ['pause', 'adjourn', 'close'], actual: $this->actionsFor(body: ['domain' => 'legislative']));

	}//end testABodyWithoutATemplateFollowsItsDomain()

	/**
	 * A meeting of a body whose template was changed to association follows the association preset.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/governance-bodies/spec.md#scenario-req-gbd-001-s2-custom-workflowtemplate-override
	 */
	public function testAMeetingFollowsItsBodysChangedTemplate(): void {
		self::assertSame(
			expected: ['adjourn', 'close'],
			actual: $this->actionsFor(body: ['domain' => 'legislative', 'workflowTemplate' => 'association'])
		);

	}//end testAMeetingFollowsItsBodysChangedTemplate()
}//end class
