<?php

/**
 * SchemaRevalidationCount: the invalid count of a schema's latest revalidation.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Db\SchemaRunEntry;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Reads the invalid-object count of a schema's latest completed revalidation.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
class SchemaRevalidationCount {
	/**
	 * Constructor.
	 *
	 * @param SchemaPopulationRuns $runs The run ledger.
	 */
	public function __construct(
		private readonly SchemaPopulationRuns $runs,
	) {
	}//end __construct()

	/**
	 * The invalid-object count from the most recent completed revalidation,
	 * or null when none exists.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return int|null The invalid count, or null.
	 */
	public function latestInvalidCount(int $schemaId): ?int {
		try {
			$runs = $this->runs->runMapper->findBySchema($schemaId, new ListQuery(limit: 25));
		} catch (\Throwable $e) {
			return null;
		}

		foreach ($runs as $run) {
			if ($this->isCompletedRevalidation(run: $run) === true) {
				return $this->invalidCountOf(run: $run);
			}
		}

		return null;
	}//end latestInvalidCount()

	/**
	 * Whether a run is a revalidation that completed.
	 *
	 * @param SchemaRun $run The run.
	 *
	 * @return bool True for a completed revalidation.
	 */
	private function isCompletedRevalidation(SchemaRun $run): bool {
		return $run->getType() === SchemaRun::TYPE_REVALIDATION && $run->getState() === SchemaRun::STATE_COMPLETED;
	}//end isCompletedRevalidation()

	/**
	 * The invalid count of one completed revalidation: its report, else its invalid entries.
	 *
	 * @param SchemaRun $run The run.
	 *
	 * @return int|null The count, or null when the entries cannot be read.
	 */
	private function invalidCountOf(SchemaRun $run): ?int {
		$report = ($run->getReport() ?? []);
		if (array_key_exists('invalid', $report) === true) {
			return (int)$report['invalid'];
		}

		try {
			return count($this->runs->runEntryMapper->findByRun(runId: $run->getId(), filter: new OutcomeFilter(outcome: SchemaRunEntry::OUTCOME_INVALID)));
		} catch (\Throwable $e) {
			return null;
		}

	}//end invalidCountOf()
}//end class
