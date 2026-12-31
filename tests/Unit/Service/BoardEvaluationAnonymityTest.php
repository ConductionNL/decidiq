<?php

/**
 * Unit tests for the anonymity of a board self-evaluation response and the
 * completion roster kept beside it (board-self-evaluation REQ-EVAL-003).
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
 * @spec openspec/specs/board-self-evaluation/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\BoardEvaluationResponseService;
use OCA\Decidiq\Service\ParticipantUuidLookup;
use OCA\Decidiq\Tests\Support\LegacyObjectArgs;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The stored response carries no member identity; the roster on the
 * evaluation counts who responded without pointing at an answer.
 */
final class BoardEvaluationAnonymityTest extends TestCase {

	/**
	 * Every object handed to saveObject(), in order.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The evaluation as the store holds it.
	 *
	 * @var array<string, mixed>
	 */
	private array $evaluation = [];

	/**
	 * Build the service over an evaluation with 7 invited members, 3 of whom responded.
	 *
	 * @return BoardEvaluationResponseService
	 */
	private function service(): BoardEvaluationResponseService {
		$this->evaluation = [
			'id' => 'eval-1',
			'lifecycle' => 'open',
			'invitedParticipantIds' => ['p-1', 'p-2', 'p-3', 'p-4', 'p-5', 'p-6', 'p-7'],
			'respondedParticipantIds' => ['p-1', 'p-2', 'p-3'],
			'respondedCount' => 3,
			'invitedMemberCount' => 7,
		];

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(fn () => $this->entity($this->evaluation));
		$objects->method('saveObject')->willReturnCallback(
			function (...$args) {
				$object = (LegacyObjectArgs::positional(method: 'saveObject', args: $args)[0] ?? []);
				$this->saved[] = $object;
				if (isset($object['respondedParticipantIds']) === true) {
					$this->evaluation = $object;
				}

				return $this->entity($object);
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('a-fixed-test-secret');

		return new BoardEvaluationResponseService(
			$appConfig,
			$this->createMock(LoggerInterface::class),
			$this->createMock(ParticipantUuidLookup::class),
			objectService: $objects,
		);

	}//end service()

	/**
	 * An ObjectEntity mock serialising to $data.
	 *
	 * @param array<string, mixed> $data The payload.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data): ObjectEntity {
		$entity = $this->getMockBuilder(ObjectEntity::class)->disableOriginalConstructor()->onlyMethods(['jsonSerialize'])->getMock();
		$entity->method('jsonSerialize')->willReturn($data);
		return $entity;

	}//end entity()

	/**
	 * Scenario "A response cannot be traced to its author": the stored
	 * response holds the answers and an opaque token, never the member.
	 *
	 * @return void
	 */
	public function testTheStoredResponseCarriesNoMemberIdentity(): void {
		$service = $this->service();
		$result = $service->submitResponse('eval-1', 'p-4', [['dimension' => 'strategy', 'likertValue' => 4]]);

		self::assertTrue($result['success']);
		$response = $this->saved[0];
		self::assertArrayHasKey('answers', $response);
		self::assertStringNotContainsString('p-4', json_encode($response));
		self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $response['responseToken']);

		// Another member's token for the same cycle is a different opaque value.
		$service->submitResponse('eval-1', 'p-5', [['dimension' => 'strategy', 'likertValue' => 2]]);
		self::assertNotSame($response['responseToken'], $this->saved[2]['responseToken']);

	}//end testTheStoredResponseCarriesNoMemberIdentity()

	/**
	 * Scenario "Completion is tracked without de-anonymising": with 7 invited
	 * and a fourth response in, the count is 4 and the 3 others can be reminded,
	 * while the roster is saved apart from the answers.
	 *
	 * @return void
	 */
	public function testCompletionIsCountedApartFromTheAnswers(): void {
		$service = $this->service();
		$service->submitResponse('eval-1', 'p-4', [['dimension' => 'strategy', 'likertValue' => 4]]);

		self::assertCount(2, $this->saved);
		$roster = $this->saved[1];
		self::assertSame(4, $roster['respondedCount']);
		self::assertArrayNotHasKey('answers', $roster);
		self::assertSame(['p-5', 'p-6', 'p-7'], $service->nonResponders($this->evaluation));

	}//end testCompletionIsCountedApartFromTheAnswers()
}//end class
