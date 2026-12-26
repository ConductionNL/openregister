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
	 * non-terminal lifecycle state and rewrite only objects whose recomputed
	 * values changed.
	 *
	 * The table is read PAGE_SIZE rows at a time, so a run holds one page of
	 * objects in memory, not the whole table. With a page budget the sweep stops
	 * when the budget is spent and leaves `$pages->complete` false with
	 * `$pages->offset` at the first unread row.
	 *
	 * @param SweepTarget                  $target The register, schema and calculations.
	 * @param MagicTableRowReaderInterface $rows   Raw per-table object enumeration.
	 * @param SweepPages|null              $pages  Start offset and page budget; null reads the whole table.
	 *
	 * @return array<string, int> The counters this target adds to the sweep summary.
	 *
	 * @spec openspec/changes/dsar-escalation-and-dpia/specs/dsar-deadline-escalation/spec.md
	 *   (Scenario: Tier crossing notifies exactly once)
	 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
	 */
	public function sweep(SweepTarget $target, MagicTableRowReaderInterface $rows, ?SweepPages $pages=null): array {
		if ($pages === null) {
			$pages = new SweepPages();
			$pages->start(offset: 0);
		}

		$counts    = [];
		$terminals = $this->terminals->of(schema: $target->schema);
		while ($pages->hasPageLeft() === true) {
			$objects = $this->page(target: $target, rows: $rows, offset: $pages->offset);
			if ($objects === null) {
				$counts[TemporalObjectRefresher::FAILED] = (($counts[TemporalObjectRefresher::FAILED] ?? 0) + 1);
				$pages->complete = true;
				return $counts;
			}

			$this->sweepObjects(objects: $objects, target: $target, terminals: $terminals, counts: $counts);
			$pages->advance(rows: count($objects));
			if (count($objects) < self::PAGE_SIZE) {
				$pages->complete = true;
				return $counts;
			}
		}

		return $counts;
	}//end sweep()

	/**
	 * Refresh every object of one page outside a terminal lifecycle state.
	 *
	 * @param array<int, ObjectEntity> $objects   The page's objects.
	 * @param SweepTarget              $target    The register, schema and calculations.
	 * @param array                    $terminals The lifecycle field and its terminal states.
	 * @param array<string, int>       $counts    The evaluated, rewritten and error counts, added to.
	 *
	 * @return void
	 */
	private function sweepObjects(array $objects, SweepTarget $target, array $terminals, array &$counts): void {
		foreach ($objects as $object) {
			// Terminal cases are left alone (spec scenario) — their clock no
			// longer matters and rewriting them would churn finalised dossiers.
			if ($this->terminals->isTerminal(terminals: $terminals, data: ($object->getObject() ?? [])) === true) {
				continue;
			}

			$counts['objectsEvaluated'] = (($counts['objectsEvaluated'] ?? 0) + 1);
			$counter = $this->refresher->refresh(object: $object, target: $target);
			if ($counter !== null) {
				$counts[$counter] = (($counts[$counter] ?? 0) + 1);
			}
		}
	}//end sweepObjects()

	/**
	 * One page of the target's objects, or null after logging a failed read.
	 *
	 * @param SweepTarget                  $target The register and schema.
	 * @param MagicTableRowReaderInterface $rows   Raw per-table object enumeration.
	 * @param int                          $offset The offset of the page's first row.
	 *
	 * @return array<int, ObjectEntity>|null The objects, in primary-key order.
	 */
	private function page(SweepTarget $target, MagicTableRowReaderInterface $rows, int $offset): ?array {
		try {
			return $rows->findAllInRegisterSchemaTable(
				table: new RegisterSchema(register: $target->register, schema: $target->schema),
				listing: new ListQuery(limit: self::PAGE_SIZE, offset: $offset)
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[TemporalCalculationSweep] object enumeration failed for schema ' . (string)$target->schema->getSlug() . ': ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}
	}//end page()
}//end class
