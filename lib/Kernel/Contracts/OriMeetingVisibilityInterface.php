<?php

/**
 * Contract of OriMeetingVisibility
 *
 * The public surface of OriMeetingVisibility that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Decidiq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/decidiq
 *
 * @spec exclude Structural contract, no functional requirement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Kernel\Contracts;

/**
 * Contract of OriMeetingVisibility.
 *
 * @category Kernel
 * @package  OCA\Decidiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/decidiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface OriMeetingVisibilityInterface {

	/**
	 * Whether this rule judges an ORI resource.
	 *
	 * @param string $resource The ORI resource slug
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/ori-anonymous-visibility/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public function judges(string $resource): bool;

	/**
	 * The OpenRegister filters for a judged resource's list.
	 *
	 * @param string               $resource The ORI resource slug
	 * @param array<string, mixed> $filters  The register and schema filters
	 *
	 * @return array<string, mixed> The filters
	 *
	 * @spec openspec/changes/ori-anonymous-visibility/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public function filters(string $resource, array $filters): array;

	/**
	 * The objects of a list an anonymous caller may see; other resources pass unchanged.
	 *
	 * @param string   $resource The ORI resource slug
	 * @param iterable $objects  The objects the list read
	 *
	 * @return iterable The visible objects
	 *
	 * @spec openspec/changes/ori-anonymous-visibility/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public function visibleObjects(string $resource, iterable $objects): iterable;

	/**
	 * Whether an anonymous caller may see one meeting or agenda item.
	 *
	 * @param string               $resource `events` or `agendaitems`
	 * @param array<string, mixed> $object   The meeting or agenda item
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/ori-anonymous-visibility/specs/ori-api/spec.md#requirement-req-ori-008-the-public-ori-api-serves-public-meetings-their-public-agenda-items-and-every-governance-body
	 */
	public function shows(string $resource, array $object): bool;
}//end interface
