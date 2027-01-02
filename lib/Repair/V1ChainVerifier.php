<?php

/**
 * OpenRegister v1 audit-chain verifier
 *
 * Walks the audit trail in id order under the frozen v1 canonical form, one
 * window of rows at a time, for the re-chain repair step's pre-verification.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/audit-hash-chain/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Service\AuditCanonicalV1;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Verifies the audit chain under the frozen v1 canonical form.
 *
 * @spec openspec/specs/audit-hash-chain/spec.md
 */
final class V1ChainVerifier {

	/**
	 * How many rows to verify per query window.
	 *
	 * @var integer
	 */
	private const WINDOW = 500;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Reads the audit rows to verify.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Walk the chain using the FROZEN v1 canonical form.
	 *
	 * Mirrors the live verifier's tombstone rule: a purged row's content no
	 * longer re-hashes to its stored value by design, but that stored value is
	 * still the link the next row committed to, so the chain is carried across
	 * it rather than reported as a break.
	 *
	 * Unsealed rows (null hash) are skipped and carry the previous hash
	 * forward, exactly as the live verifier does — a tail of unsealed rows is a
	 * smaller claim, never a false alarm.
	 *
	 * @return array{valid: bool, entriesVerified: int, brokenAt: int|null, skippedNullHashes: int, purgedTombstones: int}
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	public function verify(): array {
		$walk = new V1ChainVerificationRun();

		while ($walk->brokenAt === null) {
			$rows = $this->auditWindow(afterId: $walk->afterId);
			if ($rows === []) {
				break;
			}

			$this->walkWindow(rows: $rows, walk: $walk);
		}

		return $walk->verdict();
	}//end verify()

	/**
	 * The next window of audit rows, in id order, after the given id.
	 *
	 * @param int $afterId The last id already read.
	 *
	 * @return array<int, array<string, mixed>> The raw rows.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function auditWindow(int $afterId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('openregister_audit_trails')
			->where($qb->expr()->gt('id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC')
			->setMaxResults(self::WINDOW);

		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end auditWindow()

	/**
	 * Verify one window of rows, stopping at the first break.
	 *
	 * @param array<int, array<string, mixed>> $rows The raw rows.
	 * @param V1ChainVerificationRun           $walk The walk so far.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function walkWindow(array $rows, V1ChainVerificationRun $walk): void {
		foreach ($rows as $row) {
			if ($this->verifyRow(row: $row, walk: $walk) === false) {
				return;
			}
		}
	}//end walkWindow()

	/**
	 * Verify one row's link under v1; unsealed rows and tombstones carry the chain.
	 *
	 * @param array<string, mixed>   $row  The raw row.
	 * @param V1ChainVerificationRun $walk The walk so far.
	 *
	 * @return boolean False when the row breaks the chain.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AuditCanonicalV1 is deliberately static and
	 * deliberately FROZEN. Injecting it would present it as a collaborator that could be
	 * swapped or updated, which is the one thing it must never be: it describes the audit
	 * entity as it WAS, and a substituted implementation would silently invalidate the
	 * only check that can still tell an intact v1 chain from a tampered one.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function verifyRow(array $row, V1ChainVerificationRun $walk): bool {
		$walk->afterId = (int)$row['id'];

		$entity = $this->hydrate(row: $row);
		if ($this->carriesLinkUnchecked(entity: $entity, walk: $walk) === true) {
			return true;
		}

		$expected = AuditCanonicalV1::computeHash(entry: $entity, previousHash: ($walk->previousHash ?? AuditCanonicalV1::genesisHash()));
		if (hash_equals($expected, (string)$entity->getHash()) === false) {
			$walk->brokenAt = (int)$row['id'];
			return false;
		}

		$walk->entriesVerified++;
		$walk->previousHash = $entity->getHash();
		return true;
	}//end verifyRow()

	/**
	 * Count an unsealed row or a purged tombstone, which the walk carries without re-deriving.
	 *
	 * An unsealed row (null or empty hash) keeps the previous link; a declared
	 * tombstone's stored hash becomes the link without re-deriving its blanked content.
	 *
	 * @param AuditTrail             $entity The hydrated row.
	 * @param V1ChainVerificationRun $walk   The walk so far.
	 *
	 * @return boolean True when the row was carried and needs no hash check.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function carriesLinkUnchecked(AuditTrail $entity, V1ChainVerificationRun $walk): bool {
		$storedHash = $entity->getHash();
		if ($storedHash === null || $storedHash === '') {
			$walk->skippedNullHashes++;
			return true;
		}

		if ($entity->isPurged() === true) {
			// A declared tombstone: carry its stored hash forward as
			// the chain link without re-deriving its blanked content.
			$walk->purgedTombstones++;
			$walk->previousHash = $storedHash;
			return true;
		}

		return false;
	}//end carriesLinkUnchecked()

	/**
	 * Hydrate a raw row exactly the way the live verifier does.
	 *
	 * 🔑 This deliberately mirrors `AuditHashService::mapRowToEntity()` +
	 * `AuditTrail::hydrate()` rather than using `Entity::fromRow()`. The two are
	 * very nearly equivalent, and "very nearly" is worth nothing here: this
	 * method feeds the one comparison whose job is to tell an intact chain from
	 * a tampered one. Any difference in how a date is parsed or a JSON column is
	 * decoded would change the canonical JSON, mismatch every row, and report a
	 * healthy chain as broken — the precise false verdict this whole step is
	 * built to avoid. `hydrate()` also ignores unknown properties, where
	 * `fromRow()` would throw on a column the entity does not declare.
	 *
	 * @param array<string, mixed> $row The raw database row.
	 *
	 * @return AuditTrail The hydrated entity.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	private function hydrate(array $row): AuditTrail {
		$mapped = [];
		foreach ($row as $key => $value) {
			// Snake_case to camelCase, character for character as the verifier does.
			$camelKey = lcfirst(str_replace('_', '', ucwords((string)$key, '_')));
			$mapped[$camelKey] = $value;
		}

		$entity = new AuditTrail();
		$entity->hydrate(object: $mapped);

		return $entity;
	}//end hydrate()
}//end class
