<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\ObjectRef;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A stored reference read as an id.
 */
#[CoversClass(\OCA\Decidiq\Service\ObjectRef::class)]
class ObjectRefTest extends TestCase {
	public function testReadsAPlainIdANumberAndAnObject(): void {
		$ref = new ObjectRef();
		self::assertSame('a', $ref->idOf(value: ' a '));
		self::assertSame('7', $ref->idOf(value: 7));
		self::assertSame('b', $ref->idOf(value: ['id' => 'b']));
		self::assertSame('c', $ref->idOf(value: ['@self' => ['id' => 'c']]));
	}

	public function testNoReferenceIsAnEmptyId(): void {
		$ref = new ObjectRef();
		self::assertSame('', $ref->idOf(value: null));
		self::assertSame('', $ref->idOf(value: []));
		self::assertSame('', $ref->idOf(value: 1.5));
	}

	public function testUuidOrNullReadsIdOrUuidAndKeepsNoneAsNull(): void {
		$ref = new ObjectRef();
		self::assertSame('u-1', $ref->uuidOrNull(value: 'u-1'));
		self::assertSame('u-2', $ref->uuidOrNull(value: ['id' => 'u-2']));
		self::assertSame('u-3', $ref->uuidOrNull(value: ['uuid' => 'u-3']));
		self::assertNull($ref->uuidOrNull(value: '  '));
		self::assertNull($ref->uuidOrNull(value: 7));
		self::assertNull($ref->uuidOrNull(value: ['@self' => ['id' => 'x']]));
	}
}
