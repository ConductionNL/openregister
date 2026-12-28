<?php

/**
 * AuditEventRecorderInterface: one role of AuditRecorderInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\AuditTrail\HardeningChange;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\PurposeRefusal;
use OCA\OpenRegister\Db\AuditTrail\SlugBackfill;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Record one audit event: an object change, a slug backfill, a refused read, a hardening change or an export.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface}, which extends it.
 */
interface AuditEventRecorderInterface {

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
