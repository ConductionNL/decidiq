<?php

/**
 * What ObjectListenerRegistrar subscribed, read from wherever it went.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\Decidiq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Support;

/**
 * The registrar subscribes through OpenRegister's filtered subscription when
 * OpenRegister is installed, and falls back to IEventDispatcher::addServiceListener()
 * when it is not. A pure-unit run sees only the fallback; a full-server run with
 * OpenRegister enabled sees only the filtered registry. A test that asserts a
 * listener is subscribed has to read both, or it passes in one mode and fails
 * in the other.
 */
final class ObjectSubscriptions {

	/**
	 * OpenRegister's filtered-subscription registry, named as a string: the
	 * class only exists when OpenRegister is installed.
	 *
	 * @var string
	 */
	private const SUBSCRIPTION = 'OCA\\OpenRegister\\Event\\ObjectEventSubscription';

	/**
	 * The [event, listener] pairs subscribed through the dispatcher, followed by
	 * those OpenRegister's filtered registry holds, each event's listeners in
	 * the order they were declared.
	 *
	 * @param array<int,array{0:string,1:string}> $serviceListeners Pairs the dispatcher double recorded
	 *
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function with(array $serviceListeners): array {
		$registry = self::SUBSCRIPTION;
		if (class_exists(class: $registry) === false || method_exists(object_or_class: $registry, method: 'subscribedListeners') === false) {
			return $serviceListeners;
		}

		foreach ($registry::subscribedListeners() as $event => $listeners) {
			foreach ($listeners as $listener) {
				$serviceListeners[] = [$event, $listener];
			}
		}

		return $serviceListeners;
	}//end with()
}//end class
