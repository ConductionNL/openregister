<?php

/**
 * One execution of an approved destruction list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Service\Archival\ArchivistRole;
use OCA\OpenRegister\Service\ExecutedDestruction;
use DateTime;
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDestructionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\ExportKeySealersInterface;
use OCA\OpenRegister\Service\Archival\DestructionCopies;
use OCA\OpenRegister\Service\Archival\DestructionCopy;
use OCA\OpenRegister\Service\Archival\DestructionCopyWriter;
use OCA\OpenRegister\Service\Archival\AppraisalInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\RecordStateInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchivalSettingsInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Notification\IManager as INotificationManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Claims an approved list, destroys its entries in batches, and records the outcome.
 *
 * Each entry is re-checked at execution time: a recorded review decision to
 * keep it, or an active legal hold, stops its destruction. The list ends as
 * `executed` with its counters and, when an archival register is configured,
 * a saved destruction certificate.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
final class DestructionListRun {

	/**
	 * Review answers that forbid destroying the entry carrying them.
	 *
	 * Read from DestructionReviewServiceInterface's own constants rather than copied as
	 * literals: the class that writes the value and the class that refuses to
	 * act on it must not be able to drift apart. The third answer, `destroy`,
	 * is the one this job exists to carry out.
	 *
	 * @var string[]
	 */
	private const WITHHELD_DECISIONS = [
		DestructionReviewServiceInterface::ANSWER_RETAIN,
		DestructionReviewServiceInterface::ANSWER_TRANSFER,
		DestructionReviewServiceInterface::ANSWER_ANONYMISE,
	];

	/**
	 * Legal-hold check and certificate builder.
	 *
	 * @var RetentionServiceInterface
	 */
	private readonly RetentionServiceInterface $retentionService;

	/**
	 * Reads the list and its objects.
	 *
	 * @var ObjectReaderInterface
	 */
	private readonly ObjectReaderInterface $objectReader;

	/**
	 * Updates the list and saves the destruction certificate.
	 *
	 * @var ObjectWriterInterface
	 */
	private readonly ObjectWriterInterface $objectWriter;

	/**
	 * Writes the audit trail entry of each destroyed object.
	 *
	 * @var ObjectAuditRecorderInterface
	 */
	private readonly ObjectAuditRecorderInterface $auditRecorder;

	/**
	 * Permanently deletes an object inside the retention-destruction frame, so no lock or archive stops the delete.
	 *
	 * @var ObjectDestructionInterface
	 */
	private readonly ObjectDestructionInterface $destruction;

	/**
	 * Writes the restorable copy of each object before it is destroyed.
	 *
	 * @var DestructionCopyWriter
	 */
	private readonly DestructionCopyWriter $copyWriter;

	/**
	 * Writes this run's copies, encrypted as `destructionCopyEncryption` asks; set once the list is claimed.
	 *
	 * @var DestructionCopies|null
	 */
	private ?DestructionCopies $copies = null;

	/**
	 * Archival settings.
	 *
	 * @var array<string, mixed>
	 */
	private readonly array $settings;

	/**
	 * Uuid of the list being executed.
	 *
	 * @var string
	 */
	private string $listUuid = '';

	/**
	 * The list data, once claimed.
	 *
	 * @var array<string, mixed>
	 */
	private array $listData = [];

	/**
	 * Outcome counters: destroyed, held, errors and withheld by decision.
	 *
	 * @var array{destroyed: int, held: int, errors: int, withheld: int}
	 */
	private array $count = ['destroyed' => 0, 'held' => 0, 'errors' => 0, 'withheld' => 0];

	/**
	 * Constructor
	 *
	 * @param ContainerInterface $container App container the collaborators are resolved from
	 * @param LoggerInterface    $logger    Logger
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
		$this->retentionService = $container->get(RetentionServiceInterface::class);
		$settingsHandler        = $container->get(ArchivalSettingsInterface::class);
		$this->objectReader     = $container->get(ObjectReaderInterface::class);
		$this->auditRecorder    = $container->get(ObjectAuditRecorderInterface::class);
		$this->destruction      = $container->get(ObjectDestructionInterface::class);
		$this->objectWriter     = $container->get(ObjectWriterInterface::class);
		$this->settings         = $settingsHandler->getArchivalSettingsOnly();
		$this->copyWriter       = new DestructionCopyWriter();
	}//end __construct()

	/**
	 * Execute the list with the given uuid.
	 *
	 * @param string $listUuid Uuid of the destruction list
	 *
	 * @return void
	 *
	 * @throws Exception When the list cannot be read or updated
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function execute(string $listUuid): void {
		$this->listUuid = $listUuid;
		$listObject     = $this->claimList();
		if ($listObject === null) {
			return;
		}

		$batches = array_chunk(($this->listData['objects'] ?? []), $this->batchSize());
		foreach ($batches as $batchIndex => $batch) {
			$this->logger->info('[DestructionExecutionJob] Batch '.($batchIndex + 1).'/'.count($batches));
			foreach ($batch as $objRef) {
				$this->destroyEntry(objRef: $objRef);
			}
		}

		$this->finish(listObject: $listObject);
	}//end execute()

	/**
	 * Load the list and claim it when it is approved.
	 *
	 * Re-entrancy guard: the list moves from approved to executing and is
	 * persisted BEFORE the batch loop. A concurrent or retried run then loads
	 * status `executing`, fails the approved check, and exits, so no object is
	 * deleted twice and no audit row is written twice.
	 *
	 * @return ObjectEntity|null The claimed list, or null when it is not approved
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-copy-before-a-destruction-can-be-required-to-be-encrypted
	 */
	private function claimList(): ?ObjectEntity {
		$listObject = $this->objectReader->find($this->listUuid, null, null, false, false, false);
		$listData   = $listObject->getObject();
		if (($listData['status'] ?? '') !== 'approved') {
			$this->logger->warning('[DestructionExecutionJob] List not approved: '.$this->listUuid);
			return null;
		}

		$listData['status']      = 'executing';
		$listData['executingAt'] = (new DateTime())->format('c');
		$listObject->setObject($listData);
		$this->objectWriter->update($listObject);

		$this->listData = $listData;
		$this->openCopies(organisation: $listObject->getOrganisation());
		return $listObject;
	}//end claimList()

	/**
	 * Prepare the copies of this run for the list's organisation.
	 *
	 * @param string|null $organisation The organisation that owns the list.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-copy-before-a-destruction-can-be-required-to-be-encrypted
	 */
	private function openCopies(?string $organisation): void {
		$this->copies = new DestructionCopies(
			settings: $this->settings,
			writer: $this->copyWriter,
			sealers: fn (): mixed => $this->container->get(ExportKeySealersInterface::class),
			organisation: $organisation
		);
	}//end openCopies()

	/**
	 * Destroy one list entry, unless it has no uuid or a decision withholds it.
	 *
	 * @param array<string, mixed> $objRef List entry
	 *
	 * @return void
	 */
	private function destroyEntry(array $objRef): void {
		$uuid = $objRef['uuid'] ?? null;
		if ($uuid === null) {
			$this->count['errors']++;
			return;
		}

		if ($this->isWithheld(objRef: $objRef) === false) {
			$this->tryDestroy(objRef: $objRef);
		}
	}//end destroyEntry()

	/**
	 * Destroy the object of an entry; a failure is counted and logged.
	 *
	 * @param array<string, mixed> $objRef List entry with a uuid
	 *
	 * @return void
	 */
	private function tryDestroy(array $objRef): void {
		try {
			$this->destroyObject(objRef: $objRef);
		} catch (Exception $e) {
			$this->count['errors']++;
			$this->logger->warning('[DestructionExecutionJob] Failed: '.$objRef['uuid'].': '.$e->getMessage());
		}
	}//end tryDestroy()

	/**
	 * Configured batch size, or the job's default.
	 *
	 * @return integer
	 */
	private function batchSize(): int {
		return (int)($this->settings['destructionBatchSize'] ?? DestructionExecutionJob::DEFAULT_BATCH_SIZE);
	}//end batchSize()

	/**
	 * Whether the reviewer's recorded answer forbids destroying the entry.
	 *
	 * A RECORDED "KEEP THIS" IS NEVER DESTROYED, whatever the list says.
	 * DestructionService::approveList() already takes these entries off the
	 * list at approval; this is the second lock on the same door, because the
	 * door opens onto an irreversible statutory act. A list approved before
	 * that fix shipped, a list written by some other path, or a future caller
	 * that queues this job directly all arrive here with the reviewer's answer
	 * still on the entry.
	 *
	 * @param array<string, mixed> $objRef List entry
	 *
	 * @return bool
	 */
	private function isWithheld(array $objRef): bool {
		$decision = $objRef['decision'] ?? null;
		if (in_array($decision, self::WITHHELD_DECISIONS, true) === true) {
			$this->count['withheld']++;
			$message = '[DestructionExecutionJob] Refusing to destroy %s: review decision "%s"';
			$this->logger->warning(sprintf($message, (string)$objRef['uuid'], (string)$decision));
			return true;
		}

		if (self::isNominatedToAnonymise(objRef: $objRef) === true) {
			$this->count['withheld']++;
			$this->logger->warning(sprintf('[DestructionExecutionJob] Refusing to destroy %s: nominated for anonymising', (string)$objRef['uuid']));
			return true;
		}

		return false;
	}//end isWithheld()

	/**
	 * Whether the list carries the entry for anonymising and no reviewer answered it destroy.
	 *
	 * The second lock on the anonymise action, as on the review answers: an
	 * entry nominated for anonymising keeps its record (design D-1 of
	 * anonymising-as-an-archival-outcome), so this job never destroys it.
	 *
	 * @param array<string, mixed> $objRef List entry
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-anonymising-is-an-archival-action-a-result-type-can-choose-req-aao-001
	 */
	private static function isNominatedToAnonymise(array $objRef): bool {
		return ($objRef['action'] ?? null) === AppraisalInterface::ANONYMISE
			&& ($objRef['decision'] ?? null) !== DestructionReviewServiceInterface::ANSWER_DESTROY;
	}//end isNominatedToAnonymise()

	/**
	 * Destroy the object of an entry, unless an active legal hold keeps it.
	 *
	 * The hold is re-checked at execution time. The object is marked destroyed
	 * and audited before it is permanently deleted.
	 *
	 * @param array<string, mixed> $objRef List entry with a uuid
	 *
	 * @return void
	 *
	 * @throws Exception When the object cannot be read, audited or deleted
	 */
	private function destroyObject(array $objRef): void {
		$uuid   = $objRef['uuid'];
		$object = $this->objectReader->find($uuid, null, null, false, false, false);
		if ($this->retentionService->hasActiveLegalHold($object) === true) {
			$this->count['held']++;
			return;
		}

		// The copy first: a failed copy throws here, before the object is
		// marked, audited or deleted (import-preview-and-conflict-policy D-4).
		$copy = $this->copy(object: $object);

		self::markDestroyed(object: $object);
		$this->audit(object: $object, destruction: ['classification' => ($objRef['classification'] ?? null), 'copy' => $copy]);
		$this->deletePermanently(uuid: (string)$uuid, object: $object);
		$this->count['destroyed']++;
	}//end destroyObject()

	/**
	 * Set an object's archive status to destroyed, before it is audited.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return void
	 */
	private static function markDestroyed(ObjectEntity $object): void {
		$retention = $object->getRetention() ?? [];
		$retention['archiefstatus'] = RecordStateInterface::DESTROYED;
		$object->setRetention($retention);
	}//end markDestroyed()

	/**
	 * Delete an object for good, with its files.
	 *
	 * Permanent: an approved destruction destroys the record and its files
	 * (REQ-004); a tombstone would keep both until the instance purge date.
	 *
	 * @param string       $uuid   The object's uuid.
	 * @param ObjectEntity $object The object, for its register and schema.
	 *
	 * @return void
	 *
	 * @throws Exception When the deletion fails.
	 */
	private function deletePermanently(string $uuid, ObjectEntity $object): void {
		$this->destruction->delete(
			new ObjectDeletion(
				uuid: $uuid,
				target: new ObjectFindTarget(register: $object->getRegister(), schema: $object->getSchema()),
				permanent: true
			)
		);
	}//end deletePermanently()

	/**
	 * Write the restorable copy of an object to the configured copy location.
	 *
	 * Without a configured location no copy is written and the destruction
	 * runs as it always has; with one, the copy must succeed for the
	 * destruction to run, and `destructionCopyEncryption` decides whether it
	 * is encrypted with the organisation's export key or must be.
	 *
	 * @param ObjectEntity $object Object about to be destroyed
	 *
	 * @return DestructionCopy|null The copy, or null when no location is configured
	 *
	 * @throws RuntimeException When the copy cannot be written or must be encrypted without a usable key; the message names why
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-destruction-writes-a-restorable-copy-first-req-ipc-004
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-copy-before-a-destruction-can-be-required-to-be-encrypted
	 */
	private function copy(ObjectEntity $object): ?DestructionCopy {
		if ($this->copies === null) {
			return null;
		}

		return $this->copies->write(listUuid: $this->listUuid, object: $object);
	}//end copy()

	/**
	 * Write the `archival.destroyed` audit trail entry of an object.
	 *
	 * @param ObjectEntity         $object      Object about to be destroyed
	 * @param array<string, mixed> $destruction Its list entry's `classification`, and its restorable `copy` when one was written
	 *
	 * @psalm-param array{classification: mixed, copy: ?DestructionCopy} $destruction
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-copy-before-a-destruction-can-be-required-to-be-encrypted
	 */
	private function audit(ObjectEntity $object, array $destruction): void {
		$copy    = $destruction['copy'];
		$context = [
			'destructionListUuid' => $this->listUuid,
			'classification' => $destruction['classification'],
			'approvedBy' => array_column($this->listData['approvals'] ?? [], 'userId'),
		];
		if ($copy !== null) {
			// The recorded destruction names its copy (REQ-IPC-004) and, for an
			// encrypted copy, the fingerprint of the key that opens it (D-6).
			$context = array_merge($context, $copy->auditContext());
		}
		$this->auditRecorder->writeObjectEvent(new ObjectAuditEntry(object: $object, action: 'archival.destroyed', context: $context));
	}//end audit()

	/**
	 * Mark the list executed with its counters and certificate, and report.
	 *
	 * @param ObjectEntity $listObject The claimed list
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-copy-before-a-destruction-can-be-required-to-be-encrypted
	 */
	private function finish(ObjectEntity $listObject): void {
		$this->recordOutcome();
		$this->saveCertificate();
		$listObject->setObject($this->listData);
		$this->objectWriter->update($listObject);

		if ($this->count['held'] > 0) {
			$this->notifySkippedHolds();
		}

		$this->logDone();
	}//end finish()

	/**
	 * Write the executed status, the counters and any copy refusal onto the list data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-copy-before-a-destruction-can-be-required-to-be-encrypted
	 */
	private function recordOutcome(): void {
		$this->listData['status']           = 'executed';
		$this->listData['executedAt']       = (new DateTime())->format('c');
		$this->listData['destroyedCount']   = $this->count['destroyed'];
		$this->listData['skippedHolds']     = $this->count['held'];
		$this->listData['skippedErrors']    = $this->count['errors'];
		$this->listData['skippedDecisions'] = $this->count['withheld'];
		$refusal = $this->copies?->refusal();
		if ($refusal !== null) {
			// The report names why the copies were refused (exchange-encrypted-instance-export D-6).
			$this->listData['copyRefusal'] = $refusal;
		}
	}//end recordOutcome()

	/**
	 * Generate the destruction certificate and save it when an archival register is configured.
	 *
	 * @return void
	 */
	private function saveCertificate(): void {
		$data        = $this->listData;
		$certificate = $this->retentionService->certify(new ExecutedDestruction(
			destructionList: $data,
			destroyedCount: $this->count['destroyed'],
			executedAt: $data['executedAt']
		));
		if (empty($this->settings['archivalRegister']) === true || empty($this->settings['destructionListSchema']) === true) {
			return;
		}

		$this->storeCertificate(certificate: $certificate);
	}//end saveCertificate()

	/**
	 * Save the certificate in the archival register and note its uuid on the list; a failure is logged.
	 *
	 * @param array<string, mixed> $certificate The destruction certificate.
	 *
	 * @return void
	 */
	private function storeCertificate(array $certificate): void {
		try {
			$register  = $this->settings['archivalRegister'];
			$schema    = $this->settings['destructionListSchema'];
			$options   = new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), policy: new SavePolicy(silent: true));
			$savedCert = $this->objectWriter->saveUnscoped(data: $certificate, options: $options);
			$this->listData['certificateUuid'] = $savedCert->getUuid();
		} catch (Exception $e) {
			$this->logger->warning('[DestructionExecutionJob] Certificate save error: '.$e->getMessage());
		}
	}//end storeCertificate()

	/**
	 * Log the outcome counters.
	 *
	 * @return void
	 */
	private function logDone(): void {
		$message = '[DestructionExecutionJob] Done: %d destroyed, %d held, %d withheld by decision, %d errors';
		$count   = $this->count;
		$this->logger->info(sprintf($message, $count['destroyed'], $count['held'], $count['withheld'], $count['errors']));
	}//end logDone()

	/**
	 * Tell the archivist group that legal holds stopped destructions.
	 *
	 * @return void
	 */
	private function notifySkippedHolds(): void {
		try {
			$notificationManager = $this->container->get(INotificationManager::class);
			foreach ($this->archivists() as $user) {
				$notification = $notificationManager->createNotification();
				$notification->setApp('openregister')->setUser($user->getUID())->setDateTime(new DateTime())
					->setObject('destruction_list', $this->listUuid)
					->setSubject('destruction_holds_skipped', ['listUuid' => $this->listUuid, 'skippedCount' => $this->count['held']]);
				$notificationManager->notify($notification);
			}
		} catch (Exception $e) {
			$this->logger->warning('[DestructionExecutionJob] Hold notify error: '.$e->getMessage());
		}
	}//end notifySkippedHolds()

	/**
	 * Members of the archivist group; none when the group does not exist.
	 *
	 * @return IUser[]
	 */
	private function archivists(): array {
		$group = $this->container->get(IGroupManager::class)->get(ArchivistRole::GROUP);
		if ($group === null) {
			return [];
		}

		return $group->getUsers();
	}//end archivists()
}//end class
