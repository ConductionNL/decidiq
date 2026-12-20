<?php

/**
 * Decidiq Process Template Store
 *
 * Reads and writes process templates in OpenRegister for ProcessTemplateService,
 * and finds the template a governance body is assigned.
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/process-configuration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Support\RegisterOptions;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Process template storage.
 *
 * @spec openspec/specs/process-configuration/spec.md
 */
class ProcessTemplateStore {

	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService Reads and writes the templates
	 * @param LoggerInterface        $logger        Logs a skipped body template lookup
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * All process templates.
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return array<int, array<string, mixed>> The template objects
	 */
	public function all(): array {
		// The register/schema context MUST be nested under `filters`.
		// ObjectService::prepareFindAllConfig() reads ONLY
		// $config['filters']['register'] / ['schema'] — the top-level keys this
		// call used to pass are never inspected, so currentRegister/currentSchema
		// stayed null and MagicMapper::findAll() bailed out with
		// "called without register/schema context", returning [] after nothing
		// more than a logger->warning. HTTP 200, zero rows, no error: the
		// template list mounted with no <li>, which Playwright reports as
		// `hidden` (a zero-height box) rather than absent.
		//
		// `register`/`schema` are in MagicSearchHandler::getReservedParams(), so
		// they are stripped before applyObjectFilters() and cannot leak into the
		// WHERE clause as bogus property filters. Compare find() below, which
		// works because it passes them as TYPED PARAMETERS to find().
		$rows = $this->objectService->findAll(
			[
				'filters' => [
					'register' => 'decidiq',
					'schema' => 'process-template',
				],
				'limit' => 1000,
			]
		);

		$out = [];
		foreach ((array)$rows as $row) {
			$out[] = $this->toArray(row: $row);
		}

		return $out;
	}//end all()

	/**
	 * One object of a schema by id, or null when it does not exist.
	 *
	 * @param string $id     The object id
	 * @param string $schema The schema slug
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return array<string, mixed>|null
	 */
	public function find(string $id, string $schema): ?array {
		try {
			$entity = $this->objectService->find(id: $id, options: (new RegisterOptions())->find(schema: $schema));
		} catch (DoesNotExistException $e) {
			// OpenRegister throws for an unknown id instead of returning null.
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return $this->toArray(row: $entity);
	}//end find()

	/**
	 * Save a process template.
	 *
	 * @param array<string, mixed> $object The template
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return array<string, mixed> The saved template
	 */
	public function save(array $object): array {
		$saved = $this->objectService->saveObject(
			object: $object,
			options: (new RegisterOptions())->save(schema: 'process-template')
		);
		return $this->toArray(row: $saved);
	}//end save()

	/**
	 * Load the process-template object assigned to a governance body.
	 *
	 * Resolution: body.processTemplate is an identifier — first try it as a
	 * built-in slug, then as a UUID. Returns null (fail-soft) on any miss so the
	 * caller reverts to built-in domain behaviour.
	 *
	 * @param string|null $governanceBodyId The governance body UUID, or null
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return array<string, mixed>|null The template object, or null
	 */
	public function bodyTemplate(?string $governanceBodyId): ?array {
		try {
			$templateRef = $this->templateRefOfBody(governanceBodyId: (string)$governanceBodyId);
			if ($templateRef === '') {
				return null;
			}

			return $this->templateByRef(ref: $templateRef);
		} catch (Throwable $e) {
			$this->logger->debug('Decidiq: body template resolution skipped', ['error' => $e->getMessage()]);
			return null;
		}

	}//end bodyTemplate()


	/**
	 * The process-template reference a governance body carries, or '' when
	 * no body is named, the body is missing or it names none.
	 *
	 * @param string $governanceBodyId The governance-body id
	 *
	 * @return string
	 */
	private function templateRefOfBody(string $governanceBodyId): string {
		if ($governanceBodyId === '') {
			return '';
		}

		$bodyEntity = $this->objectService->find(
			id: $governanceBodyId,
			options: (new RegisterOptions())->find(schema: 'governance-body')
		);
		// A missing body (null) normalises to an empty array, so it names no template.
		$templateRef = ($this->toArray(row: $bodyEntity)['processTemplate'] ?? null);
		if (is_string($templateRef) === false) {
			return '';
		}

		return $templateRef;

	}//end templateRefOfBody()


	/**
	 * Load a template by an identifier that may be a built-in slug or a UUID.
	 *
	 * @param string $ref The processTemplate identifier
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return array<string, mixed>|null The template object, or null
	 */
	private function templateByRef(string $ref): ?array {
		// Try the slug first (built-in catalogue ids such as 'association-alv').
		// Register/schema nested under `filters` — see all() above for why the
		// top-level keys silently yielded zero rows.
		$rows = $this->objectService->findAll(
			[
				'limit' => 1,
				'filters' => [
					'register' => 'decidiq',
					'schema' => 'process-template',
					'slug' => $ref,
				],
			]
		);

		foreach ((array)$rows as $row) {
			return $this->toArray(row: $row);
		}

		// Fall back to a direct UUID lookup.
		return $this->find(id: $ref, schema: 'process-template');
	}//end templateByRef()

	/**
	 * Normalise an OpenRegister entity (or array) to a plain array.
	 *
	 * @param mixed $row The ObjectService row (ObjectEntity or array)
	 *
	 * @spec openspec/specs/process-configuration/spec.md
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return (array)$row->jsonSerialize();
		}

		if (is_array($row) === true) {
			return $row;
		}

		return [];
	}//end toArray()
}//end class
