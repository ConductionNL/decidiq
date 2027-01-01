<?php

/**
 * Decidiq Series Timezone Settler
 *
 * Settles the IANA timezone a new meeting series is generated in.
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
 * @spec openspec/specs/meeting-series/spec.md#scenario-the-timezone-comes-from-the-body-then-from-the-creator
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads the template's body and the creator's setting and settles the series timezone.
 *
 * A body or setting that cannot be read counts as absent, so a series is never
 * blocked by a missing timezone.
 *
 * @spec openspec/specs/meeting-series/spec.md#requirement-req-msr-007-a-series-keeps-its-local-start-time-all-year
 */
class SeriesTimezoneSettler {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container (lazy-loads IConfig)
	 * @param LoggerInterface    $logger    The logger
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Settle the series timezone on the template: its own, else its body's, else the creator's.
	 *
	 * The writer stamps the template and copies `timezone` onto every instance,
	 * so the maintenance top-up later generates in the same zone.
	 *
	 * @param array<string, mixed> $run   The run so far (objectService, template)
	 * @param string               $actor Acting user UID
	 *
	 * @spec openspec/specs/meeting-series/spec.md#scenario-the-timezone-comes-from-the-body-then-from-the-creator
	 *
	 * @return array<string, mixed> The run with `template.timezone` set when one is usable
	 */
	public function settle(array $run, string $actor): array {
		$template = $run['template'];
		if (is_string($template['timezone'] ?? null) === true && $template['timezone'] !== '') {
			return $run;
		}

		$timezone = (new SeriesTimezoneResolver())->resolve(
			template: $template,
			body: $this->bodyOf(run: $run),
			userTimezone: $this->userTimezone(actor: $actor)
		);
		if ($timezone !== '') {
			$run['template']['timezone'] = $timezone;
		}

		return $run;

	}//end settle()

	/**
	 * The template's governance body payload, or [] when it has none or it cannot be read.
	 *
	 * @param array<string, mixed> $run The run so far (objectService, template)
	 *
	 * @spec openspec/specs/meeting-series/spec.md#scenario-the-timezone-comes-from-the-body-then-from-the-creator
	 *
	 * @return array<string, mixed> The body payload
	 */
	private function bodyOf(array $run): array {
		$bodyId = (string)($run['template']['governanceBody'] ?? '');
		if ($bodyId === '') {
			return [];
		}

		try {
			$entity = $run['objectService']->find(id: $bodyId, options: new ObjectFindOptions(register: 'decidiq', schema: 'governance-body'));
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: series timezone could not read the body', ['bodyId' => $bodyId, 'exception' => $e->getMessage()]);
			return [];
		}

		return $this->payloadOf(entity: $entity);

	}//end bodyOf()

	/**
	 * The payload of a loaded entity, or [] when nothing was loaded.
	 *
	 * @param mixed $entity The entity the object service returned
	 *
	 * @return array<string, mixed> The payload
	 */
	private function payloadOf(mixed $entity): array {
		if (is_object($entity) === false) {
			return [];
		}

		if (method_exists($entity, 'getObject') === true) {
			return $entity->getObject();
		}

		return (array)$entity->jsonSerialize();

	}//end payloadOf()

	/**
	 * The acting user's Nextcloud timezone, or '' when unset or unreadable.
	 *
	 * @param string $actor Acting user UID
	 *
	 * @spec openspec/specs/meeting-series/spec.md#scenario-the-timezone-comes-from-the-body-then-from-the-creator
	 *
	 * @return string The timezone name
	 */
	private function userTimezone(string $actor): string {
		try {
			$config = $this->container->get(IConfig::class);
		} catch (Throwable $e) {
			return '';
		}

		if (($config instanceof IConfig) === false) {
			return '';
		}

		return (string)$config->getUserValue($actor, 'core', 'timezone', '');

	}//end userTimezone()
}//end class
