<?php

/**
 * VotingRoundPreflight: the voting methods a body allows.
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
 * @spec openspec/changes/archive/2026-11-20-capability-rows-get-requirements/specs/meeting-management/spec.md#requirement-a-body-limits-which-voting-methods-its-meetings-may-use
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Decidiq\Service\MotionService;
use OCA\Decidiq\Service\ParticipantResolver;
use OCA\Decidiq\Service\ProcessTemplateService;
use OCA\Decidiq\Service\VotingRoundPreflight;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use OCA\Decidiq\Tests\Support\LegacyObjectArgs;

/**
 * The allowed-methods check reads the body and fails closed when it cannot.
 */
class VotingRoundPreflightTest extends TestCase {

	/**
	 * The object service double.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	private VotingRoundPreflight $preflight;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->preflight = new VotingRoundPreflight(
			logger: new NullLogger(),
			motionService: $this->createMock(MotionService::class),
			participantResolver: $this->createMock(ParticipantResolver::class),
			templateService: $this->createMock(ProcessTemplateService::class),
			objectService: $this->objects,
		);

	}//end setUp()

	/**
	 * Answer the body lookup with this row.
	 *
	 * @param array<string, mixed>|null $row The body, or null for none.
	 *
	 * @return void
	 */
	private function body(?array $row): void {
		$entity = null;
		if ($row !== null) {
			$entity = $this->createMock(ObjectEntity::class);
			$entity->method('jsonSerialize')->willReturn($row);
		}

		$this->objects->expects($this->once())->method('find')->willReturnCallback(
			static function (mixed ...$args) use ($entity): ?ObjectEntity {
				$args = LegacyObjectArgs::positional(method: 'find', args: $args);
				self::assertSame('body-1', $args[0]);
				self::assertContains('governance-body', $args);
				return $entity;
			}
		);

	}//end body()

	/**
	 * A revote of a round that is gone or not ranked keeps the caller's options.
	 *
	 * @return void
	 */
	public function testARevoteOfARoundThatIsNotRankedOffersNoTiedOptions(): void {
		$round = $this->createMock(ObjectEntity::class);
		$round->method('jsonSerialize')->willReturn(['votingMethod' => 'for-against-abstain', 'options' => [['key' => 'a']]]);
		$this->objects->method('find')->willReturnOnConsecutiveCalls(null, $round);

		self::assertNull($this->preflight->tiedOptionsOf(revoteOfRoundId: 'round-gone'));
		self::assertNull($this->preflight->tiedOptionsOf(revoteOfRoundId: 'round-1'));

	}//end testARevoteOfARoundThatIsNotRankedOffersNoTiedOptions()

	public function testTheBodysAllowedMethodsAreReadAndCleaned(): void {
		$this->body(['allowedVotingMethods' => ['for-against-abstain', '', 7, 'weighted']]);

		self::assertSame(['for-against-abstain', 'weighted'], $this->preflight->allowedMethodsOf(governanceBodyId: 'body-1'));

	}//end testTheBodysAllowedMethodsAreReadAndCleaned()

	public function testAnAllowedMethodPassesAndAnotherIsRefusedByName(): void {
		$this->body(['allowedVotingMethods' => ['for-against-abstain']]);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage("Voting method 'ranked-choice' is not allowed in this body. Allowed: for-against-abstain");
		$this->preflight->assertMethodAllowed(governanceBodyId: 'body-1', votingMethod: 'ranked-choice');

	}//end testAnAllowedMethodPassesAndAnotherIsRefusedByName()

	public function testWithoutABodyOrADeclarationEveryMethodIsAllowed(): void {
		$this->body(null);
		$this->preflight->assertMethodAllowed(governanceBodyId: 'body-1', votingMethod: 'show-of-hands');
		$this->preflight->assertMethodAllowed(governanceBodyId: null, votingMethod: 'show-of-hands');
		$this->preflight->assertMethodAllowed(governanceBodyId: '', votingMethod: 'show-of-hands');

		self::assertSame([], $this->preflight->allowedMethodsOf(governanceBodyId: null));

	}//end testWithoutABodyOrADeclarationEveryMethodIsAllowed()

	public function testABodyThatCannotBeReadRefuses(): void {
		$this->objects->method('find')->willThrowException(new \Exception('db down'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Cannot open voting round: the governance body could not be read');
		$this->preflight->assertMethodAllowed(governanceBodyId: 'body-1', votingMethod: 'for-against-abstain');

	}//end testABodyThatCannotBeReadRefuses()

	/**
	 * Answer the revote lookup with this round, and the revotes already pointing at it with these rows.
	 *
	 * @param array<string, mixed>|null      $round   The tied round, or null for none.
	 * @param list<array<string, mixed>>     $revotes The rounds that already reference it.
	 *
	 * @return void
	 */
	private function revoteOf(?array $round, array $revotes=[]): void {
		$entity = null;
		if ($round !== null) {
			$entity = $this->createMock(ObjectEntity::class);
			$entity->method('jsonSerialize')->willReturn($round);
		}

		$rows = [];
		foreach ($revotes as $revote) {
			$row = $this->createMock(ObjectEntity::class);
			$row->method('jsonSerialize')->willReturn($revote);
			$rows[] = $row;
		}

		$this->objects->method('find')->willReturn($entity);
		$this->objects->method('findAll')->willReturn($rows);

	}//end revoteOf()

	/**
	 * A revote is refused for each reason with its own message.
	 *
	 * @return void
	 */
	public function testARevoteIsRefusedForEveryReason(): void {
		$cases = [
			'not found'     => [null, [], 'not found'],
			'not tied'      => [['result' => 'passed'], [], 'is not tied'],
			'default rule'  => [['result' => 'tied'], [], "tie-break rule is not 'revote'"],
			'other rule'    => [['result' => 'tied', 'tieBreakRule' => 'chair'], [], "tie-break rule is not 'revote'"],
			'already done'  => [['result' => 'tied', 'tieBreakRule' => 'revote'], [['revoteOfRound' => 'r-1']], 'already been revoted once'],
		];

		foreach ($cases as $name => [$round, $revotes, $message]) {
			$this->setUp();
			$this->revoteOf(round: $round, revotes: $revotes);
			try {
				$this->preflight->assertRevoteAllowed(revoteOfRoundId: 'r-1');
				self::fail(message: 'Expected a refusal for: ' . $name);
			} catch (RuntimeException $e) {
				self::assertStringContainsString(needle: $message, haystack: $e->getMessage());
			}
		}

	}//end testARevoteIsRefusedForEveryReason()

	/**
	 * A tied round with the revote rule and no revote yet may be revoted; a revote of another round does not count.
	 *
	 * @return void
	 */
	public function testATiedRoundMayBeRevotedOnce(): void {
		$this->revoteOf(round: ['result' => 'tied', 'tieBreakRule' => 'revote'], revotes: [['revoteOfRound' => 'r-2']]);

		$this->preflight->assertRevoteAllowed(revoteOfRoundId: 'r-1');

		$this->addToAssertionCount(count: 1);

	}//end testATiedRoundMayBeRevotedOnce()
}//end class
