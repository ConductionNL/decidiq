<?php

/**
 * Unit tests for WrittenRoundService: the facade hands each call to the
 * opener or the answerer unchanged.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\WrittenRoundAnswerer;
use OCA\Decidiq\Service\WrittenRoundOpener;
use OCA\Decidiq\Service\WrittenRoundService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Opening goes to the opener; reading and answering to the answerer.
 */
#[CoversClass(\OCA\Decidiq\Service\WrittenRoundService::class)]
class WrittenRoundServiceTest extends TestCase {

	/**
	 * Each call is delegated with its arguments and its answer returned.
	 *
	 * @return void
	 */
	public function testEachCallIsDelegated(): void {
		$opener = $this->createMock(type: WrittenRoundOpener::class);
		$opener->expects($this->once())->method('open')->with(['motionId' => 'm-1'], 'jan')->willReturn(['id' => 'round-1']);
		$answerer = $this->createMock(type: WrittenRoundAnswerer::class);
		$answerer->expects($this->once())->method('writtenRound')->with('round-1')->willReturn(['status' => 'open']);
		$answerer->expects($this->once())->method('answer')->with('round-1', 'jan', 'agree')->willReturn(['value' => 'agree']);

		$service = new WrittenRoundService(opener: $opener, answerer: $answerer);

		self::assertSame(expected: ['id' => 'round-1'], actual: $service->open(params: ['motionId' => 'm-1'], userId: 'jan'));
		self::assertSame(expected: ['status' => 'open'], actual: $service->writtenRound(roundId: 'round-1'));
		self::assertSame(expected: ['value' => 'agree'], actual: $service->answer(roundId: 'round-1', userId: 'jan', value: 'agree'));
	}//end testEachCallIsDelegated()
}//end class
