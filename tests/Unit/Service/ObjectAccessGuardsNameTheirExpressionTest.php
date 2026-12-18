<?php

/**
 * Every app-side object-access guard says why the rule is not declared on the schema.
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

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * OpenRegister's object-access contract (change an-app-declares-object-access-rather-than-guarding-it):
 * access that depends on an object's own data is declared in the schema's `authorization` block. A guard
 * in a consuming app is allowed only where the rule cannot be expressed that way, and it carries a comment
 * naming the expression it tried and why it failed.
 *
 * A guard is any `lib/Service/*Guard.php` that loads an object and decides for a caller. A new one without
 * the comment fails here, so the question "could this be declared?" is asked when the guard is written.
 *
 * @spec exclude Source contract over OpenRegister's object-access-contract; no decidiq behaviour changes.
 */
class ObjectAccessGuardsNameTheirExpressionTest extends TestCase {

	/**
	 * The guards measured on 5 Dec 2026; the scan must keep finding each of them.
	 *
	 * @var string[]
	 */
	private const KNOWN = [
		'AgendaAuthorizationGuard',
		'BoardEvaluationAccessGuard',
		'ConflictOfInterestAuthorizationGuard',
		'DecisionIntegrationAuthorizationGuard',
		'GovernanceScopeGuard',
		'MinutesAccessGuard',
		'PublicationStaffGuard',
		'TranscriptionStaffGuard',
		'VoteCastGuard',
		'VotingRoundGuard',
	];

	/**
	 * Each object-access guard names the declarative expression it tried and why it fails.
	 *
	 * @return void
	 */
	public function testEveryObjectAccessGuardNamesTheExpressionItTried(): void {
		$guards = $this->objectAccessGuards();

		foreach (self::KNOWN as $known) {
			$this->assertArrayHasKey($known, $guards, $known . ' is no longer found by the scan; update KNOWN or the scan');
		}

		foreach ($guards as $name => $source) {
			$this->assertStringContainsString(
				'Declarative expression tried (object-access-contract):',
				$source,
				$name . ' decides object access in the app: name the expression it tried, or declare the rule'
			);
			$this->assertMatchesRegularExpression(
				'/Why it fails:\n \* - \S/',
				$source,
				$name . ' names an expression but not why it fails'
			);
		}
	}//end testEveryObjectAccessGuardNamesTheExpressionItTried()

	/**
	 * The guard sources that load an object and decide for a caller, keyed by class name.
	 *
	 * @return array<string, string>
	 */
	private function objectAccessGuards(): array {
		$found = [];
		foreach ((array)glob(__DIR__ . '/../../../lib/Service/*Guard.php') as $path) {
			$source = (string)file_get_contents((string)$path);
			// A guard may load its objects through a sibling resolver it delegates to.
			$resolver = preg_replace('/Guard\.php$/', 'SubjectResolver.php', (string)$path);
			$loaded   = $source;
			if (is_file((string)$resolver) === true) {
				$loaded .= (string)file_get_contents((string)$resolver);
			}

			$loads  = (preg_match('/->find\(/', $loaded) === 1);
			$caller = (preg_match('/IUserSession|isAdmin\(|\$callerUid|\$userId|nextcloudUid/', $source) === 1);
			if ($loads === true && $caller === true) {
				$found[basename((string)$path, '.php')] = $source;
			}
		}

		return $found;
	}//end objectAccessGuards()
}//end class
