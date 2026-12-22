<?php

/**
 * OpenRegister ownership bulk reassigner
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use Closure;
use Throwable;

/**
 * Reassigns many records to one owner, reporting what moved, what did not and what failed.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class OwnershipBulkReassigner {

	/**
	 * Bundle the collaborators.
	 *
	 * @param OwnershipChildReader $children Finds a record by its identifier.
	 * @param OwnershipLog         $log      Where the bulk run is noted.
	 * @param Closure              $transfer Moves one record: fn(OwnedRecord, OwnershipHandover): array.
	 */
	public function __construct(
		private readonly OwnershipChildReader $children,
		private readonly OwnershipLog $log,
		private readonly Closure $transfer,
	) {
	}//end __construct()

	/**
	 * Reassign every named record, one outcome per record, and log the totals.
	 *
	 * @param array                 $identifiers  The records, by uuid, id, slug or uri.
	 * @param OwnershipReassignment $reassignment The new owner and the cascade flag.
	 *
	 * @return array{newOwner: string, transferred: array, failed: array, unchanged: array}
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function reassignAll(array $identifiers, OwnershipReassignment $reassignment): array {
		$newOwner = $reassignment->newOwner;
		$buckets = ['transferred' => [], 'unchanged' => [], 'failed' => []];

		foreach ($identifiers as $identifier) {
			$result = $this->reassignOne(identifier: $identifier, reassignment: $reassignment);
			$buckets[$result['bucket']][] = $result['entry'];
		}

		$this->logBulkReassignment(newOwner: $newOwner, buckets: $buckets);

		return [
			'newOwner' => $newOwner,
			'transferred' => $buckets['transferred'],
			'unchanged' => $buckets['unchanged'],
			'failed' => $buckets['failed'],
		];
	}//end reassignAll()

	/**
	 * Log the totals of a bulk reassignment.
	 *
	 * @param string                                                     $newOwner The new owner.
	 * @param array{transferred: array, unchanged: array, failed: array} $buckets  The per-record outcomes.
	 *
	 * @return void
	 */
	private function logBulkReassignment(string $newOwner, array $buckets): void {
		$this->log->logger->info(
			message: '[ObjectOwnershipService] Reassigned records in bulk',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'newOwner' => $newOwner,
				'transferred' => count($buckets['transferred']),
				'unchanged' => count($buckets['unchanged']),
				'failed' => count($buckets['failed']),
			]
		);
	}//end logBulkReassignment()

	/**
	 * Reassign one record of a bulk run, never throwing.
	 *
	 * @param mixed                 $identifier   The record's identifier, as the caller passed it.
	 * @param OwnershipReassignment $reassignment The new owner and the cascade flag.
	 *
	 * @return array{bucket: string, entry: mixed} Which result list the record lands in, and its entry.
	 */
	private function reassignOne(mixed $identifier, OwnershipReassignment $reassignment): array {
		if (is_string($identifier) === false || $identifier === '') {
			return [
				'bucket' => 'failed',
				'entry' => ['identifier' => '', 'reason' => 'An empty identifier cannot be resolved'],
			];
		}

		try {
			return $this->reassignFound(identifier: $identifier, reassignment: $reassignment);
		} catch (Throwable $e) {
			return ['bucket' => 'failed', 'entry' => ['identifier' => $identifier, 'reason' => $e->getMessage()]];
		}
	}//end reassignOne()

	/**
	 * Resolve one record by identifier and transfer it.
	 *
	 * @param string                $identifier   The record's identifier.
	 * @param OwnershipReassignment $reassignment The new owner and the cascade flag.
	 *
	 * @return array{bucket: string, entry: mixed} Which result list the record lands in, and its entry.
	 *
	 * @throws Throwable When the record cannot be found or transferred.
	 */
	private function reassignFound(string $identifier, OwnershipReassignment $reassignment): array {
		$record = $this->children->recordNamed(identifier: $identifier);
		if ($record === null) {
			return [
				'bucket' => 'failed',
				'entry' => ['identifier' => $identifier, 'reason' => 'The record has no register or schema'],
			];
		}

		$outcome = ($this->transfer)($record, $reassignment->handover());

		if ($outcome['changed'] === false) {
			return ['bucket' => 'unchanged', 'entry' => $identifier];
		}

		return ['bucket' => 'transferred', 'entry' => $outcome];
	}//end reassignFound()

}//end class
