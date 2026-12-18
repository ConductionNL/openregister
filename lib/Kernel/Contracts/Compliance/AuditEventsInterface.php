<?php
/**
 * AuditEventsInterface: the audit events a higher area writes to the trail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Compliance
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Compliance;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\PartyQueryRefusal;
use OCA\OpenRegister\Kernel\Contracts\Core\ExportOutcome;
use OCA\OpenRegister\Kernel\Contracts\Core\ToolInvocation;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Writes an audit event into the hash-chained trail.
 *
 * The audit trail (Compliance) owns the table and its seal; the areas above it
 * (Files, Integrations, Processes, Configuration) write a row through this port
 * instead of naming the mapper. Each method is what those callers call today.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
interface AuditEventsInterface {

	/**
	 * Store a row a caller built itself, with its category and retention stamped.
	 *
	 * @param AuditTrail $row The row.
	 *
	 * @return AuditTrail The stored row.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-one-trail-separates-administrative-from-domain-history-req-hsa-011
	 */
	public function insertRow(AuditTrail $row): AuditTrail;

	/**
	 * Record a read of one object, naming the read rule that granted it when one did.
	 *
	 * @param ObjectEntity $object      The object read.
	 * @param string|null  $ruleDigest  The SHA-256 of the granting rule's canonical JSON, or null.
	 * @param string|null  $ruleVersion The schema version that rule belonged to, or null.
	 *
	 * @return AuditTrail The `read` entry.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	public function recordRead(ObjectEntity $object, ?string $ruleDigest = null, ?string $ruleVersion = null): AuditTrail;

	/**
	 * Record one invocation of an agent tool.
	 *
	 * @param ToolInvocation $invocation The invocation.
	 *
	 * @return AuditTrail The stored row.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function recordToolInvocation(ToolInvocation $invocation): AuditTrail;

	/**
	 * Record an export and its outcome.
	 *
	 * @param ExportOutcome $export The export.
	 *
	 * @return AuditTrail The stored row.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function recordExport(ExportOutcome $export): AuditTrail;

	/**
	 * Record a party query the caller was refused.
	 *
	 * @param PartyQueryRefusal $refusal The refusal.
	 *
	 * @return AuditTrail The stored row.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function recordPartyQueryRefusal(PartyQueryRefusal $refusal): AuditTrail;
}//end interface
