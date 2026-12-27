<?php

/**
 * OpenRegister TemporalSchemaSweeper
 *
 * Sweeps one register+schema pair: refreshes every object in a
 * non-terminal lifecycle state.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation\TemporalSweep
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/dsar-escalation-and-dpia/specs/dsar-deadline-escalation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation\TemporalSweep;

use OCA\OpenRegister\Db\MagicMapper\MagicTableRowReaderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use Psr\Log\LoggerInterface;

/**
 * Sweep the objects of one temporal schema.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
final class TemporalSchemaSweeper {

	/**
	 * Rows read per query (ADR-009): one page is all the sweep holds in memory.
	 *
	 * @var int
	 */
	public const PAGE_SIZE = 200;

	/**
	 * Wire the lifecycle reader, the refresher and the logger.
	 *
	 * @param LifecycleTerminals $terminals Lifecycle field + terminal states.
	 * @param TemporalObjectRefresher $refresher Recomputes and re-saves one object.
	 * @param LoggerInterface $logger Structured logging.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LifecycleTerminals $terminals,
		private readonly TemporalObjectRefresher $refresher,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Recompute the materialised calculations for every object in a
	 * non-terminal lifecycle state of the whole table, and rewrite only
	 * objects whose recomputed values changed.
	 *
	 * @param SweepTarget                  $target The register, schema and calculations.
	 * @param MagicTableRowReaderInterface $rows   Raw per-table object enumeration.
	 *
	 * @return array<string, int> The counters this target adds to the sweep summary.
	 *
	 * @spec openspec/changes/dsar-escalation-and-dpia/specs/dsar-deadline-escalation/spec.md
	 *   (Scenario: Tier crossing notifies exactly once)
	 */
	public function sweep(SweepTarget $target, MagicTableRowReaderInterface $rows): array {
		$pages = new SweepPages();
		$pages->start(offset: 0);

		return $this->sweepFrom(run: new SweepRun(target: $target, rows: $rows, pages: $pages));
	}//end sweep()

	/**
	 * Sweep a table from the run's offset until its end or the end of the page budget.
	 *
	 * The table is read PAGE_SIZE rows at a time, so the sweep holds one page of
	 * objects in memory, not the whole table. When the budget runs out first,
	 * `$run->pages->complete` stays false and `$run->pages->offset` is the first unread row.
	 *
	 * @param SweepRun $run The table, the page position and the counters.
	 *
	 * @return array<string, int> The counters this target adds to the sweep summary.
	 *
	 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
	 */
	public function sweepFrom(SweepRun $run): array {
		$run->terminals = $this->terminals->of(schema: $run->target->schema);
		while ($run->pages->hasPageLeft() === true && $this->sweepPage(run: $run) === true) {
			// Each pass reads and sweeps one page.
		}

		return $run->counts;
	}//end sweepFrom()

	/**
	 * Read and sweep one page.
	 *
	 * @param SweepRun $run The table, the page position and the counters.
	 *
	 * @return bool True when the page was full, so the table may hold more rows.
	 */
	private function sweepPage(SweepRun $run): bool {
		$objects = $this->page(run: $run);
		if ($objects === null) {
			$run->count(counter: TemporalObjectRefresher::FAILED);
			$run->pages->complete = true;
			return false;
		}

		$this->sweepObjects(run: $run, objects: $objects);
		$run->pages->advance(rows: count($objects));
		$run->pages->complete = (count($objects) < self::PAGE_SIZE);
		return $run->pages->complete === false;
	}//end sweepPage()

	/**
	 * Refresh every object of one page outside a terminal lifecycle state.
	 *
	 * @param SweepRun                 $run     The table and its counters.
	 * @param array<int, ObjectEntity> $objects The page's objects.
	 *
	 * @return void
	 */
	private function sweepObjects(SweepRun $run, array $objects): void {
		foreach ($objects as $object) {
			// Terminal cases are left alone (spec scenario) — their clock no
			// longer matters and rewriting them would churn finalised dossiers.
			if ($this->terminals->isTerminal(terminals: $run->terminals, data: ($object->getObject() ?? [])) === true) {
				continue;
			}

			$run->count(counter: 'objectsEvaluated');
			$counter = $this->refresher->refresh(object: $object, target: $run->target);
			if ($counter !== null) {
				$run->count(counter: $counter);
			}
		}
	}//end sweepObjects()

	/**
	 * The page at the run's offset, or null after logging a failed read.
	 *
	 * @param SweepRun $run The table and the page position.
	 *
	 * @return array<int, ObjectEntity>|null The objects, in primary-key order.
	 */
	private function page(SweepRun $run): ?array {
		$schema = $run->target->schema;
		try {
			return $run->rows->findAllInRegisterSchemaTable(
				table: new RegisterSchema(register: $run->target->register, schema: $schema),
				listing: new ListQuery(limit: self::PAGE_SIZE, offset: $run->pages->offset)
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[TemporalCalculationSweep] object enumeration failed for schema ' . (string)$schema->getSlug() . ': ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}
	}//end page()
}//end class
