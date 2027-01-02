<?php

/**
 * Tests for the publication guard on a document under geheimhouding.
 *
 * @category  Test
 * @package   OCA\Decidiq\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/decidiq
 *
 * @spec openspec/specs/embargo-geheimhouding/spec.md#requirement-req-emb-009-publication-guard-for-objects-under-active-geheimhouding
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\AccessDeniedException;
use OCA\Decidiq\Service\ConfidentialityRestrictions;
use OCA\Decidiq\Service\PublicationEligibilityService;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A document under an imposed or ratified geheimhouding is refused, naming both.
 */
class DocumentGeheimhoudingGuardTest extends TestCase {

	/**
	 * A service over a register holding the given restriction rows and objects.
	 *
	 * @param list<array<string, mixed>>         $restrictions The restriction rows findAll() answers.
	 * @param array<string, array<string,mixed>> $objects      Objects by schema.
	 *
	 * @return PublicationEligibilityService
	 */
	private function service(array $restrictions, array $objects): PublicationEligibilityService {
		$objectService = $this->createMock(type: ObjectServiceInterface::class);
		$objectService->method('findAll')->willReturn(['results' => $restrictions]);
		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use ($objects): ?object {
				$data = ($objects[(string)$options?->schema] ?? null);
				if ($data === null) {
					return null;
				}

				$entity = $this->createMock(type: ObjectEntity::class);
				$entity->method('jsonSerialize')->willReturn($data);
				return $entity;
			}
		);

		return new PublicationEligibilityService(
			logger: $this->createMock(type: LoggerInterface::class),
			objectService: $objectService,
			confidentiality: new ConfidentialityRestrictions(objectService: $objectService),
		);
	}//end service()

	/**
	 * A ratified geheimhouding refuses the document, naming the restriction and the ground citation.
	 *
	 * @return void
	 */
	public function testARatifiedRestrictionRefusesTheDocumentNamingItAndItsGround(): void {
		$service = $this->service(
			restrictions: [['id' => 'gh-1', 'targetDocument' => 'doc-1', 'lifecycle' => 'ratified', 'ground' => 'ground-1']],
			objects: [
				'ingekomen-stuk' => ['lifecycle' => 'disposed'],
				'confidentiality-ground' => ['citation' => 'Woo 5.1.2.e'],
			]
		);

		try {
			$service->assertEligible('incoming-document', 'doc-1');
			$this->fail(message: 'The document under geheimhouding was let through.');
		} catch (AccessDeniedException $e) {
			$this->assertStringContainsString(needle: 'gh-1', haystack: $e->getMessage());
			$this->assertStringContainsString(needle: 'Woo 5.1.2.e', haystack: $e->getMessage());
		}
	}//end testARatifiedRestrictionRefusesTheDocumentNamingItAndItsGround()

	/**
	 * The refusal comes before the eligibility rule: a document that is not yet routable is refused for its restriction.
	 *
	 * @return void
	 */
	public function testTheRefusalComesBeforeEligibilityIsEvaluated(): void {
		$service = $this->service(
			restrictions: [['id' => 'gh-2', 'targetDocument' => 'doc-2', 'lifecycle' => 'imposed', 'ground' => '']],
			objects: ['ingekomen-stuk' => ['lifecycle' => 'received']]
		);

		$this->expectException(exception: AccessDeniedException::class);
		$this->expectExceptionMessageMatches(regularExpression: '/geheimhouding gh-2/');
		$service->assertEligible('incoming-document', 'doc-2');
	}//end testTheRefusalComesBeforeEligibilityIsEvaluated()

	/**
	 * A lifted restriction no longer blocks: the normal eligibility rule answers instead.
	 *
	 * @return void
	 */
	public function testALiftedRestrictionDoesNotRefuseTheDocument(): void {
		$service = $this->service(
			restrictions: [['id' => 'gh-3', 'targetDocument' => 'doc-3', 'lifecycle' => 'lifted', 'ground' => 'ground-1']],
			objects: ['ingekomen-stuk' => ['lifecycle' => 'received']]
		);

		$this->expectException(exception: AccessDeniedException::class);
		$this->expectExceptionMessage(message: 'Only an incoming document whose routing the council confirmed can be published.');
		$service->assertEligible('incoming-document', 'doc-3');
	}//end testALiftedRestrictionDoesNotRefuseTheDocument()
}//end class
