<?php

/**
 * Decidiq CaseDocumentServiceCoverageTest
 *
 * @category Test
 * @package  OCA\Decidiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>.
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Decidiq\Tests\Unit\Service;

use OCA\Decidiq\Exception\CaseSystemException;
use OCA\Decidiq\Service\CaseDocumentService;
use OCA\Decidiq\Service\CaseExchangeRecords;
use OCA\Decidiq\Service\CaseSystemClient;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The refusals and the failed-download line of the case document service.
 */
#[CoversClass(\OCA\Decidiq\Service\CaseDocumentService::class)]
#[UsesClass(\OCA\Decidiq\Exception\CaseSystemException::class)]
class CaseDocumentServiceCoverageTest extends TestCase {

	private ObjectServiceInterface $objects;

	private CaseSystemClient $client;

	private CaseExchangeRecords $records;

	private ContainerInterface $container;

	/**
	 * Mocks for every collaborator.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects   = $this->createMock(ObjectServiceInterface::class);
		$this->client    = $this->createMock(CaseSystemClient::class);
		$this->records   = $this->createMock(CaseExchangeRecords::class);
		$this->container = $this->createMock(ContainerInterface::class);
	}//end setUp()

	/**
	 * The service, optionally with a translator that marks its output.
	 *
	 * @param bool $l10n Whether to pass a translator.
	 *
	 * @return CaseDocumentService
	 */
	private function service(bool $l10n=true): CaseDocumentService {
		$translator = null;
		if ($l10n === true) {
			$translator = $this->createMock(IL10N::class);
			$translator->method('t')->willReturnCallback(static fn (string $text): string => 'NL:' . $text);
		}

		return new CaseDocumentService($this->objects, $this->client, $this->records, $this->container, $translator);
	}//end service()

	/**
	 * Let find() return an item with the given data.
	 *
	 * @param array<string,mixed>|null $data The item, or null for not found.
	 *
	 * @return void
	 */
	private function item(?array $data): void {
		$entity = null;
		if ($data !== null) {
			$entity = $this->createMock(ObjectEntity::class);
			$entity->method('getObject')->willReturn($data);
		}

		$this->objects->method('find')->willReturn($entity);
	}//end item()

	/**
	 * An empty reference is refused, translated.
	 *
	 * @return void
	 */
	public function testLinkRefusesEmptyReference(): void {
		$this->objects->expects($this->never())->method('find');
		try {
			$this->service()->link(itemId: 'item-1', reference: '   ');
			$this->fail('Expected a refusal');
		} catch (CaseSystemException $e) {
			$this->assertSame('NL:Enter a case number or address', $e->getMessage());
			$this->assertSame(422, $e->getStatus());
		}
	}//end testLinkRefusesEmptyReference()

	/**
	 * Without a translator the English source is kept.
	 *
	 * @return void
	 */
	public function testLinkWithoutTranslatorKeepsEnglish(): void {
		$this->expectException(CaseSystemException::class);
		$this->expectExceptionMessage('Enter a case number or address');
		$this->service(l10n: false)->link(itemId: 'item-1', reference: '');
	}//end testLinkWithoutTranslatorKeepsEnglish()

	/**
	 * A missing item is a 404.
	 *
	 * @return void
	 */
	public function testMissingItemIsNotFound(): void {
		$this->item(data: null);
		try {
			$this->service()->listDocuments(itemId: 'gone');
			$this->fail('Expected a refusal');
		} catch (CaseSystemException $e) {
			$this->assertSame('NL:Agenda item not found', $e->getMessage());
			$this->assertSame(404, $e->getStatus());
		}
	}//end testMissingItemIsNotFound()

