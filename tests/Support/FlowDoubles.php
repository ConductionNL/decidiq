<?php

/**
 * Flow and task values for tests, typed like the installed OpenRegister.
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

use OCA\OpenRegister\Db\Task;

/**
 * OpenRegister's flow mappers and task services declare `Flow` and `Task`
 * return types, so a mock of them refuses any other object in a full-server
 * run. The pure-unit stubs declare `object` and ship no `Flow` class. These
 * factories return the real entity when OpenRegister provides it and an
 * equivalent plain double when it does not, so one test holds in both runs.
 */
final class FlowDoubles {

	/**
	 * OpenRegister's flow entity, named as a string: it only exists when
	 * OpenRegister is installed.
	 *
	 * @var string
	 */
	private const FLOW = 'OCA\\OpenRegister\\Db\\Flow';

	/**
	 * A flow with a name, uuid and nodes.
	 *
	 * @param string                          $name  The flow name
	 * @param string                          $uuid  The flow uuid
	 * @param array<int,array<string,mixed>> $nodes The flow nodes
	 *
	 * @return object The flow
	 */
	public static function flow(string $name, string $uuid = '', array $nodes = []): object {
		$class = self::FLOW;
		if (class_exists(class: $class) === true) {
			$flow = new $class();
			$flow->setName($name);
			$flow->setUuid($uuid);
			$flow->setNodes($nodes);
			return $flow;
		}

		return new class($name, $uuid, $nodes) {
			/**
			 * @param string                          $name  The flow name
			 * @param string                          $uuid  The flow uuid
			 * @param array<int,array<string,mixed>> $nodes The flow nodes
			 */
			public function __construct(private string $name, private string $uuid, private array $nodes) {
			}

			public function getName(): string {
				return $this->name;
			}

			public function getUuid(): string {
				return $this->uuid;
			}

			public function getNodes(): array {
				return $this->nodes;
			}
		};
	}//end flow()

	/**
	 * A published flow version, as FlowVersionService::publish() answers.
	 *
	 * @return object The version
	 */
	public static function flowVersion(): object {
		$class = 'OCA\\OpenRegister\\Db\\FlowVersion';
		if (class_exists(class: $class) === true) {
			return new $class();
		}

		return new \stdClass();
	}//end flowVersion()

	/**
	 * A task, as a task service answers with one.
	 *
	 * @return Task The task
	 */
	public static function task(): Task {
		return new Task();
	}//end task()
}//end class
