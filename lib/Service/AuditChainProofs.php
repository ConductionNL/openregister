<?php

/**
 * The optional chain key and tombstone ledger of AuditHashService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Service\Audit\AuditTombstoneLedgerInterface;

/**
 * What AuditHashService can prove beyond the plain hash chain: the key that
 * keys the chain from its keyed-from row on, and the ledger that proves
 * tombstones. Both stay optional: without the key every link is unkeyed, and
 * without the ledger a tombstone is counted, not proven.
 *
 * @spec openspec/specs/audit-hash-chain/spec.md
 */
final class AuditChainProofs {
	/**
	 * Bundle the collaborators.
	 *
	 * @param AuditChainKey|null                 $chainKey        Keys the chain from its keyed-from row on.
	 * @param AuditTombstoneLedgerInterface|null $tombstoneLedger Proves tombstones.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	public function __construct(
		public readonly ?AuditChainKey $chainKey = null,
		public readonly ?AuditTombstoneLedgerInterface $tombstoneLedger = null,
	) {
	}//end __construct()
}//end class
