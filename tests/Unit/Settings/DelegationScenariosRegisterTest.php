<?php

/**
 * The delegation register scenarios as the merged register ships them.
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
 * @spec openspec/specs/delegatie-mandaatregister/spec.md
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Settings;

use OCA\Decidiq\Tests\Unit\Support\MergedRegisterSchema;
use PHPUnit\Framework\TestCase;

/**
 * Register test for delegatie-mandaatregister.
 *
 * @spec openspec/specs/delegatie-mandaatregister/spec.md
 */
class DelegationScenariosRegisterTest extends TestCase {

	private const BODY = '0b1c2d3e-0000-4000-8000-000000000001';

	private const DECISION = '0b1c2d3e-0000-4000-8000-000000000002';

	/**
	 * The merged authority-delegation schema.
	 *
	 * @return array<string,mixed> The schema.
	 */
	private static function schema(): array {
		return MergedRegisterSchema::forSlug(slug: 'authority-delegation');

	}//end schema()

	/**
	 * Whether the lifecycle declares a move from one state to another.
	 *
	 * @param string $from Source state.
	 * @param string $to   Target state.
	 *
	 * @return bool True when declared.
	 */
	private static function declared(string $from, string $to): bool {
		foreach (self::schema()['x-openregister-lifecycle']['transitions'] as $edge) {
			if ($edge['from'] === $from && $edge['to'] === $to) {
				return true;
			}
		}

		return false;

	}//end declared()

	/**
	 * Scenario: Register a mandaat traced to its mandaatbesluit. A mandate from
	 * the college to the municipal secretary with a ceiling fits the schema, and
	 * the body and the decision are UUID references to their schemas.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegatie-mandaatregister/spec.md#requirement-req-dmr-001-bevoegdheidstoedeling-schema
	 */
	public function testAMandateTracedToItsGrantingDecisionFits(): void {
		$mandate = [
			'type'             => 'mandate',
			'delegatingBody'   => self::BODY,
			'delegateRole'     => 'gemeentesecretaris',
			'subject'          => 'afdoening subsidieaanvragen',
			'financialCeiling' => 25000,
			'decision'         => self::DECISION,
			'validFrom'        => '2026-01-01',
			'status'           => 'draft',
		];
		self::assertSame([], MergedRegisterSchema::violations(slug: 'authority-delegation', payload: $mandate));

		$properties = self::schema()['properties'];
		self::assertSame(['uuid', 'governance-body'], [$properties['delegatingBody']['format'], $properties['delegatingBody']['$ref']]);
		self::assertSame('uuid', $properties['decision']['format']);
		self::assertContains($properties['decision']['$ref'], ['Decision', 'decision']);

	}//end testAMandateTracedToItsGrantingDecisionFits()

	/**
	 * Scenario: Register fragment is additive. The base register file carries no
	 * delegation schema; it comes only from register.d fragments.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegatie-mandaatregister/spec.md#requirement-req-dmr-001-bevoegdheidstoedeling-schema
	 */
	public function testTheDelegationSchemaComesOnlyFromFragments(): void {
		$root = __DIR__ . '/../../../lib/Settings/';
		$base = json_decode((string)file_get_contents($root . 'decidesk_register.json'), true, 512, JSON_THROW_ON_ERROR);
		$slugs = array_column($base['components']['schemas'], 'slug');
		self::assertNotContains('authority-delegation', $slugs);
		self::assertNotContains('bevoegdheidstoedeling', $slugs);

		$carriers = [];
		foreach ((array)glob($root . 'register.d/*.json') as $file) {
			$fragment = json_decode((string)file_get_contents((string)$file), true, 512, JSON_THROW_ON_ERROR);
			foreach (($fragment['components']['schemas'] ?? []) as $schema) {
				if (in_array(($schema['slug'] ?? null), ['authority-delegation', 'bevoegdheidstoedeling'], true) === true) {
					$carriers[] = basename((string)$file);
				}
			}
		}

		self::assertContains('54-delegatie-mandaatregister.json', $carriers);
		self::assertContains('86-the-last-two-dutch-names.json', $carriers);
		self::assertNotSame([], self::schema());

	}//end testTheDelegationSchemaComesOnlyFromFragments()

	/**
	 * Scenario: Toedeling comes into force and is later revoked. Draft to
	 * effective to withdrawn is declared, and withdrawnBy references a Decision.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegatie-mandaatregister/spec.md#requirement-req-dmr-002-declarative-status-lifecycle-with-intrekking-traced-to-a-revoking-decision
	 */
	public function testADelegationComesIntoForceAndIsRevokedByADecision(): void {
		self::assertSame('draft', self::schema()['x-openregister-lifecycle']['initial']);
		self::assertTrue(self::declared(from: 'draft', to: 'effective'));
		self::assertTrue(self::declared(from: 'effective', to: 'withdrawn'));

		$withdrawnBy = self::schema()['properties']['withdrawnBy'];
		self::assertSame(['uuid', 'Decision'], [$withdrawnBy['format'], $withdrawnBy['$ref']]);

	}//end testADelegationComesIntoForceAndIsRevokedByADecision()

