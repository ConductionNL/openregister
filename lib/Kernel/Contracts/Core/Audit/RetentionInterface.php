<?php

/**
 * RetentionInterface: Expiry and purging of audit rows, and the destructions they record.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core\Audit;

use OCA\OpenRegister\Kernel\Contracts\Core\DestructionLogInterface;

/**
 * Expiry and purging of audit rows, and the destructions they record.
 *
 * A role of {@see \OCA\OpenRegister\Db\AuditTrailMapperInterface}, which extends it.
 */
interface RetentionInterface extends DestructionLogInterface
{

	/**
	 * Tombstone every audit-trail entry.
	 *
	 * ⚠️ Tombstones rather than deletes: the payload is destroyed but the row and
	 * its chain links survive, because the hash chain is what makes the trail
	 * evidence. Deleting rows would break the chain and leave nothing to show
	 * that anything was ever there.
	 *
	 * @return bool True when the tombstone write succeeded.
	 */
	public function clearLogs(): bool;

	/**
	 * Tombstone every audit-trail entry whose expiry has passed and count them.
	 *
	 * Rows retained indefinitely (`expires IS NULL`), rows whose expiry lies in
	 * the future and rows already tombstoned are left alone.
	 *
	 * @return int The number of entries this run tombstoned.
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-hourly-log-cleanup-job-deletes-audit-trail-entries-past-the-configured-retention
	 */
	public function purgeExpiredLogs(): int;

	/**
	 * Set expiry dates for audit trails based on retention period in milliseconds
	 *
	 * Updates the expires column for audit trails based on their creation date plus the retention period.
	 * Only affects audit trails that don't already have an expiry date set.
	 *
	 * @param int $retentionMs Retention period in milliseconds
	 *
	 * @return int Number of audit trails updated
	 *
	 * @throws \Exception Database operation exceptions
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-must-support-minimum-10-year-retention
	 */
	public function setExpiryDate(int $retentionMs): int;

}//end interface
