<?php

/**
 * Decidiq Signing Round Service
 *
 * Sends minutes, a meeting's decision list and motions to the external
 * signing service with their signers in the chosen order, and stores the
 * signed copy back in the record's files once the service reports it signed.
 *
 * The signers live on the record itself (`signers`, each with a participant
 * and an `order`); the round's state lives there too (`signingRequestId`,
 * `signingStatus`, `signedCopy`, `signedCopyHash`, `signedAt`), declared by
 * register fragment 97. The transport is IEIDASSignatureService, which goes
 * through integriq.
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
 * @spec openspec/specs/p2-minutes-and-decisions-core-t3/spec.md#requirement-req-ses-001-send-for-signature-in-a-chosen-order-and-store-the-signed-copy
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Decidiq\Service;

use OCA\Decidiq\Kernel\Contracts\SigningRoundServiceInterface;
use OCA\Decidiq\Support\TranslatesText;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\FileService;
use OCP\IL10N;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Send a record for signature in order and store the signed copy.
 *
 * @spec openspec/specs/p2-minutes-and-decisions-core-t3/spec.md#requirement-req-ses-001-send-for-signature-in-a-chosen-order-and-store-the-signed-copy
 *
 * @psalm-api Reached through SigningRoundServiceInterface, so psalm sees no caller of its public methods.
 */
