<?php

/**
 * Scenario tests of VotingOpenRequestParser: the chair's open-round dialog.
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
 * @spec openspec/specs/voting-round-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\VotingOpenRequestParser;
use PHPUnit\Framework\TestCase;

/**
 * The dialog choices land in the round payload.
 */
final class VotingOpenRequestParserScenariosTest extends TestCase {

	/**
	 * Show of hands is carried into the round payload.
	 *
	 * @return void
	 */
	public function testShowOfHandsIsCarriedIntoThePayload(): void {
		$parsed = (new VotingOpenRequestParser())->parse(['motionId' => 'm-1', 'meetingId' => 'mt-1', 'votingMethod' => 'show-of-hands']);

		self::assertSame('show-of-hands', $parsed['payload']['votingMethod']);
		self::assertFalse($parsed['payload']['isSecret']);
	}//end testShowOfHandsIsCarriedIntoThePayload()

	/**
	 * The secret ballot toggle sets isSecret on the round payload.
	 *
	 * @return void
	 */
	public function testSecretBallotToggleSetsIsSecret(): void {
		$parser = new VotingOpenRequestParser();
		$base = ['motionId' => 'm-1', 'meetingId' => 'mt-1'];

		self::assertTrue($parser->parse($base + ['isSecret' => true])['payload']['isSecret']);
		self::assertFalse($parser->parse($base + ['isSecret' => false])['payload']['isSecret']);
	}//end testSecretBallotToggleSetsIsSecret()
}//end class
