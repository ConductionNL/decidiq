<?php

/**
 * The decision outcome reaches the subscriber's callback: the declarative
 * webhook rules of the decision schema, read from the merged register.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/decidesk-contract-decision-hub/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Scenarios of decidesk-contract-decision-hub (REQ-DCDH-010), proven against the register.
 */
class OutcomeCallbackRegisterTest extends TestCase {

	/**
	 * The lifecycle value a rule of the decision schema fires on, with its webhook url field.
	 *
	 * @param string $rule The rule key.
	 *
	 * @return array{0: string, 1: string, 2: list<string>}
	 */
	private static function firesOn(string $rule): array {
		$rules = (MergedRegisterSchema::forSlug(slug: 'decision')['x-openregister-notifications'] ?? []);
		self::assertArrayHasKey($rule, $rules, 'the decision schema declares ' . $rule);
		$declared = $rules[$rule];
		self::assertTrue($declared['enabled']);
		self::assertSame('updated', $declared['trigger']['type']);
		self::assertSame('lifecycle', $declared['trigger']['condition']['field']);
		self::assertSame('equals', $declared['trigger']['condition']['operator']);

		return [
			$declared['trigger']['condition']['value'],
			$declared['webhook']['urlField'],
			$declared['channels'],
		];
	}//end firesOn()

	/**
	 * Scenarios "A subscribed system receives the outcome" and "Outcome is pushed
	 * to a registered consumer on terminal status": a decided and a later enacted
	 * decision each fire one webhook rule at the subscriber's callback URL.
	 *
	 * @return void
	 */
	public function testDecidedAndEnactedEachPostToTheSubscribersCallback(): void {
		[$decided, $decidedUrl, $decidedChannels] = self::firesOn(rule: 'outcomeDecided');
		[$enacted, $enactedUrl, $enactedChannels] = self::firesOn(rule: 'outcomeEnacted');

		self::assertSame('decided', $decided);
		self::assertSame('enacted', $enacted);
		self::assertSame('outcomeCallbackUrl', $decidedUrl);
		self::assertSame('outcomeCallbackUrl', $enactedUrl);
		self::assertContains('webhook', $decidedChannels);
		self::assertContains('webhook', $enactedChannels);
	}//end testDecidedAndEnactedEachPostToTheSubscribersCallback()

	/**
	 * The withdrawn terminal state is reported to the subscriber the same way.
	 *
	 * @return void
	 */
	public function testWithdrawnIsReportedToTheSubscriberToo(): void {
		self::assertSame(['withdrawn', 'outcomeCallbackUrl'], array_slice(self::firesOn(rule: 'outcomeWithdrawn'), 0, 2));
	}//end testWithdrawnIsReportedToTheSubscriberToo()

}//end class
