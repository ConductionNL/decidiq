<?php

/**
 * Unit tests for LegacyTemplatePayloadMapper.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Migration;

use OCA\Decidiq\Migration\LegacyTemplatePayloadMapper;
use OCA\Decidiq\Migration\MigratedObjectNormaliser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The legacy process and VvE decision templates map onto the one template schema.
 */
#[CoversClass(LegacyTemplatePayloadMapper::class)]
#[UsesClass(MigratedObjectNormaliser::class)]
final class LegacyTemplatePayloadMapperTest extends TestCase {

	private const BODY_UUID = '0a1b2c3d-1111-4222-8333-444455556666';

	/**
	 * A mapper over an object service that answers the given rows (or throws).
	 *
	 * @param array<int, mixed>|null $rows  The rows `findAll` answers.
	 * @param bool                   $throws Whether `findAll` throws.
	 * @param array<int, string>     $warnings Filled with the warning messages logged.
	 *
	 * @return LegacyTemplatePayloadMapper The mapper.
	 */
	private function mapper(?array $rows=null, bool $throws=false, array &$warnings=[]): LegacyTemplatePayloadMapper {
		$objects = new class ($rows ?? [], $throws) {

			/**
			 * The filters of the last lookup.
			 *
			 * @var array<string, mixed>
			 */
			public array $lastConfig = [];

			/**
			 * @param array<int, mixed> $rows   The rows to answer.
			 * @param bool              $throws Whether to throw.
			 */
			public function __construct(private array $rows, private bool $throws) {
			}

			public function setRegister(string $register): void {
			}

			public function setSchema(string $schema): void {
			}

			/**
			 * @param array<string, mixed> $config The lookup.
			 *
			 * @return array<int, mixed> The rows.
			 */
			public function findAll(array $config): array {
				$this->lastConfig = $config;
				if ($this->throws === true) {
					throw new RuntimeException('boom');
				}

				return $this->rows;
			}
		};

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);

		return new LegacyTemplatePayloadMapper(objectService: $objects, logger: $logger);
	}//end mapper()

	public function testAProcessTemplateKeepsItsFieldsAndRecordsWhereItCameFrom(): void {
		$payload = $this->mapper()->map(
			sourceSchema: 'process-template',
			source: ['id' => 'src-1', 'name' => 'Board vote', 'votingRule' => ['x' => 1], 'builtIn' => true]
		);

		$this->assertSame('Board vote', $payload['name']);
		$this->assertSame('', $payload['description']);
		$this->assertTrue($payload['builtIn']);
		$this->assertSame(['x' => 1], $payload['votingRule']);
		$this->assertSame([], $payload['checklist']);
		$this->assertSame(['sourceSchema' => 'process-template', 'sourceUuid' => 'src-1'], $payload['migratedFrom']);
		$this->assertArrayNotHasKey('urgencyPolicy', $payload);
	}//end testAProcessTemplateKeepsItsFieldsAndRecordsWhereItCameFrom()

	public function testTheSourceUuidFallsBackToTheUuidKeyThenEmpty(): void {
		$byUuid = $this->mapper()->map(sourceSchema: 'process-template', source: ['uuid' => 'u-9']);
		$none   = $this->mapper()->map(sourceSchema: 'process-template', source: []);

		$this->assertSame('u-9', $byUuid['migratedFrom']['sourceUuid']);
		$this->assertSame('', $none['migratedFrom']['sourceUuid']);
	}//end testTheSourceUuidFallsBackToTheUuidKeyThenEmpty()

	public function testARatifyingBodyThatIsAlreadyAUuidOrEmptyIsLeftAlone(): void {
		// The lookup would answer a different body, so only the uuid check keeps the value.
		$uuid  = $this->mapper(rows: [['id' => 'ffffffff-0000-4000-8000-000000000000']])->map(
			sourceSchema: 'process-template',
			source: ['urgencyPolicy' => ['ratifyingBody' => strtoupper(self::BODY_UUID)]]
		);
		$empty = $this->mapper()->map(sourceSchema: 'process-template', source: ['urgencyPolicy' => ['hours' => 24]]);

		$this->assertSame(strtoupper(self::BODY_UUID), $uuid['urgencyPolicy']['ratifyingBody']);
		$this->assertSame(['hours' => 24], $empty['urgencyPolicy']);
	}//end testARatifyingBodyThatIsAlreadyAUuidOrEmptyIsLeftAlone()

	public function testARatifyingBodySlugIsReplacedByTheUuidOfTheBodyWithThatSlug(): void {
		$mapper  = $this->mapper(rows: [['id' => self::BODY_UUID]]);
		$payload = $mapper->map(sourceSchema: 'process-template', source: ['urgencyPolicy' => ['ratifyingBody' => 'board', 'hours' => 48]]);

		$this->assertSame(['ratifyingBody' => self::BODY_UUID, 'hours' => 48], $payload['urgencyPolicy']);
	}//end testARatifyingBodySlugIsReplacedByTheUuidOfTheBodyWithThatSlug()

	public function testASlugWithNoMatchingBodyStaysAsWritten(): void {
		$payload = $this->mapper(rows: [])->map(sourceSchema: 'process-template', source: ['urgencyPolicy' => ['ratifyingBody' => 'ghost']]);

		$this->assertSame('ghost', $payload['urgencyPolicy']['ratifyingBody']);
	}//end testASlugWithNoMatchingBodyStaysAsWritten()

	public function testALookupThatFailsIsLoggedAndTheSlugStaysAsWritten(): void {
		$warnings = [];
		$payload  = $this->mapper(throws: true, warnings: $warnings)->map(
			sourceSchema: 'process-template',
			source: ['urgencyPolicy' => ['ratifyingBody' => 'board']]
		);

		$this->assertSame('board', $payload['urgencyPolicy']['ratifyingBody']);
		$this->assertCount(1, $warnings);
		$this->assertStringContainsString('governance-body slug', $warnings[0]);
	}//end testALookupThatFailsIsLoggedAndTheSlugStaysAsWritten()

	public function testAVveDecisionTemplateBecomesAnAssociationResolution(): void {
		$payload = $this->mapper()->map(
			sourceSchema: 'vve-decision-template',
			source: [
				'id'                    => 'v-1',
				'name'                  => 'Roof repair',
				'decisionCategory'      => 'maintenance',
				'proposedText'          => 'Approve the roof repair.',
				'defaultVoteThreshold'  => 'two-thirds',
				'defaultQuorumFraction' => 0.5,
			]
		);

		$this->assertSame('association', $payload['context']);
		$this->assertSame('resolution', $payload['decisionType']);
		$this->assertSame('maintenance', $payload['templateCategory']);
		$this->assertSame('Approve the roof repair.', $payload['proposedText']);
		$this->assertSame(['voteThreshold' => 'two-thirds'], $payload['votingRule']);
		$this->assertSame(0.5, $payload['quorumRule']);
		$this->assertSame(['sourceSchema' => 'vve-decision-template', 'sourceUuid' => 'v-1'], $payload['migratedFrom']);
	}//end testAVveDecisionTemplateBecomesAnAssociationResolution()

	public function testAVveDecisionTemplateWithoutDefaultsGetsNoRules(): void {
		$payload = $this->mapper()->map(sourceSchema: 'vve-decision-template', source: ['name' => 'Plain']);

		$this->assertArrayNotHasKey('votingRule', $payload);
		$this->assertArrayNotHasKey('quorumRule', $payload);
		$this->assertNull($payload['templateCategory']);
	}//end testAVveDecisionTemplateWithoutDefaultsGetsNoRules()
}//end class
