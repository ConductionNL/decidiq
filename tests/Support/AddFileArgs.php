<?php

/**
 * Reads FileService::addFile() arguments by name, whatever the installed signature.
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

use ReflectionMethod;
use ReflectionParameter;

/**
 * The test stub declares addFile($objectEntity, $fileName, $content, ...), but
 * OpenRegister's FileService starts with ($target, $upload, $content, ...) and
 * takes `objectEntity` and `fileName` by name further down. A mock hands its
 * callback the arguments in the mocked signature's order, so a callback that
 * reads them by position gets null for the object in a full-server run. This
 * maps them by the loaded signature's parameter names instead.
 */
final class AddFileArgs {

	/**
	 * The object, file name and content an addFile() double received.
	 *
	 * @param array<int|string,mixed> $args What the double's variadic callback received
	 *
	 * @return array{objectEntity: mixed, fileName: mixed, content: mixed}
	 */
	public static function of(array $args): array {
		$names = array_map(
			static fn (ReflectionParameter $parameter): string => $parameter->getName(),
			(new ReflectionMethod(objectOrMethod: 'OCA\\OpenRegister\\Service\\FileService', method: 'addFile'))->getParameters()
		);

		$named = [];
		foreach ($args as $key => $value) {
			$named[is_int(value: $key) === true ? ($names[$key] ?? $key) : $key] = $value;
		}

		return [
			'objectEntity' => ($named['objectEntity'] ?? ($named['target'] ?? null)),
			'fileName'     => ($named['fileName'] ?? ($named['upload'] ?? null)),
			'content'      => ($named['content'] ?? null),
		];
	}//end of()
}//end class