	/**
	 * Scenario: Undeclared transition rejected declaratively. Withdrawn is
	 * terminal and no edge leads from it back to effective.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegatie-mandaatregister/spec.md#requirement-req-dmr-002-declarative-status-lifecycle-with-intrekking-traced-to-a-revoking-decision
	 */
	public function testAWithdrawnDelegationCannotComeBackIntoForce(): void {
		self::assertContains('withdrawn', self::schema()['x-openregister-lifecycle']['terminal']);
		self::assertFalse(self::declared(from: 'withdrawn', to: 'effective'));
		self::assertFalse(self::declared(from: 'withdrawn', to: 'draft'));

	}//end testAWithdrawnDelegationCannotComeBackIntoForce()

	/**
	 * Scenario: Terminal and open-ended toedelingen stay silent. Both expiry
	 * reminder filters are evaluated against a withdrawn delegation ending in ten
	 * days and an in-force one without an end date: neither matches, while an
	 * in-force one ending in ten days does.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegatie-mandaatregister/spec.md#requirement-req-dmr-007-declarative-geldigheid-expiry-notifications
	 */
	public function testWithdrawnAndOpenEndedDelegationsGetNoExpiryReminder(): void {
		$today   = new \DateTimeImmutable('2026-06-01');
		$inTen   = $today->modify('+10 days')->format('Y-m-d');
		$matches = static function (array $filter, array $row) use ($today): bool {
			foreach ($filter as $field => $condition) {
				if (is_array($condition) === false) {
					if (($row[$field] ?? null) !== $condition) {
						return false;
					}

					continue;
				}

				self::assertSame('withinNext', $condition['operator']);
				if (isset($row[$field]) === false) {
					return false;
				}

				$until = $today->add(new \DateInterval($condition['value']));
				$date  = new \DateTimeImmutable($row[$field]);
				if ($date < $today || $date > $until) {
					return false;
				}
			}

			return true;
		};

		$withdrawn = ['status' => 'withdrawn', 'validTo' => $inTen];
		$openEnded = ['status' => 'effective'];
		$ending    = ['status' => 'effective', 'validTo' => $inTen];

		foreach (self::schema()['x-openregister-notifications'] as $name => $rule) {
			if (($rule['trigger']['type'] ?? null) !== 'scheduled') {
				continue;
			}

			$filter = $rule['trigger']['filter'];
			self::assertFalse($matches($filter, $withdrawn), $name . ' must skip a withdrawn delegation');
			self::assertFalse($matches($filter, $openEnded), $name . ' must skip an open-ended delegation');
			self::assertTrue($matches($filter, $ending), $name . ' must remind an in-force delegation ending in ten days');
		}

	}//end testWithdrawnAndOpenEndedDelegationsGetNoExpiryReminder()

	/**
	 * Scenario: Intrekking is live on the public register. The public read rule
	 * matches on the publication dates of the live object only, never on its
	 * status, so a published delegation that is revoked stays readable and shows
	 * status withdrawn without a republish.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegatie-mandaatregister/spec.md#requirement-req-dmr-005-public-register-via-the-or-published-predicate-on-the-live-object
	 */
	public function testARevocationIsLiveOnThePublicRead(): void {
		$public = array_values(
			array_filter(
				self::schema()['authorization']['read'],
				static fn (mixed $rule): bool => is_array($rule) === true && ($rule['group'] ?? null) === 'public'
			)
		);
		self::assertNotSame([], $public);
		foreach ($public as $rule) {
			self::assertSame([], array_diff(array_keys($rule['match']), ['publicationDate', 'depublicationDate']));
		}

		self::assertContains('withdrawn', self::schema()['properties']['status']['enum'] ?? self::schema()['x-openregister-lifecycle']['states']);

	}//end testARevocationIsLiveOnThePublicRead()

	/**
	 * Scenario: No enforcement without or outside a mandate. The decision's
	 * authority basis is optional, no Decision lifecycle edge carries a guard on
	 * it, and no PHP class in lib/ reads it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/delegatie-mandaatregister/spec.md#requirement-req-dmr-006-assistive-bevoegdheidsgrondslag-link-on-decision-never-enforcement
	 */
	public function testADecisionIsNeverGatedOnItsAuthorityBasis(): void {
		$decision = MergedRegisterSchema::forSlug(slug: 'decision');
		self::assertArrayHasKey('authorityBasis', $decision['properties']);
		self::assertNotContains('authorityBasis', ($decision['required'] ?? []));
		self::assertStringNotContainsString('authorityBasis', (string)json_encode($decision['x-openregister-lifecycle']));

		$readers = [];
		$files   = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../../lib', \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() === 'php' && str_contains((string)file_get_contents($file->getPathname()), 'authorityBasis') === true) {
				$readers[] = $file->getFilename();
			}
		}

		self::assertSame([], $readers);

	}//end testADecisionIsNeverGatedOnItsAuthorityBasis()
}//end class
