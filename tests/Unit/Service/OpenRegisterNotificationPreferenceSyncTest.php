<?php

/**
 * Unit tests for OpenRegisterNotificationPreferenceSync.
 *
 * Covers mirroring decidiq's notification switches onto OpenRegister's
 * per-user overrides (issue #1381), and the fail-soft paths when
 * OpenRegister's preference service is missing or refuses a write.
 *
 * @category Test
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
 * @spec openspec/specs/user-settings/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Service\NotificationPreferenceService;
use OCA\Decidiq\Service\OpenRegisterNotificationPreferenceSync;
use OCA\OpenRegister\Kernel\Contracts\NotificationPreferencesInterface;
use OCA\OpenRegister\Kernel\Contracts\PreferenceAddress;
use OCA\OpenRegister\Kernel\Contracts\PreferenceWrite;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;

/**
 * Tests for OpenRegisterNotificationPreferenceSync.
 *
 * @spec openspec/specs/user-settings/spec.md
 */
class OpenRegisterNotificationPreferenceSyncTest extends TestCase {

	/**
	 * Build the sync with a container that holds the given OpenRegister double.
	 *
	 * @param NotificationPreferencesInterface|null $openRegisterPreferences OpenRegister's preference service double, or null when absent.
	 * @param \Psr\Log\LoggerInterface|null $logger                  Logger (defaults to a NullLogger).
	 *
	 * @return OpenRegisterNotificationPreferenceSync
	 */
	private function buildSync(
		?NotificationPreferencesInterface $openRegisterPreferences,
		?\Psr\Log\LoggerInterface $logger = null
	): OpenRegisterNotificationPreferenceSync {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($openRegisterPreferences) {
				if ($id === NotificationPreferencesInterface::class && $openRegisterPreferences !== null) {
					return $openRegisterPreferences;
				}

				throw new class('not found: ' . $id) extends \Exception implements NotFoundExceptionInterface {
				};
			}
		);

