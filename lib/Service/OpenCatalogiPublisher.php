<?php

/**
 * Decidiq OpenCatalogi Publisher
 *
 * Routes derived publication payloads into a configured OpenCatalogi catalog
 * and retracts them on withdraw. Degrades gracefully when OpenCatalogi is
 * absent (the caller surfaces a staff-visible warning).
 *
 * @category Service
 * @package  OCA\Decidiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/public-publication/spec.md
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Thin adapter over OpenCatalogi's publication API.
 *
 * Mirrors OriPublicationService's OpenCatalogi-absent graceful-degrade posture:
 * when the OpenCatalogi publication service cannot be resolved, publish/retract
 * fail honestly (returning '' / false) so the caller can mark the
 * PublicationRecord pending and warn staff — never a silent success.
 *
 * @spec openspec/specs/public-publication/spec.md
 */
class OpenCatalogiPublisher {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container (lazy OpenCatalogi service).
	 * @param IAppManager $appManager Detects OpenCatalogi presence.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Create a publication for a payload in the given catalog.
	 *
	 * @param string $catalogId Target OpenCatalogi catalog id.
	 * @param string $payloadId UUID of the published PublicationPayload object.
	 * @param array<string,mixed> $payload The payload data (for catalog metadata).
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return string The catalog publication reference, or '' on failure/degrade.
	 */
	public function publish(string $catalogId, string $payloadId, array $payload): string {
		if ($this->appManager->isEnabledForAnyone('opencatalogi') === false) {
			return '';
		}

		$service = $this->resolvePublicationService();
		if ($service === null) {
			return '';
		}

		try {
			$publication = $service->saveObject(
				object: [
					'title' => (string)($payload['title'] ?? ''),
					'summary' => (string)($payload['title'] ?? ''),
					'catalog' => $catalogId,
					'published' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
					'reference' => $payloadId,
					'register' => 'decidiq',
					'schema' => 'publication-payload',
				],
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'opencatalogi', schema: 'publication'))
			);

			return $this->referenceOf(publication: $publication);
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq publication: OpenCatalogi publish failed', ['exception' => $e->getMessage()]);
			return '';
		}//end try

	}//end publish()

	/**
	 * Extract the catalog publication reference from whatever OpenCatalogi returned.
	 *
	 * Reads a declared getUuid(), then the serialized id/uuid/@self.id. `ObjectEntity::getUuid()` is
	 * served by `Entity::__call()`, so a `method_exists()` guard on it was
	 * false for every real entity and never ran; `jsonSerialize()` injects `id`
	 * from the uuid. Returns '' — and logs a warning — when no usable
	 * reference is present (#400).
	 *
	 * @param mixed $publication The saveObject() return value.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return string The catalog publication reference, or '' when absent.
	 */
	private function referenceOf(mixed $publication): string {
		// A declared getUuid() (a typed wrapper) still wins; ObjectEntity itself
		// answers it only through __call(), so it is read from jsonSerialize().
		$reference = $this->declaredUuidOf(publication: $publication);
		if ($reference === '') {
			$reference = $this->serializedIdOf(publication: $publication);
		}

		if ($reference !== '') {
			return $reference;
		}

		$this->logger->warning('Decidiq publication: OpenCatalogi publication has no derivable reference', ['type' => get_debug_type($publication)]);
		return '';
	}//end referenceOf()

	/**
	 * The uuid a publication declares through its own getUuid(), or ''.
	 *
	 * @param mixed $publication The saveObject() return value.
	 *
	 * @return string
	 */
	private function declaredUuidOf(mixed $publication): string {
		if (is_object($publication) === false || method_exists($publication, 'getUuid') === false) {
			return '';
		}

		$uuid = $publication->getUuid();
		if (is_string($uuid) === false) {
			return '';
		}

		return $uuid;
	}//end declaredUuidOf()

	/**
	 * The id, uuid or @self.id a publication serialises, or ''.
	 *
	 * @param mixed $publication The saveObject() return value.
	 *
	 * @return string
	 */
	private function serializedIdOf(mixed $publication): string {
		if (is_object($publication) === false || method_exists($publication, 'jsonSerialize') === false) {
			return '';
		}

		$data = $publication->jsonSerialize();
		$id   = ($data['id'] ?? $data['uuid'] ?? ($data['@self']['id'] ?? null));
		if (is_string($id) === false) {
			return '';
		}

		return $id;
	}//end serializedIdOf()

	/**
	 * Retract a previously-created catalog publication.
	 *
	 * @param string $catalogPublication The catalog publication reference.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return bool True when retraction succeeded; false to mark pending + warn.
	 */
	public function retract(string $catalogPublication): bool {
		if ($catalogPublication === '') {
			return true;
		}

		if ($this->appManager->isEnabledForAnyone('opencatalogi') === false) {
			return false;
		}

		$service = $this->resolvePublicationService();
		if ($service === null) {
			return false;
		}

		try {
			$service->deleteObject(
				new ObjectDeletion(
					uuid: $catalogPublication,
					target: new ObjectFindTarget(register: 'opencatalogi', schema: 'publication')
				)
			);
			return true;
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq publication: OpenCatalogi retraction failed', ['exception' => $e->getMessage()]);
			return false;
		}

	}//end retract()

	/**
	 * Resolve OpenCatalogi's ObjectService, or null when unavailable.
	 *
	 * @spec openspec/specs/public-publication/spec.md
	 *
	 * @return object|null
	 */
	private function resolvePublicationService(): ?object {
		try {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq publication: OpenCatalogi ObjectService unresolvable', ['exception' => $e->getMessage()]);
			return null;
		}

	}//end resolvePublicationService()
}//end class
