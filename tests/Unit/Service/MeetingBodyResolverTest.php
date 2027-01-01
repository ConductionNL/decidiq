<?php

/**
 * Unit tests for finding the governance body a meeting belongs to.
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
 *
 * @spec openspec/specs/authorization-via-or-rbac/spec.md#requirement-req-rbac-003-chair-only-lifecycle-transitions-are-enforced-by-openregister-property-rbac
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\MeetingBodyResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The body id comes from the relations map first, then the flat property, in either key spelling.
 */
#[CoversClass(MeetingBodyResolver::class)]
class MeetingBodyResolverTest extends TestCase {

	/**
	 * Meeting data and the body id it must resolve to.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string|null}>
	 */
	public static function meetings(): array {
		return [
			'flat string'              => [['governanceBody' => 'body-1'], 'body-1'],
			'flat relation entry'      => [['governanceBody' => ['id' => 'body-2']], 'body-2'],
			'flat list of ids'         => [['governanceBody' => ['body-3']], 'body-3'],
			'pascal case spelling'     => [['GovernanceBody' => 'body-4'], 'body-4'],
			'camel case before pascal' => [['GovernanceBody' => 'body-6', 'governanceBody' => 'body-5'], 'body-5'],
			'relations before flat'    => [['relations' => ['governanceBody' => 'rel-1'], 'governanceBody' => 'body-7'], 'rel-1'],
			'empty relation skipped'   => [['relations' => ['governanceBody' => ''], 'governanceBody' => 'body-8'], 'body-8'],
			'relations not a map'      => [['relations' => 'none', 'governanceBody' => 'body-9'], 'body-9'],
			'no body at all'           => [['title' => 'Budget meeting'], null],
			'empty string'             => [['governanceBody' => ''], null],
			'empty entry'              => [['governanceBody' => []], null],
			'entry without an id'      => [['governanceBody' => ['name' => 'Council']], null],
			'not a text id'            => [['governanceBody' => 42], null],
		];
	}//end meetings()

	/**
	 * Every shape of meeting data resolves to the expected body id, or to null when none is usable.
	 *
	 * @param array<string, mixed> $meeting  The meeting object.
	 * @param string|null          $expected The body id it must resolve to.
	 *
	 * @return void
	 */
	#[DataProvider('meetings')]
	public function testResolveBodyId(array $meeting, ?string $expected): void {
		$this->assertSame(expected: $expected, actual: (new MeetingBodyResolver())->resolveBodyId(meetingData: $meeting));
	}//end testResolveBodyId()
}//end class