	/**
	 * An item without a case cannot list documents.
	 *
	 * @return void
	 */
	public function testItemWithoutCaseIsRefused(): void {
		$this->item(data: ['title' => 'Mededelingen']);
		$this->client->expects($this->never())->method('listDocuments');
		$this->expectException(CaseSystemException::class);
		$this->expectExceptionMessage('NL:Link the agenda item to a case first');
		$this->service()->listDocuments(itemId: 'item-1');
	}//end testItemWithoutCaseIsRefused()

	/**
	 * Choosing only fetched or empty addresses is refused.
	 *
	 * @return void
	 */
	public function testFetchRefusesWhenEverythingIsAlreadyThere(): void {
		$this->item(data: ['caseReference' => ['url' => 'https://zaken.example/1', 'identification' => 'Z-1']]);
		$this->records->method('forItem')->willReturn([['lines' => [['status' => 'sent', 'remoteUrl' => 'https://doc.example/a']]]]);
		$this->client->expects($this->never())->method('downloadDocument');
		$this->records->expects($this->never())->method('write');
		$this->expectException(CaseSystemException::class);
		$this->expectExceptionMessage('NL:Every chosen document is already on the agenda item');
		$this->service()->fetch(itemId: 'item-1', urls: ['https://doc.example/a', ''], userId: 'griffier');
	}//end testFetchRefusesWhenEverythingIsAlreadyThere()

	/**
	 * A document that lands in the item's files is a sent line with its file id;
	 * a failing download is a failed line with the error.
	 *
	 * @return void
	 */
	public function testFetchRecordsSentAndFailedLines(): void {
		$this->item(data: ['meeting' => 'm-1', 'caseReference' => ['url' => 'https://zaken.example/1', 'identification' => 'Z-1']]);
		$this->records->method('forItem')->willReturn([]);
		$this->client->method('downloadDocument')->willReturnCallback(
			static function (string $documentUrl): array {
				if ($documentUrl === 'https://doc.example/bad') {
					throw new RuntimeException('Download refused');
				}

				return ['name' => 'Raadsvoorstel.pdf', 'content' => '%PDF'];
			}
		);
		$file = new class {
			/**
			 * The stored file id.
			 *
			 * @return string
			 */
			public function getId(): string {
				return '77';
			}//end getId()
		};
		$fileService = new class($file) {
			/**
			 * Files added.
			 *
			 * @var list<array{0:string,1:string,2:string}>
			 */
			public array $added = [];

			/**
			 * Constructor.
			 *
			 * @param object $file The file returned.
			 */
			public function __construct(private object $file) {
			}//end __construct()

			/**
			 * Add a file.
			 *
			 * @param string $item    Item.
			 * @param string $name    Name.
			 * @param string $content Content.
			 *
			 * @return object
			 */
			public function addFile(string $item, string $name, string $content): object {
				$this->added[] = [$item, $name, $content];
				return $this->file;
			}//end addFile()
		};
		$this->container->method('get')->with('OCA\OpenRegister\Service\FileService')->willReturn($fileService);
		$this->records->expects($this->once())->method('write')->willReturnCallback(static fn (array $record, string $userId): array => $record + ['by' => $userId]);

		$record = $this->service()->fetch(itemId: 'item-1', urls: ['https://doc.example/good', 'https://doc.example/bad'], userId: 'griffier');

		$this->assertSame('griffier', $record['by']);
		$this->assertSame('m-1', $record['meeting']);
		$this->assertSame('Z-1', $record['targetLabel']);
		$this->assertSame([['item-1', 'Raadsvoorstel.pdf', '%PDF']], $fileService->added);
		$this->assertSame('sent', $record['lines'][0]['status']);
		$this->assertSame(77, $record['lines'][0]['fileId']);
		$this->assertSame('Raadsvoorstel.pdf', $record['lines'][0]['name']);
		$this->assertSame('failed', $record['lines'][1]['status']);
		$this->assertSame('Download refused', $record['lines'][1]['error']);
		$this->assertSame('bad', $record['lines'][1]['name']);
	}//end testFetchRecordsSentAndFailedLines()
}//end class