		return new OpenRegisterNotificationPreferenceSync(container: $container, logger: ($logger ?? new NullLogger()));
	}//end buildSync()

	/**
	 * Build a logger that records the messages it is given.
	 *
	 * @return AbstractLogger
	 */
	private function recordingLogger(): AbstractLogger {
		return new class extends AbstractLogger {

			/**
			 * Recorded messages.
			 *
			 * @var string[]
			 */
			public array $messages = [];

			/**
			 * Record a log line.
			 *
			 * @param mixed                $level   The level.
			 * @param string|\Stringable   $message The message.
			 * @param array<string, mixed> $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|\Stringable $message, array $context = []): void {
				$this->messages[] = (string)$message;
			}
		};
	}//end recordingLogger()

	/**
	 * A switch turned off silences the notices OpenRegister sends from the
	 * schema declarations (issue #1381): the sync writes OpenRegister's
	 * per-user override for each of them, and clears it for a switch that is on.
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 *
	 * @return void
	 */
	public function testSwitchesReachTheDeclaredOpenRegisterNotices(): void {
		$overrides = new class implements NotificationPreferencesInterface {

			/**
			 * Recorded overrides, keyed `<user>|<schema>/<key>`.
			 *
			 * @var array<string, array<string, mixed>|null>
			 */
			public array $written = [];

			/**
			 * Mirrors OpenRegister's storeOverride(): the party is the user.
			 *
			 * @param PreferenceWrite $write The user, the address and the override (null clears it).
			 *
			 * @return void
			 */
			public function storeOverride(PreferenceWrite $write): void {
				$this->written[$write->party . '|' . $write->address->schemaSlug . '/' . $write->address->notificationKey] = $write->value;
			}

			/**
			 * Not used by the sync.
			 *
			 * @param string $userId The user.
			 * @param array  $scopes Scopes.
			 *
			 * @return array<string, mixed>
			 */
			public function getEffectiveForUser(string $userId, array $scopes = []): array {
				return [];
			}

			/**
			 * Not used by the sync.
			 *
			 * @param string            $groupId The group.
			 * @param PreferenceAddress $address The address.
			 *
			 * @return array<string, mixed>|null
			 */
			public function groupDefaultAt(string $groupId, PreferenceAddress $address): ?array {
				return null;
			}

			/**
			 * Not used by the sync.
			 *
			 * @param string            $userId  The user.
			 * @param PreferenceAddress $address The address.
			 *
			 * @return array<string, mixed>|null
			 */
			public function overrideAt(string $userId, PreferenceAddress $address): ?array {
				return null;
			}

			/**
			 * Not used by the sync.
			 *
			 * @param PreferenceWrite $write The write.
			 *
			 * @return void
			 */
			public function storeGroupDefault(PreferenceWrite $write): void {
			}
		};

		$merged = array_merge(
			NotificationPreferenceService::DEFAULTS,
			['decisionPublished' => false, 'taskAssigned' => false]
		);
		$this->buildSync(openRegisterPreferences: $overrides)->sync(personId: 'alice', merged: $merged);

		self::assertSame(
			expected: [
				'alice|decision/decisionPublished' => ['enabled' => false],
				'alice|action-item/actionAssigned' => ['enabled' => false],
				'alice|action-item/actionItemAssignedToYou' => ['enabled' => false],
				'alice|meeting/meetingStartingSoon' => null,
			],
			actual: $overrides->written,
			message: 'Off switches store enabled:false; on switches clear the override'
		);

	}//end testSwitchesReachTheDeclaredOpenRegisterNotices()

	/**
	 * Without OpenRegister's preference service nothing is written and the gap is logged.
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 *
	 * @return void
	 */
	public function testMissingOpenRegisterPreferencesIsLoggedNotThrown(): void {
		$logger = $this->recordingLogger();
		$this->buildSync(openRegisterPreferences: null, logger: $logger)->sync(
			personId: 'alice',
			merged: NotificationPreferenceService::DEFAULTS
		);

		self::assertCount(expectedCount: 1, haystack: $logger->messages);
		self::assertStringContainsString(needle: 'OpenRegister notification preferences unavailable', haystack: $logger->messages[0]);

	}//end testMissingOpenRegisterPreferencesIsLoggedNotThrown()

	/**
	 * A refused override is logged and the remaining notices are still written.
	 *
	 * @spec openspec/specs/user-settings/spec.md
	 *
	 * @return void
	 */
	public function testARefusedOverrideDoesNotStopTheOthers(): void {
		$overrides = new class implements NotificationPreferencesInterface {

			/**
			 * Notices that were written.
			 *
			 * @var string[]
			 */
			public array $written = [];

			/**
			 * Refuses the decision notice, records the rest.
			 *
			 * @param PreferenceWrite $write The user, the address and the override (null clears it).
			 *
			 * @return void
			 */
			public function storeOverride(PreferenceWrite $write): void {
				if ($write->address->schemaSlug === 'decision') {
					throw new \RuntimeException('refused');
				}

				$this->written[] = $write->address->schemaSlug . '/' . $write->address->notificationKey;
			}

			/**
			 * Not used by the sync.
			 *
			 * @param string $userId The user.
			 * @param array  $scopes Scopes.
			 *
			 * @return array<string, mixed>
			 */
			public function getEffectiveForUser(string $userId, array $scopes = []): array {
				return [];
			}

			/**
			 * Not used by the sync.
			 *
			 * @param string            $groupId The group.
			 * @param PreferenceAddress $address The address.
			 *
			 * @return array<string, mixed>|null
			 */
			public function groupDefaultAt(string $groupId, PreferenceAddress $address): ?array {
				return null;
			}

			/**
			 * Not used by the sync.
			 *
			 * @param string            $userId  The user.
			 * @param PreferenceAddress $address The address.
			 *
			 * @return array<string, mixed>|null
			 */
			public function overrideAt(string $userId, PreferenceAddress $address): ?array {
				return null;
			}

			/**
			 * Not used by the sync.
			 *
			 * @param PreferenceWrite $write The write.
			 *
			 * @return void
			 */
			public function storeGroupDefault(PreferenceWrite $write): void {
			}
		};

		$logger = $this->recordingLogger();
		$this->buildSync(openRegisterPreferences: $overrides, logger: $logger)->sync(
			personId: 'alice',
			merged: NotificationPreferenceService::DEFAULTS
		);

		self::assertSame(
			expected: ['action-item/actionAssigned', 'action-item/actionItemAssignedToYou', 'meeting/meetingStartingSoon'],
			actual: $overrides->written
		);
		self::assertSame(expected: ['Decidiq: could not apply a notification switch to OpenRegister'], actual: $logger->messages);

	}//end testARefusedOverrideDoesNotStopTheOthers()
}//end class
