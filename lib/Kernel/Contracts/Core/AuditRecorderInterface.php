<?php
/**
 * AuditRecorderInterface: where Core records a change to the audit trail and reads a page of it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\AuditTrail\HardeningChange;
use OCA\OpenRegister\Db\AuditTrail\PurposeRefusal;
use OCA\OpenRegister\Db\AuditTrail\SlugBackfill;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * The write half of the audit trail as Core uses it: an object change, a slug backfill, and a page
 * of the trail as plain arrays. It names no audit row, so a caller below the audit trail needs no
 * Compliance class.
 *
 * Writing plain AuditEntry values, one or many, is AuditEntryWriterInterface; one action on one
 * object is ObjectAuditRecorderInterface. This port does not repeat them. An import stamps the rows
 * it causes with its job id, and counts them afterwards, through the last three methods.
 */
interface AuditRecorderInterface {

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
	public function recordChange(?ObjectEntity $old, ?ObjectEntity $new, ?string $action=null): void;

	/**
	 * Record one slug backfill run.
	 *
	 * @param SlugBackfill $backfill The changes, the summary and the register/schema it ran on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function recordSlugBackfill(SlugBackfill $backfill): void;

	/**
	 * Record a read refused for want of a usable purpose.
	 *
	 * @param PurposeRefusal $refusal The rule, the purpose named, and the register and schema read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	public function recordPurposeRefusal(PurposeRefusal $refusal): void;

	/**
	 * Record one hardening change, accepted or refused.
	 *
	 * @param HardeningChange $change   The control, its states around the change and the refusal.
	 * @param bool            $accepted Whether the change was made.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function recordHardeningChange(HardeningChange $change, bool $accepted): void;

	/**
	 * Every audit entry of one object, oldest first, each as its serialised fields.
	 *
	 * @param string $objectUuid The object uuid.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function historyOf(string $objectUuid): array;

	/**
	 * One page of the audit trail, each entry as its serialised fields.
	 *
	 * @param ListQuery $query The limit, offset, filters, sort and search.
	 *
	 * @return list<array<string, mixed>> The entries.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md
	 */
	public function trailOf(ListQuery $query): array;
	/**
	 * Stamp every audit row written from now on with an import job, or stop stamping (null).
	 *
	 * @param string|null $importJobId The import job uuid, or null to clear.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-job-id-of-an-app-import-that-created-objects-must-be-recorded-per-app
	 */
	public function setRequestImportJobId(?string $importJobId): void;

	/**
	 * The import job audit rows are stamped with now, or null when no import is in flight.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-job-id-of-an-app-import-that-created-objects-must-be-recorded-per-app
	 */
	public function getRequestImportJobId(): ?string;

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
	public function countByImportJobId(string $importJobId, ?string $action='create'): int;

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
	public function objectUuidsOfImportJob(string $importJobId, ?string $action='create'): array;

	/**
	 * The distinct uuids of the objects an import job created, oldest first.
	 *
	 * @param string $importJobId The import job uuid.
	 *
	 * @return array<int, string> The object uuids.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function objectUuidsByImportJobId(string $importJobId): array;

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
	public function recordExport(string $outcome, array $summary, ?int $register=null, ?int $schema=null, ?string $actorId=null): void;
}//end interface
