<?php
/**
 * OpenRegister AuditTrailRecorder
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\AuditRecording
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\AuditRecording;

use OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject;
use OCA\OpenRegister\Kernel\Contracts\Core\ExportOutcome;
use OCA\OpenRegister\Db\AuditTrail\HardeningChange;
use OCA\OpenRegister\Db\AuditTrail\PurposeRefusal;
use OCA\OpenRegister\Db\AuditTrail\SlugBackfill;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Answers Core's AuditRecorderInterface over the audit trail mapper.
 *
 * Each method delegates once, with the same arguments and the same failure behaviour; the row the
 * mapper returns is dropped (recordChange, recordSlugBackfill, recordPurposeRefusal, recordHardeningChange)
 * or serialised (trailOf, historyOf), so the port's callers never hold an audit row.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */
final class AuditTrailRecorder implements AuditRecorderInterface {

	/**
	 * Constructor.
	 *
	 * @param AuditTrailMapperInterface $mapper The audit trail mapper.
	 */
	public function __construct(
		private readonly AuditTrailMapperInterface $mapper,
	) {
	}//end __construct()

	/**
	 * Record the change from one state of an object to another.
	 *
	 * @param ObjectEntity|null $old The object before the change (null on create).
	 * @param ObjectEntity|null $new    The object after the change (null on delete).
	 * @param string|null       $action The action recorded; null derives it from old and new.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	#[\Override]
	public function recordChange(?ObjectEntity $old, ?ObjectEntity $new, ?string $action=null): void {
		$this->mapper->createAuditTrail(old: $old, new: $new, action: $action);
	}//end recordChange()

	/**
	 * Record one slug backfill run.
	 *
	 * @param SlugBackfill $backfill The changes, the summary and the register/schema it ran on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	#[\Override]
	public function recordSlugBackfill(SlugBackfill $backfill): void {
		$this->mapper->recordSlugBackfill(backfill: $backfill);
	}//end recordSlugBackfill()

	/**
	 * Record a read refused for want of a usable purpose.
	 *
	 * @param PurposeRefusal $refusal The rule, the purpose named, and the register and schema read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	#[\Override]
	public function recordPurposeRefusal(PurposeRefusal $refusal): void {
		$this->mapper->recordPurposeRefusal(refusal: $refusal);
	}//end recordPurposeRefusal()

	/**
	 * Record one hardening change through the mapper; the written row is dropped.
	 *
	 * @param HardeningChange $change   The control, its states around the change and the refusal.
	 * @param bool            $accepted Whether the change was made.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	#[\Override]
	public function recordHardeningChange(HardeningChange $change, bool $accepted): void {
		$this->mapper->recordHardeningChange(change: $change, accepted: $accepted);
	}//end recordHardeningChange()

	/**
	 * Every audit entry of one object, as the mapper's findByObjectUntil() returns them, serialised.
	 *
	 * @param string $objectUuid The object uuid.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	#[\Override]
	public function historyOf(string $objectUuid): array {
		$entries = [];
		foreach ($this->mapper->findByObjectUntil(objectUuid: $objectUuid) as $row) {
			$entries[] = $row->jsonSerialize();
		}

		return $entries;
	}//end historyOf()

	/**
	 * One page of the audit trail, each entry as its serialised fields.
	 *
	 * @param ListQuery $query The limit, offset, filters, sort and search.
	 *
	 * @return list<array<string, mixed>> The entries.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	#[\Override]
	public function trailOf(ListQuery $query): array {
		$entries = [];
		foreach ($this->mapper->findTrail(query: $query) as $row) {
			$entries[] = $row->jsonSerialize();
		}

		return $entries;
	}//end trailOf()
	/**
	 * Stamp every audit row written from now on with an import job, or stop stamping (null).
	 *
	 * @param string|null $importJobId The import job uuid, or null to clear.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-job-id-of-an-app-import-that-created-objects-must-be-recorded-per-app
	 */
	#[\Override]
	public function setRequestImportJobId(?string $importJobId): void {
		$this->mapper->setRequestImportJobId(importJobId: $importJobId);
	}//end setRequestImportJobId()

