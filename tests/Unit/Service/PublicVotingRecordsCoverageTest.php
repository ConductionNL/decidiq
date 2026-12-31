<?php

/**
 * Edge-case tests for PublicVotingRecords.
 *
 * @category Tests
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\OriPersonPublicationRule;
use OCA\Decidiq\Service\OriVotePublicationRule;
use OCA\Decidiq\Service\PublicVotingRecords;
use OCA\Decidiq\Service\VoteContextReader;
use OCA\Decidiq\Service\VoterEligibility;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A public vote cast in a round the record does not show.
 */
#[CoversClass(\OCA\Decidiq\Service\PublicVotingRecords::class)]
class PublicVotingRecordsCoverageTest extends TestCase {

	/**
	 * A vote whose vote event is not among the open public rounds (a secret
	 * round, or one whose decision cannot be read) is neither shown nor counted;
	 * the member's other vote still is.
	 *
	 * @return void
	 */
	public function testAVoteOutsideTheOpenPublicRoundsIsSkipped(): void {
		$personRule = $this->createMock(OriPersonPublicationRule::class);
		$personRule->method('person')->willReturn(['id' => 'marie', 'name' => 'Marie Janssen']);

		$voteRule = $this->createMock(OriVotePublicationRule::class);
		$voteRule->method('voteEvents')->willReturn(
			[
				['id' => 'r-open', 'motion' => 'd-open', 'end_date' => '2025-04-10T21:05:00Z', 'result' => 'adopted'],
				['id' => 'r-secret', 'motion' => 'd-secret', 'end_date' => '2025-05-01T20:10:00Z', 'result' => 'adopted'],
			]
		);
		$voteRule->method('votes')->with('marie')->willReturn(
			[
				['vote_event' => 'r-open', 'option' => 'yes'],
				['vote_event' => 'r-secret', 'option' => 'no'],
				['vote_event' => 'r-unknown', 'option' => 'abstain'],
			]
		);

		$context = $this->createMock(VoteContextReader::class);
		$context->method('object')->willReturnCallback(
			static fn (string $schema, string $id): ?array => match ($schema.'/'.$id) {
				'governance-body/raad' => ['name' => 'Raad', 'publishVotingRecords' => true],
				'voting-round/r-open' => ['isSecret' => false],
				'voting-round/r-secret' => ['isSecret' => true],
				'decision/d-open' => ['title' => 'Groen dak'],
				'decision/d-secret' => ['title' => 'Benoeming'],
				default => null,
			}
		);
		$context->method('bodyOfRound')->willReturn('raad');

		$voters = $this->createMock(VoterEligibility::class);
		$voters->method('mayVote')->willReturn(true);

		$membership = new ObjectEntity();
		$membership->setObject(['person' => 'marie', 'governanceBody' => 'raad', 'role' => 'member', 'startDate' => '2022-03-16']);
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('findAll')->willReturn([$membership]);

		$records = new PublicVotingRecords(
			personRule: $personRule,
			voteRule: $voteRule,
			context: $context,
			voters: $voters,
			objectService: $objectService,
			l10nFactory: $this->factory(),
		);

		$record = $records->record('marie');

		self::assertIsArray(actual: $record);
		self::assertSame(expected: ['Groen dak'], actual: array_column($record['rows'], 'subject'));
		self::assertSame(
			expected: ['Took part' => '100%', 'For' => '1', 'Against' => '0', 'Abstained' => '0'],
			actual: array_column($record['summary'], 'value', 'label')
		);
	}//end testAVoteOutsideTheOpenPublicRoundsIsSkipped()

	/**
	 * A record is listed only for a named person who holds a public office.
	 *
	 * @return void
	 */
	public function testNoRecordForAnUnknownUnnamedOrOfficelessPerson(): void {
		$this->assertNull(actual: $this->recordFor(person: null, offices: true));
		$this->assertNull(actual: $this->recordFor(person: ['id' => 'marie'], offices: true));
		$this->assertNull(actual: $this->recordFor(person: ['id' => 'marie', 'name' => 'Marie Janssen'], offices: false));
	}//end testNoRecordForAnUnknownUnnamedOrOfficelessPerson()

	/**
	 * The record of a person, with or without a public office.
	 *
	 * @param array<string, mixed>|null $person The person the rule returns.
	 * @param bool $offices Whether the person holds a public office.
	 *
	 * @return array<string, mixed>|null
	 */
	private function recordFor(?array $person, bool $offices): ?array {
		$personRule = $this->createMock(OriPersonPublicationRule::class);
		$personRule->method('person')->willReturn($person);
		$context = $this->createMock(VoteContextReader::class);
		$context->method('object')->willReturn(['name' => 'Raad', 'publishVotingRecords' => true]);
		$memberships = [];
		if ($offices === true) {
			$membership = new ObjectEntity();
			$membership->setObject(['person' => 'marie', 'governanceBody' => 'raad', 'role' => 'member', 'startDate' => '2022-03-16']);
			$memberships = [$membership];
		}

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('findAll')->willReturn($memberships);
		$records = new PublicVotingRecords(
			personRule: $personRule,
			voteRule: $this->createMock(OriVotePublicationRule::class),
			context: $context,
			voters: $this->createMock(VoterEligibility::class),
			objectService: $objectService,
			l10nFactory: $this->factory(),
		);

		return $records->record('marie');
	}//end recordFor()

	/**
	 * A factory whose catalogue answers the English source.
	 *
	 * @return IFactory
	 */
	private function factory(): IFactory {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $text);
		$l10n->method('n')->willReturnCallback(static fn (string $one, string $many, int $count): string => str_replace('%n', (string)$count, ($count === 1 ? $one : $many)));
		$l10n->method('l')->willReturn('a date');
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l10n);

		return $factory;
	}//end factory()
}//end class
