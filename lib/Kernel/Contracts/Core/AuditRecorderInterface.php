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
use OCA\OpenRegister\Db\AuditTrail\SlugBackfill;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * The write half of the audit trail as Core uses it: an object change, a slug backfill, and a page
 * of the trail as plain arrays. It names no audit row, so a caller below the audit trail needs no
 * Compliance class.
 *
 * Writing plain AuditEntry values, one or many, is AuditEntryWriterInterface; one action on one
 * object is ObjectAuditRecorderInterface. This port does not repeat them.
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
}//end interface
