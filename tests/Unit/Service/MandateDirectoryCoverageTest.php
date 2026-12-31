<?php

/**
 * MandateDirectory refusals the main test leaves out: a mandate that is not
 * effective, has expired or names another delegate, translated messages,
 * and references that resolve to nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-28-delegated-authority-check/specs/delegatie-mandaatregister/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\MandateDirectory;
use OCA\Decidiq\Service\RegisterObjectStore;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\Decidiq\Service\MandateDirectory::class)]
#[UsesClass(\OCA\Decidiq\Service\AuthorityDelegationRows::class)]
class MandateDirectoryCoverageTest extends TestCase {

	/**
	 * A directory over one row with id m-1.
	 *
	 * @param array<string, mixed> $row  The row.
	 * @param IL10N|null           $l10n Translator.
	 *
	 * @return MandateDirectory
	 */
	private function directory(array $row, ?IL10N $l10n = null): MandateDirectory {
		$store = $this->createMock(RegisterObjectStore::class);
		$store->method('find')->willReturnCallback(
			static fn (string $schema, string $uuid): ?array => $uuid === 'm-1' ? (['id' => 'm-1'] + $row) : null
		);
		$store->method('findAll')->willReturn([]);

		return new MandateDirectory($store, $l10n);
	}//end directory()

	/**
	 * The message a refusal carries.
	 *
	 * @param MandateDirectory $directory The directory.
	 * @param string           $actor     The actor.
	 *
	 * @return string The message, or an empty string when allowed.
	 */
	private static function refusal(MandateDirectory $directory, string $actor = 'bob'): string {
		try {
			$directory->assertMayActUnder(mandate: ' m-1 ', actor: $actor);
		} catch (RuntimeException $e) {
			return $e->getMessage();
		}

		return '';
	}//end refusal()

	/**
	 * Each failing condition refuses with its own reason; a valid one passes.
	 *
	 * @return void
	 */
	public function testRefusalsAndAValidMandate(): void {
		$this->assertSame(
			'This mandate is not effective, so nobody may sign under it.',
			self::refusal($this->directory(['status' => 'withdrawn', 'delegatePerson' => 'bob']))
		);
		$this->assertSame(
			'This mandate has expired.',
			self::refusal($this->directory(['status' => 'effective', 'delegatePerson' => 'bob', 'validTo' => '2000-01-01']))
		);
		$this->assertSame(
			'This mandate names a different delegate.',
			self::refusal($this->directory(['status' => 'effective', 'delegatePerson' => 'carol']))
		);
		$this->assertSame(
			'',
			self::refusal($this->directory(['status' => 'effective', 'delegatePerson' => ' bob ', 'validFrom' => '2000-01-01', 'validTo' => '2999-01-01']))
		);
		$this->assertSame('', self::refusal($this->directory(['status' => 'effective']), 'anyone'));
	}//end testRefusalsAndAValidMandate()

	/**
	 * With a translator the refusal is translated.
	 *
	 * @return void
	 */
	public function testRefusalsAreTranslated(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL:' . $text);

		$this->assertSame('NL:This mandate has expired.', self::refusal($this->directory(['status' => 'effective', 'validTo' => '2000-01-01'], $l10n)));
	}//end testRefusalsAreTranslated()

	/**
	 * An empty reference, or one whose lookup fails, is not judged locally.
	 *
	 * @return void
	 */
	public function testEmptyOrUnreadableReferencesPass(): void {
		$store = $this->createMock(RegisterObjectStore::class);
		$store->method('find')->willThrowException(new RuntimeException('OpenRegister unavailable'));
		$directory = new MandateDirectory($store);

		$directory->assertMayActUnder(mandate: '   ', actor: 'bob');
		$directory->assertMayActUnder(mandate: 'm-1', actor: 'bob');

		$empty = $this->createMock(RegisterObjectStore::class);
		$empty->expects($this->never())->method('find');
		(new MandateDirectory($empty))->assertMayActUnder(mandate: '', actor: 'bob');
	}//end testEmptyOrUnreadableReferencesPass()
}//end class
