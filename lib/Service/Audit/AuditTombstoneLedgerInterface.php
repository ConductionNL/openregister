<?php

/**
 * AuditTombstoneLedgerInterface: the hash-chained record of every audit-trail tombstone.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

/**
 * Records and verifies the tombstone ledger (#2328).
 *
 * The audit chain cannot hash-protect `purged_at` without re-sealing every
 * row ever written. The ledger proves a tombstone instead: each purge appends
 * an entry for every row it tombstones to a chain of its own, and verifyChain()
 * reads a tombstone with no matching entry as a break.
 *
 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
 */
interface AuditTombstoneLedgerInterface {

	/**
	 * Reason recorded for a retention purge.
	 */
	public const REASON_RETENTION = 'retention';

	/**
	 * Reason recorded for a destruction of one object's trail.
	 */
	public const REASON_DESTRUCTION = 'destruction';

	/**
	 * Reason recorded for a tombstone that existed before the ledger did.
	 */
	public const REASON_PRE_LEDGER = 'pre-ledger';

	/**
	 * Reason recorded for the imported history an import rollback removes.
	 */
	public const REASON_IMPORT_ROLLBACK = 'import-rollback';

	/**
	 * Whether the tombstones that predate the ledger were taken in.
	 *
	 * Until then a tombstone without an entry is not proof of anything, so
	 * verification does not read it as a break.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
	 */
	public function isAdopted(): bool;

	/**
	 * Take in the tombstones that predate the ledger, once.
	 *
	 * @return int The tombstones recorded as pre-ledger; 0 when adopted before.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
	 */
	public function adopt(): int;

	/**
	 * Append an entry for each audit row a purge has just tombstoned.
	 *
	 * @param array<int, string> $hashesById The stored hash of each tombstoned row, by audit id.
	 * @param string             $reason     Why the rows were purged.
	 *
	 * @return int The entries appended.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
	 */
	public function record(array $hashesById, string $reason): int;

	/**
	 * The recorded audit hash of each given audit id that has an entry.
	 *
	 * @param array<int> $auditIds The audit row ids.
	 *
	 * @return array<int, array{auditHash: string, reason: string}> By audit id.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
	 */
	public function entriesFor(array $auditIds): array;

	/**
	 * Walk the ledger's own chain.
	 *
	 * @return array{valid: bool, entriesVerified: int, brokenAt: int|null, unkeyedEntries: int}
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
	 */
	public function verify(): array;
}//end interface
