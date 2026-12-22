<?php

/**
 * TombstoneEntryLinks — how a tombstone ledger entry links onto the one before it.
 *
 * The canonical form of an entry, its SHA-256 or keyed HMAC link, and the entry
 * and keyed flag read back from a stored ledger row. Split out of
 * AuditTombstoneLedger, which keeps the store, the lock and the walk.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Service\AuditChainKey;

/**
 * Links tombstone ledger entries.
 */
final class TombstoneEntryLinks {

	/**
	 * Constructor.
	 *
	 * @param AuditChainKey|null $chainKey Keys the links once the audit chain is keyed.
	 */
	public function __construct(
		private readonly ?AuditChainKey $chainKey = null,
	) {
	}//end __construct()

	/**
	 * The link of one entry onto the one before it.
	 *
	 * @param string               $previousHash The previous entry's link, or the genesis hash.
	 * @param array<string, mixed> $entry        The entry.
	 * @param bool                 $keyed        Whether to HMAC under the chain key.
	 *
	 * @return string The hex digest.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
	 */
	public function link(string $previousHash, array $entry, bool $keyed): string {
		$data = $previousHash . $this->entryJson(entry: $entry);
		if ($keyed === true && $this->chainKey !== null) {
			return $this->chainKey->hmac(data: $data);
		}

		return hash('sha256', $data);
	}//end link()

	/**
	 * The canonical form of an entry: sorted keys, no whitespace.
	 *
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return string
	 */
	private function entryJson(array $entry): string {
		$canonical = [
			'auditHash' => (string)$entry['auditHash'],
			'auditId' => (int)$entry['auditId'],
			'purgedAt' => (string)$entry['purgedAt'],
			'reason' => (string)$entry['reason'],
		];

		return (string)json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}//end entryJson()

	/**
	 * The entry a ledger row records.
	 *
	 * @param array<string, mixed> $row The ledger row.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
	 */
	public function entryOf(array $row): array {
		return [
			'auditHash' => $row['audit_hash'],
			'auditId' => $row['audit_id'],
			'purgedAt' => $this->dateText(value: $row['purged_at']),
			'reason' => $row['reason'],
		];
	}//end entryOf()

	/**
	 * A stored datetime as `Y-m-d H:i:s`, whatever shape the driver returns.
	 *
	 * @param mixed $value The column value.
	 *
	 * @return string
	 */
	private function dateText(mixed $value): string {
		if ($value instanceof \DateTimeInterface) {
			return $value->format('Y-m-d H:i:s');
		}

		return substr((string)$value, 0, 19);
	}//end dateText()

	/**
	 * Whether a ledger row's link is keyed, whatever shape the driver returns for the boolean.
	 *
	 * @param array<string, mixed> $row The ledger row.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
	 */
	public function isKeyed(array $row): bool {
		return in_array(($row['keyed'] ?? false), [true, 1, '1', 't', 'true'], true);
	}//end isKeyed()

	/**
	 * Whether new links are keyed: the audit chain is keyed.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
	 */
	public function canKey(): bool {
		return $this->chainKey !== null && $this->chainKey->keyedFrom() !== null;
	}//end canKey()
}//end class
