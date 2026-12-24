<?php

/**
 * Unit tests for the edge paths of ConfidentialPapers.
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Kernel\Contracts\AuditLogServiceInterface;
use OCA\Decidiq\Service\ConfidentialPapers;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Blank ids, papers without a file, entity rows, unreadable schemas and unmatched portal accounts.
 */
#[CoversClass(\OCA\Decidiq\Service\ConfidentialPapers::class)]
class ConfidentialPapersCoverageTest extends TestCase {

	/**
	 * Rows per schema, or a throwable to raise.
	 *
	 * @var array<string, list<mixed>|\Throwable>
	 */
	private array $rows = [];

	/**
	 * The audit log.
	 *
	 * @var AuditLogServiceInterface&MockObject
	 */
	private AuditLogServiceInterface&MockObject $audit;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Service under test.
	 *
	 * @var ConfidentialPapers
	 */
	private ConfidentialPapers $papers;

	/**
	 * Build the service over a row-serving object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config): array {
				$rows = ($this->rows[$config['filters']['schema']] ?? []);
				if ($rows instanceof \Throwable) {
					throw $rows;
				}

				return ['results' => $rows];
			}
		);
		$this->audit  = $this->createMock(AuditLogServiceInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->papers = new ConfidentialPapers(
			objectService: $objects,
			auditLog: $this->audit,
			appConfig: $this->createMock(IAppConfig::class),
			logger: $this->logger
		);
	}//end setUp()

	/**
	 * A blank item id lists nothing and reads nothing.
	 *
	 * @return void
	 */
	public function testBlankItemIdListsNothing(): void {
		$this->rows['agenda-item'] = new \RuntimeException('must not be read');
		$this->logger->expects(self::never())->method('warning');

		$this->assertSame([], $this->papers->papers(itemId: ''));
	}//end testBlankItemIdListsNothing()

	/**
	 * An unreadable agenda is logged and lists nothing.
	 *
	 * @return void
	 */
	public function testUnreadableAgendaIsLogged(): void {
		$this->rows['agenda-item'] = new \RuntimeException('index down');
		$this->logger->expects(self::once())->method('warning')
			->with('Decidiq: could not read agenda-item for the portal', ['exception' => 'index down']);

		$this->assertSame([], $this->papers->papers(itemId: 'item-1'));
	}//end testUnreadableAgendaIsLogged()

	/**
	 * Entity rows are read; papers without an id or a usable file id are left out.
	 *
	 * @return void
	 */
	public function testEntityRowsAndPapersWithoutFile(): void {
		$item = $this->createMock(ObjectEntity::class);
		$item->method('jsonSerialize')->willReturn(['@self' => ['id' => 'item-1'], 'slug' => 'grond', 'public' => false]);
		$this->rows['agenda-item']      = [$item, 'junk'];
		$this->rows['digital-document'] = [
			['id' => 'doc-ok', 'fileId' => '17', 'agendaItem' => 'grond', '@self' => ['created' => '2026-01-01']],
			['id' => 'doc-nofile', 'fileId' => '', 'agendaItem' => 'item-1'],
			['id' => 'doc-float', 'fileId' => 1.5, 'agendaItem' => 'item-1'],
			['fileId' => 3, 'agendaItem' => 'item-1'],
		];

		$entries = $this->papers->papers(itemId: 'grond');

		$this->assertSame(
			[
				[
					'id'    => 'doc-ok',
					'title' => 'doc-ok',
					'kind'  => 'document',
					'date'  => '2026-01-01',
					'file'  => ['register' => 'decidiq', 'schema' => 'digital-document', 'id' => 'doc-ok', 'fileId' => '17'],
				],
			],
			$entries
		);
	}//end testEntityRowsAndPapersWithoutFile()

	/**
	 * An opening without a portal account, or with one no person carries, is logged without a person.
	 *
	 * @return void
	 */
	public function testOpeningWithoutMatchingPerson(): void {
		$this->rows['agenda-item']      = [['id' => 'item-1', 'public' => false]];
		$this->rows['digital-document'] = [['id' => 'doc-1', 'fileId' => 1, 'agendaItem' => 'item-1']];
		$this->rows['person']           = [['id' => 'p-1', 'portalAccountRef' => 'someone-else']];
		$persons = [];
		$this->audit->expects(self::exactly(2))->method('append')->willReturnCallback(
			static function (string $actor, string $action, array $objectUids, array $payload) use (&$persons): array {
				$persons[] = [$actor, $payload['person']];
				return ['success' => true];
			}
		);

		$this->assertTrue($this->papers->opened(itemId: 'item-1', documentId: 'doc-1', subject: []));
		$this->assertTrue($this->papers->opened(itemId: 'item-1', documentId: 'doc-1', subject: ['subjectRef' => 'acct-9']));

		$this->assertSame([['portal:', ''], ['portal:acct-9', '']], $persons);
	}//end testOpeningWithoutMatchingPerson()

}//end class