	/**
	 * The import job audit rows are stamped with now, or null when no import is in flight.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-job-id-of-an-app-import-that-created-objects-must-be-recorded-per-app
	 */
	#[\Override]
	public function getRequestImportJobId(): ?string {
		return $this->mapper->getRequestImportJobId();
	}//end getRequestImportJobId()

	/**
	 * How many audit rows carry an import job, for one action or (null) every action.
	 *
	 * @param string      $importJobId The import job uuid.
	 * @param string|null $action      The action, or null for every action.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-job-id-of-an-app-import-that-created-objects-must-be-recorded-per-app
	 */
	#[\Override]
	public function countByImportJobId(string $importJobId, ?string $action='create'): int {
		return $this->mapper->countByImportJobId(importJobId: $importJobId, action: $action);
	}//end countByImportJobId()

	/**
	 * The object uuid of every audit entry an import job tagged, for one action.
	 *
	 * @param string      $importJobId The import job uuid.
	 * @param string|null $action      The action ('create' by default), or null for every action.
	 *
	 * @return list<string|null> One object uuid per entry, in entry order (null where the entry has none).
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function objectUuidsOfImportJob(string $importJobId, ?string $action='create'): array {
		$uuids = [];
		foreach ($this->mapper->findByImportJobId(importJobId: $importJobId, action: $action) as $row) {
			$uuids[] = $row->getObjectUuid();
		}

		return $uuids;
	}//end objectUuidsOfImportJob()

	/**
	 * The distinct uuids of the objects an import job created, oldest first.
	 *
	 * @param string $importJobId The import job uuid.
	 *
	 * @return array<int, string> The object uuids.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function objectUuidsByImportJobId(string $importJobId): array {
		return $this->mapper->objectUuidsByImportJobId(importJobId: $importJobId);
	}//end objectUuidsByImportJobId()

	/**
	 * Record an export event (completed, refused, or a key event) as a hash-chained audit entry.
	 *
	 * @param string               $outcome  The event, as `completed`, `refused` or a key event.
	 * @param array<string, mixed> $summary  What the entry records (profile, format, rows, reason or key fingerprint).
	 * @param int|null             $register The register exported from, when there is one.
	 * @param int|null             $schema   The schema exported from, when there is one.
	 * @param string|null          $actorId  The principal it ran as, or null for the session user.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function recordExport(string $outcome, array $summary, ?int $register=null, ?int $schema=null, ?string $actorId=null): void {
		$this->mapper->recordExport(
			export: new ExportOutcome(
				outcome: $outcome,
				summary: $summary,
				target: new AuditedObject(register: $register, schema: $schema),
				actorId: $actorId
			)
		);
	}//end recordExport()

	/**
	 * Write one imported history entry of an object as an audit row of the current import job.
	 *
	 * The row names the entry's own author and changes, `occurredAt` is the original moment,
	 * `cause` is `import` and `importJobId` the import in flight; `created` stays the write moment.
	 *
	 * @param ObjectEntity $object The imported object.
	 * @param array{action: string, user: string|null, userName: string|null, changed: array<mixed>, occurredAt: \DateTime} $entry The checked entry.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-a-historic-import-carries-each-rows-own-past-changes-into-its-audit-trail
	 */
	#[\Override]
	public function recordImportedHistory(ObjectEntity $object, array $entry): void {
		$this->mapper->recordImportedHistory(object: $object, entry: $entry);
	}//end recordImportedHistory()

	/**
	 * Tombstone the imported history rows an import job wrote, proven by the tombstone ledger.
	 *
	 * @param string $importJobId The import job uuid.
	 *
	 * @return int The number of rows tombstoned.
	 *
	 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-a-historic-import-carries-each-rows-own-past-changes-into-its-audit-trail
	 */
	#[\Override]
	public function tombstoneImportedHistory(string $importJobId): int {
		return $this->mapper->tombstoneImportedHistory(importJobId: $importJobId);
	}//end tombstoneImportedHistory()
}//end class
