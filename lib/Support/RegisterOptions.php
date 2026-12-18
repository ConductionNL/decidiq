<?php

/**
 * RegisterOptions: the find and save options for an object in this app's register.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Support
 * @package  OCA\Decidiq\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Decidiq\Support;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Builds the OpenRegister option objects that point at one schema of the
 * decidiq register, so a caller names the schema and not the three value
 * classes it takes to say so.
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the listeners and services that read and save objects
 */
class RegisterOptions {

	/**
	 * The register every option points at.
	 *
	 * @var string
	 */
	private const REGISTER = 'decidiq';

	/**
	 * Options to find objects of one schema.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return ObjectFindOptions The find options.
	 *
	 * @spec exclude infrastructure utility; exercised through its callers
	 */
	public function find(string $schema): ObjectFindOptions {
		return new ObjectFindOptions(register: self::REGISTER, schema: $schema);
	}//end find()

	/**
	 * Options to save an object of one schema.
	 *
	 * @param string      $schema The schema slug.
	 * @param string|null $uuid   The object's id when an existing object is saved under it, else null.
	 *
	 * @return ObjectSaveOptions The save options.
	 *
	 * @spec exclude infrastructure utility; exercised through its callers
	 */
	public function save(string $schema, ?string $uuid=null): ObjectSaveOptions {
		return new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: $schema), uuid: $uuid);
	}//end save()
}//end class
