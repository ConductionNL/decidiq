<?php

/**
 * Tests for the concurrent-edit check of MotionCoauthorService::updateMotionText().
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
 * @spec openspec/changes/archive/2026-05-11-p4-collaboration/tasks.md#task-9.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Decidiq\Service\MotionCoauthorService;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A foreign edit within five minutes refuses only an edit to a changed paragraph.
 */
#[CoversClass(\OCA\Decidiq\Service\MotionCoauthorService::class)]
class MotionCoauthorServiceConflictTest extends TestCase {

	/**
	 * Saved motions.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The service over one motion with the given text and history.
	 *
	 * @param string            $text    The stored text
	 * @param array<int, mixed> $history The version history
	 *
	 * @return MotionCoauthorService
	 */
	private function service(string $text, array $history): MotionCoauthorService {
		$motion = $this->createMock(ObjectEntityInterface::class);
		$motion->method('jsonSerialize')->willReturn(['id' => 'motion-1', 'decisionType' => 'motion', 'text' => $text, 'versionHistory' => $history]);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($motion);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object): ObjectEntityInterface {
				$this->saved[] = $object;
				return $this->createMock(ObjectEntityInterface::class);
			}
		);

		return new MotionCoauthorService(logger: $this->createMock(LoggerInterface::class), objectService: $objects);
	}//end service()

	/**
	 * A timestamp a minute ago.
	 *
	 * @return string
	 */
	private static function recent(): string {
		return (new DateTimeImmutable('-1 minute'))->format(DateTimeInterface::ATOM);
	}//end recent()

	/**
	 * A recent foreign edit refuses a change, naming the first changed paragraph.
	 *
	 * @return void
	 */
	public function testARecentForeignEditRefusesAChangedParagraph(): void {
		$service = $this->service("Eerste alinea\n\nTweede alinea", [['author' => 'other', 'timestamp' => self::recent()]]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Overlapping edit conflict on paragraph: 1:Tweede alinea herzien');
		$service->updateMotionText(motionId: 'motion-1', newText: "Eerste alinea\n\nTweede alinea herzien", author: 'me', changeSummary: 'edit');
	}//end testARecentForeignEditRefusesAChangedParagraph()

	/**
	 * A recent foreign edit does not refuse the same text.
	 *
	 * @return void
	 */
	public function testARecentForeignEditAllowsTheSameText(): void {
		$service = $this->service("Een\n\nTwee", [['author' => 'other', 'timestamp' => self::recent()]]);

		$motion = $service->updateMotionText(motionId: 'motion-1', newText: "Een\n\nTwee", author: 'me', changeSummary: 'none');

		$this->assertCount(2, $motion['versionHistory']);
		$this->assertCount(1, $this->saved);
	}//end testARecentForeignEditAllowsTheSameText()

	/**
	 * A malformed last entry, an own edit, an entry without or with an unreadable timestamp never conflict.
	 *
	 * @return void
	 */
	public function testHistoriesThatNeverConflict(): void {
		$histories = [
			['not an entry'],
			[['author' => 'me', 'timestamp' => self::recent()]],
			[['author' => 'other']],
			[['author' => 'other', 'timestamp' => 'not a time at all']],
		];
		foreach ($histories as $history) {
			$motion = $this->service('Oud', $history)->updateMotionText(motionId: 'motion-1', newText: 'Nieuw', author: 'me', changeSummary: 'edit');
			$this->assertSame('Nieuw', $motion['text']);
		}

		$this->assertCount(4, $this->saved);
	}//end testHistoriesThatNeverConflict()
}//end class
