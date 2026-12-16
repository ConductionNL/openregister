<?php

/**
 * Repair step that takes the audit tombstones from before the ledger into it, once.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Service\Audit\AuditTombstoneLedgerInterface;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;

/**
 * Records every existing audit tombstone as `pre-ledger`, then never again (#2328).
 *
 * From then on verifyChain() reads a tombstone without a ledger entry as a
 * break. The pre-ledger ones stay counted as `unprovenTombstones`: they were
 * there before anything could prove them. Idempotent: a second run finds the
 * ledger adopted and writes nothing.
 *
 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
 */
class AdoptAuditTombstoneLedger implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param AuditTombstoneLedgerInterface $ledger The tombstone ledger.
	 */
	public function __construct(
		private readonly AuditTombstoneLedgerInterface $ledger,
	) {
	}//end __construct()

	/**
	 * The step's name, as shown by `occ upgrade`.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
	 */
	#[\Override]
	public function getName(): string {
		return 'Take existing audit tombstones into the tombstone ledger';
	}//end getName()

	/**
	 * Adopt the existing tombstones when the ledger has not yet.
	 *
	 * @param IOutput $output The upgrade output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md#requirement-a-tombstone-shall-be-proven-by-the-tombstone-ledger
	 */
	#[\Override]
	public function run(IOutput $output): void {
		if ($this->ledger->isAdopted() === true) {
			$output->info('The audit tombstone ledger was adopted before; nothing to do');
			return;
		}

		$adopted = $this->ledger->adopt();
		$output->info(
			sprintf(
				'Audit tombstone ledger adopted: %d existing tombstone(s) recorded as pre-ledger. '
				. 'A tombstone without a ledger entry now fails audit chain verification.',
				$adopted
			)
		);
	}//end run()
}//end class
