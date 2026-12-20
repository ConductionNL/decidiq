<?php

/**
 * Decidiq Paper Folder Owner
 *
 * Finds the meeting or agenda item whose folder holds a paper.
 *
 * @category Listener
 * @package  OCA\Decidiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/agenda-management/spec.md#requirement-req-opdf-001-an-office-paper-added-to-a-meeting-or-agenda-item-is-converted-to-pdf
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Listener;

use OCA\Decidiq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\Files\File;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Owner lookup for OfficePaperAddedListener.
 *
 * @spec openspec/specs/agenda-management/spec.md#requirement-req-opdf-001-an-office-paper-added-to-a-meeting-or-agenda-item-is-converted-to-pdf
 */
class PaperFolderOwner {

	/**
	 * The schemas whose folders hold papers.
	 *
	 * @var array<int, string>
	 */
	private const SCHEMAS = ['agenda-item', 'meeting'];

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface          $objectService  The OpenRegister object service.
	 * @param ListenerSchemaResolverInterface $schemaResolver Reads an object's schema slug.
	 * @param LoggerInterface                 $logger         The logger.
	 *
	 * @spec openspec/specs/agenda-management/spec.md#requirement-req-opdf-001-an-office-paper-added-to-a-meeting-or-agenda-item-is-converted-to-pdf
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The meeting or agenda item whose folder holds a file, or null.
	 *
	 * OpenRegister names an object's folder after its uuid; a uuid folder no
	 * meeting or agenda item owns is left alone.
	 *
	 * @param File $node The file
	 *
	 * @return array{objectId: string, schema: string}|null
	 *
	 * @spec openspec/specs/agenda-management/spec.md#requirement-req-opdf-001-an-office-paper-added-to-a-meeting-or-agenda-item-is-converted-to-pdf
	 */
	public function paperOwner(File $node): ?array {
		try {
			$folderName = $node->getParent()->getName();
		} catch (Throwable) {
			return null;
		}

		if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $folderName) !== 1) {
			return null;
		}

		$schema = $this->ownerSchema(uuid: $folderName);
		if ($schema === null) {
			return null;
		}

		return ['objectId' => $folderName, 'schema' => $schema];
	}//end paperOwner()

	/**
	 * The schema of the decidiq object a folder belongs to, or null when the
	 * uuid names no meeting or agenda item.
	 *
	 * @param string $uuid The folder name.
	 *
	 * @spec openspec/specs/agenda-management/spec.md#requirement-req-opdf-001-an-office-paper-added-to-a-meeting-or-agenda-item-is-converted-to-pdf
	 *
	 * @return string|null
	 */
	private function ownerSchema(string $uuid): ?string {
		try {
			$found = $this->objectService->find(id: $uuid, options: new ObjectFindOptions(register: 'decidiq'), _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			$this->logger->debug('Decidiq: no decidiq object for a new paper folder', ['folder' => $uuid, 'error' => $e->getMessage()]);
			return null;
		}

		if ($found === null) {
			return null;
		}

		// OpenRegister's find() falls back to a lookup without the schema, so
		// the schema is read off the object, never assumed from the call.
		$slug = $this->schemaResolver->schemaSlug(entity: $found, row: $found->getObject());
		if (in_array($slug, self::SCHEMAS, true) === false) {
			return null;
		}

		return $slug;
	}//end ownerSchema()
}//end class
