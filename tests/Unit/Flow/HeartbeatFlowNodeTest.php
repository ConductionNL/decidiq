<?php

/**
 * Unit tests for HeartbeatFlowNode.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Flow;

use DateTime;
use OCA\Decidiq\Flow\HeartbeatFlowNode;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\TestCase;

/**
 * The catalogue plumbing, the heartbeat and the outcome writer of a Decidiq flow node.
 *
 * The named-parameter sniff is for calls into our own code. These are PHPUnit
 * assertions and anonymous-class methods, so it does not apply (the same
 * exemption FilinqPdfTest takes).
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
class HeartbeatFlowNodeTest extends TestCase {

	/**
	 * A node that uses the trait with its constants.
	 *
	 * @return object
	 */
	private function node(): object {
		return new class () {
			use HeartbeatFlowNode;

			public const NODE_ID = 'test.node';

			private const DEFAULT_HEARTBEAT_MINUTES = 120;

			private const MIN_HEARTBEAT_MINUTES = 15;

			private const CONFIG_KEYS = ['question', 'heartbeatMinutes'];

			/**
			 * The waiting reason.
			 *
			 * @param array<string, mixed> $config The configuration.
			 *
			 * @return string
			 */
			protected function waitingFor(array $config): string {
				return 'waiting for a decision: ' . (string)($config['question'] ?? '');
			}//end waitingFor()

			/**
			 * Expose the outcome writer.
			 *
			 * @param array<int, mixed>    $items   The items.
			 * @param string               $key     The key.
			 * @param array<string, mixed> $outcome The outcome.
			 *
			 * @return array<int, mixed>
			 */
			public function outcomeOn(array $items, string $key, array $outcome): array {
				return self::withOutcome($items, $key, $outcome);
			}//end outcomeOn()

			/**
			 * Expose the suspension.
			 *
			 * @param array<string, mixed> $config The configuration.
			 *
			 * @return object
			 */
			public function park(array $config): object {
				return $this->suspension($config);
			}//end park()
		};
	}//end node()

	/**
	 * The catalogue id and the config keys come from the node's constants.
	 *
	 * @return void
	 */
	public function testCatalogueIdAndConfigKeys(): void {
		self::assertSame('test.node', $this->node()->getId());
		self::assertSame(['question', 'heartbeatMinutes'], $this->node()->configKeys());
	}//end testCatalogueIdAndConfigKeys()

	/**
	 * The node is offered in admin and user flows, and nowhere else.
	 *
	 * @return void
	 */
	public function testAvailableOnlyInAdminAndUserScope(): void {
		self::assertTrue($this->node()->isAvailableForScope(IManager::SCOPE_ADMIN));
		self::assertTrue($this->node()->isAvailableForScope(IManager::SCOPE_USER));
		self::assertFalse($this->node()->isAvailableForScope(99));
	}//end testAvailableOnlyInAdminAndUserScope()

	/**
	 * The outcome lands on every array item under the key, other json is kept, non-arrays pass through.
	 *
	 * @return void
	 */
	public function testOutcomeIsWrittenOntoEveryItem(): void {
		$items = [['json' => ['a' => 1]], ['x' => 'no json'], 'plain'];
		$out   = $this->node()->outcomeOn($items, 'decision', ['approved' => true]);

		self::assertSame(['a' => 1, 'decision' => ['approved' => true]], $out[0]['json']);
		self::assertSame(['decision' => ['approved' => true]], $out[1]['json']);
		self::assertSame('no json', $out[1]['x']);
		self::assertSame('plain', $out[2]);
		self::assertCount(3, $out);
	}//end testOutcomeIsWrittenOntoEveryItem()

	/**
	 * The suspension resumes after the configured heartbeat and says what it waits for.
	 *
	 * @return void
	 */
	public function testSuspensionResumesAfterTheConfiguredHeartbeat(): void {
		$before     = new DateTime();
		$suspension = $this->node()->park(['question' => 'Budget?', 'heartbeatMinutes' => 30]);
		$resumeAt   = $suspension->getResumeAt();

		self::assertSame('waiting for a decision: Budget?', $suspension->getMessage());
		self::assertGreaterThanOrEqual(29 * 60, $resumeAt->getTimestamp() - $before->getTimestamp());
		self::assertLessThanOrEqual(31 * 60, $resumeAt->getTimestamp() - $before->getTimestamp());
	}//end testSuspensionResumesAfterTheConfiguredHeartbeat()

	/**
	 * Without a setting the default applies, and a too-short heartbeat is raised to the minimum.
	 *
	 * @return void
	 */
	public function testDefaultAndMinimumHeartbeat(): void {
		$before  = time();
		$default = $this->node()->park([])->getResumeAt()->getTimestamp() - $before;
		$short   = $this->node()->park(['heartbeatMinutes' => 1])->getResumeAt()->getTimestamp() - $before;

		self::assertGreaterThanOrEqual(119 * 60, $default);
		self::assertLessThanOrEqual(121 * 60, $default);
		self::assertGreaterThanOrEqual(14 * 60, $short);
		self::assertLessThanOrEqual(16 * 60, $short);
	}//end testDefaultAndMinimumHeartbeat()
}//end class