class SigningRoundService implements SigningRoundServiceInterface {
	use TranslatesText;


	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 * @param IEIDASSignatureService $signatureService The signing adapter (through integriq)
	 * @param FileService $fileService The OpenRegister file service
	 * @param LoggerInterface $logger Logger
	 * @param IL10N|null $l10n Translates the messages; null keeps the English source
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly IEIDASSignatureService $signatureService,
		private readonly FileService $fileService,
		private readonly LoggerInterface $logger,
		private readonly ?IL10N $l10n=null,
	) {
	}//end __construct()

	/**
	 * The schema slug that holds a subject type, or null when it is not signable.
	 *
	 * @param string $subjectType minutes, decision-list or motion
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/p2-minutes-and-decisions-core-t3/spec.md#requirement-req-ses-001-send-for-signature-in-a-chosen-order-and-store-the-signed-copy
	 */
	public static function schemaFor(string $subjectType): ?string {
		return (self::SUBJECTS[$subjectType] ?? null);
	}//end schemaFor()

	/**
	 * The participant ids of a signer list, in signing order.
	 *
	 * Entries sort on `order`; an entry without one keeps its place after the
	 * ordered ones. A plain string entry is a participant id.
	 *
	 * @param array<int, mixed> $signers The record's signers
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/p2-minutes-and-decisions-core-t3/spec.md#requirement-req-ses-001-send-for-signature-in-a-chosen-order-and-store-the-signed-copy
	 */
	public function orderedSigners(array $signers): array {
		$rows = [];
		foreach (array_values($signers) as $index => $entry) {
			$participant = $this->participantOf(entry: $entry);
			if ($participant === '') {
				continue;
			}

			$order = PHP_INT_MAX;
			if (is_array($entry) === true && is_numeric($entry['order'] ?? null) === true) {
				$order = (int)$entry['order'];
			}

			$rows[] = ['participant' => $participant, 'order' => $order, 'index' => $index];
		}

		usort(
			$rows,
			static fn (array $left, array $right): int => [$left['order'], $left['index']] <=> [$right['order'], $right['index']]
		);

		return array_values(array_unique(array_column($rows, 'participant')));
	}//end orderedSigners()

	/**
	 * Send a record to the signing service with its signers in order.
	 *
	 * @param string $subjectType minutes, decision-list or motion
	 * @param string $subjectId The record's UUID
	 *
	 * @return array{success: bool, message: string, requestId?: ?string, signingUrl?: ?string}
	 *
	 * @spec openspec/specs/p2-minutes-and-decisions-core-t3/spec.md#requirement-req-ses-001-send-for-signature-in-a-chosen-order-and-store-the-signed-copy
	 */
	#[Override]
	public function send(string $subjectType, string $subjectId): array {
		$schema = self::schemaFor(subjectType: $subjectType);
		if ($schema === null) {
			return ['success' => false, 'message' => $this->translate(text: 'This record cannot be sent for signature.')];
		}

		$entity = $this->objectService->find(id: $subjectId, options: new ObjectFindOptions(register: 'decidiq', schema: $schema));
		if ($entity === null) {
			return ['success' => false, 'message' => $this->translate(text: 'The record was not found.')];
		}

		$data = $this->dataOf(entity: $entity);
		$signers = $this->orderedSigners(signers: (array)($data['signers'] ?? []));
		if ($signers === []) {
			return ['success' => false, 'message' => $this->translate(text: 'Add at least one signer first.')];
		}

		$result = $this->signatureService->initializeSigningRequest($subjectId, $signers, $subjectType);
		if ($result['success'] === false) {
			return ['success' => false, 'message' => $result['message']];
		}

		$this->saveSubject(
			record: ['schema' => $schema, 'id' => $subjectId, 'data' => $data],
			changes: ['signingRequestId' => (string)($result['requestId'] ?? ''), 'signingStatus' => 'sent']
		);

		return [
			'success' => true,
			'message' => $this->translate(text: 'Sent for signature.'),
			'requestId' => $result['requestId'],
			'signingUrl' => $result['signingUrl'],
		];
	}//end send()

	/**
	 * Save changed signing fields on the subject.
	 *
	 * @param array{schema: string, id: string, data: array<string, mixed>} $record  The subject's schema, id and stored data
	 * @param array<string, mixed>                                          $changes The fields to set
	 *
	 * @return void
	 */
	private function saveSubject(array $record, array $changes): void {
		$this->objectService->saveObject(
			object: array_merge($record['data'], $changes),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: 'decidiq', schema: $record['schema']),
				uuid: $record['id']
			)
		);
	}//end saveSubject()

	/**
	 * Ask the signing service about a record that is out for signature and,
	 * once signed, store the signed copy in the record's files and link it.
	 *
	 * @param string $subjectType minutes, decision-list or motion
	 * @param string $subjectId The record's UUID
	 *
	 * @return array{status: string, message: string, signedCopy?: string}
	 *
	 * @spec openspec/specs/p2-minutes-and-decisions-core-t3/spec.md#requirement-req-ses-001-send-for-signature-in-a-chosen-order-and-store-the-signed-copy
	 */
	#[Override]
	public function collect(string $subjectType, string $subjectId): array {
		$schema = self::schemaFor(subjectType: $subjectType);
		if ($schema === null) {
			return ['status' => 'failed', 'message' => $this->translate(text: 'This record cannot be sent for signature.')];
		}

		$entity = $this->objectService->find(id: $subjectId, options: new ObjectFindOptions(register: 'decidiq', schema: $schema));
		if ($entity === null) {
			return ['status' => 'failed', 'message' => $this->translate(text: 'The record was not found.')];
		}

		$data = $this->dataOf(entity: $entity);
		$early = $this->collectState(data: $data);
		if ($early !== null) {
			return $early;
		}

		return $this->applySigningResult(
			entity: $entity,
			job: ['data' => $data, 'schema' => $schema, 'subjectType' => $subjectType, 'subjectId' => $subjectId]
		);
	}//end collect()

	/**
	 * The answer when the record is already signed or not out for signature, else null.
	 *
	 * @param array<string, mixed> $data The record.
	 *
	 * @return array<string, string>|null
	 *
	 * @spec openspec/specs/p2-minutes-and-decisions-core-t3/spec.md#requirement-req-ses-001-send-for-signature-in-a-chosen-order-and-store-the-signed-copy
	 */
	private function collectState(array $data): ?array {
		$current = (string)($data['signingStatus'] ?? '');
		if ($current === 'signed') {
			return ['status' => 'signed', 'message' => $this->translate(text: 'Already signed.'), 'signedCopy' => (string)($data['signedCopy'] ?? '')];
		}

		$requestId = (string)($data['signingRequestId'] ?? '');
		if ($requestId === '' || $current !== 'sent') {
			return ['status' => 'failed', 'message' => $this->translate(text: 'This record is not out for signature.')];
		}

		return null;
	}//end collectState()

	/**
	 * Fetch the signing result and record it: failed, still pending, or the signed copy stored.
	 *
	 * @param object               $entity The record's entity.
	 * @param array<string, mixed> $job    data, schema, subjectType and subjectId.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/p2-minutes-and-decisions-core-t3/spec.md#requirement-req-ses-001-send-for-signature-in-a-chosen-order-and-store-the-signed-copy
	 */
	private function applySigningResult(object $entity, array $job): array {
		$data = $job['data'];
		$subjectId = $job['subjectId'];
		$record = ['schema' => $job['schema'], 'id' => $subjectId, 'data' => $data];

		$result = $this->signatureService->fetchSigningResult((string)($data['signingRequestId'] ?? ''));
		if ($result['status'] === 'failed') {
			$this->saveSubject(record: $record, changes: ['signingStatus' => 'failed']);
			return ['status' => 'failed', 'message' => $result['message']];
		}

		if ($result['status'] !== 'signed' || $result['document'] === null) {
			return ['status' => 'pending', 'message' => $result['message']];
		}

		$fileName = $this->fileName(proposed: (string)($result['fileName'] ?? ''), subjectType: $job['subjectType'], subjectId: $subjectId);
		$this->fileService->addFile(objectEntity: $entity, fileName: $fileName, content: $result['document']);

		$now = gmdate('Y-m-d\TH:i:s\Z');
		$this->saveSubject(
			record: $record,
			changes: [
				'signers' => $this->markSigned(signers: (array)($data['signers'] ?? []), signedAt: $now),
				'signingStatus' => 'signed',
				'signedCopy' => $fileName,
				'signedCopyHash' => hash('sha256', $result['document']),
				'signedAt' => $now,
			]
		);

		return ['status' => 'signed', 'message' => $this->translate(text: 'The signed copy is stored.'), 'signedCopy' => $fileName];
	}//end applySigningResult()

	/**
	 * Collect every record that is out for signature. Run by the background
	 * job, so a signed copy is stored without anyone opening the record.
	 *
	 * @return integer The number of signed copies stored.
	 *
	 * @spec openspec/specs/p2-minutes-and-decisions-core-t3/spec.md#requirement-req-ses-001-send-for-signature-in-a-chosen-order-and-store-the-signed-copy
	 */
	#[Override]
	public function collectAllSent(): int {
		$stored = 0;
		foreach (self::SUBJECTS as $subjectType => $schema) {
			$stored += $this->collectSchema(subjectType: $subjectType, schema: $schema);
		}

		return $stored;
	}//end collectAllSent()

	/**
	 * Collect the signed copies of every record of one schema that is out for signature.
	 *
	 * @param string $subjectType The subject type.
	 * @param string $schema      Its schema slug.
	 *
	 * @return integer The number of signed copies stored.
	 */
	private function collectSchema(string $subjectType, string $schema): int {
		try {
			$found = $this->objectService->findAll(
				config: ['filters' => ['register' => 'decidiq', 'schema' => $schema, 'signingStatus' => 'sent']],
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: could not list records out for signature', ['schema' => $schema, 'exception' => $e->getMessage()]);
			return 0;
		}

		$stored = 0;
		foreach (($found['results'] ?? $found) as $item) {
			$stored += $this->collectOne(subjectType: $subjectType, uuid: $this->uuidOf(item: $item));
		}

		return $stored;
	}//end collectSchema()

	/**
	 * Collect one record's signed copy; a failure is logged and counts as none.
	 *
	 * @param string $subjectType The subject type.
	 * @param string $uuid        The record id, empty when it has none.
	 *
	 * @return integer 1 when a signed copy was stored, else 0.
	 */
	private function collectOne(string $subjectType, string $uuid): int {
		if ($uuid === '') {
			return 0;
		}

		try {
			if ($this->collect(subjectType: $subjectType, subjectId: $uuid)['status'] === 'signed') {
				return 1;
			}
		} catch (Throwable $e) {
			$this->logger->warning('Decidiq: collecting a signed copy failed', ['uuid' => $uuid, 'exception' => $e->getMessage()]);
		}

		return 0;
	}//end collectOne()

	/**
	 * Stamp every signer that has no signing time yet.
	 *
	 * @param array<int, mixed> $signers The record's signers
	 * @param string $signedAt When the round was signed
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function markSigned(array $signers, string $signedAt): array {
		$marked = [];
		foreach (array_values($signers) as $entry) {
			$row = ['participant' => $this->participantOf(entry: $entry)];
			if (is_array($entry) === true) {
				$row = array_merge($entry, $row);
			}

			if ($row['participant'] === '') {
				continue;
			}

			if (empty($row['signedAt']) === true) {
				$row['signedAt'] = $signedAt;
			}

			$marked[] = $row;
		}

		return $marked;
	}//end markSigned()

	/**
	 * The participant id of one signer entry.
	 *
	 * @param mixed $entry A signer entry: a participant id or an object
	 *
	 * @return string
	 */
	private function participantOf(mixed $entry): string {
		if (is_string($entry) === true) {
			return $entry;
		}

		if (is_array($entry) === true) {
			return (string)($entry['participant'] ?? ($entry['id'] ?? ($entry['uuid'] ?? '')));
		}

		return '';
	}//end participantOf()

	/**
	 * A safe file name for the signed copy.
	 *
	 * @param string $proposed The name the signing service sent, if any
	 * @param string $subjectType minutes, decision-list or motion
	 * @param string $subjectId The record's UUID
	 *
	 * @return string
	 */
	private function fileName(string $proposed, string $subjectType, string $subjectId): string {
		$name = trim((string)preg_replace('/[^A-Za-z0-9._-]+/', '-', basename($proposed)), '-.');
		if ($name === '') {
			$name = $subjectType . '-' . $subjectId . '-signed.pdf';
		}

		return $name;
	}//end fileName()

	/**
	 * The data of an OpenRegister object as an array.
	 *
	 * @param object $entity The object
	 *
	 * @return array<string, mixed>
	 */
	private function dataOf(object $entity): array {
		if (method_exists($entity, 'getObject') === true) {
			return (array)$entity->getObject();
		}

		if (method_exists($entity, 'jsonSerialize') === true) {
			return (array)$entity->jsonSerialize();
		}

		return [];
	}//end dataOf()

	/**
	 * The UUID of a listed object.
	 *
	 * @param mixed $item An ObjectEntity or a serialised object
	 *
	 * @return string
	 */
	private function uuidOf(mixed $item): string {
		if (is_object($item) === true && method_exists($item, 'getUuid') === true) {
			return (string)$item->getUuid();
		}

		if (is_array($item) === true) {
			return (string)($item['id'] ?? ($item['@self']['id'] ?? ''));
		}

		return '';
	}//end uuidOf()
}//end class
