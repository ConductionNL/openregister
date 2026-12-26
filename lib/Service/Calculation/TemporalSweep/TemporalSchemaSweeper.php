<?php

/**
 * OpenRegister TemporalSchemaSweeper
 *
 * Sweeps one register+schema pair: refreshes every object in a
 * non-terminal lifecycle state, reading the table in pages.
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
	 * Objects read per page, so a large table never sits in memory at once.
	 */
	public const PAGE = 200;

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
	 * @param SweepTarget $target The register, schema and calculations.
	 * @param MagicTableRowReaderInterface $rows Raw per-table object enumeration.
	 *
	 * @return array<string, int> The counters this target adds to the sweep summary.
	 *
	 * @spec openspec/changes/dsar-escalation-and-dpia/specs/dsar-deadline-escalation/spec.md
	 *   (Scenario: Tier crossing notifies exactly once)
	 */
	public function sweep(SweepTarget $target, MagicTableRowReaderInterface $rows): array {
		return $this->sweepFrom(target: $target, rows: $rows, offset: 0, pages: PHP_INT_MAX)['counts'];
	}//end sweep()

	/**
	 * Sweep the target from an offset for at most a number of pages.
	 *
	 * @param SweepTarget $target The register, schema and calculations.
	 * @param MagicTableRowReaderInterface $rows Raw per-table object enumeration.
	 * @param int $offset The first object to read.
	 * @param int $pages The most pages to read.
	 *
	 * @return array{counts: array<string, int>, next: int|null, pages: int} The counters, the offset to
	 *                                                                        continue from (null when the table is done)
	 *                                                                        and the pages read.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function sweepFrom(SweepTarget $target, MagicTableRowReaderInterface $rows, int $offset, int $pages): array {
		$counts = [];
		$read   = 0;
		$next   = null;
		while ($read < $pages) {
			$objects = $this->objects(target: $target, rows: $rows, offset: $offset);
			$read++;
			if ($objects === null) {
				$counts[TemporalObjectRefresher::FAILED] = (($counts[TemporalObjectRefresher::FAILED] ?? 0) + 1);
				$next = null;
				break;
			}

			foreach ($this->sweepObjects(objects: $objects, target: $target) as $counter => $count) {
				$counts[$counter] = (($counts[$counter] ?? 0) + $count);
			}

			$full    = count($objects) === self::PAGE;
			$offset += self::PAGE;
			unset($objects);
			$next = null;
			if ($full === false) {
				break;
			}

			$next = $offset;
		}

		return ['counts' => $counts, 'next' => $next, 'pages' => $read];
	}//end sweepFrom()

	/**
	 * Refresh every object outside a terminal lifecycle state.
	 *
	 * @param array<int, ObjectEntity> $objects The target's objects.
	 * @param SweepTarget $target The register, schema and calculations.
	 *
	 * @return array<string, int> The evaluated, rewritten and error counts.
	 */
	private function sweepObjects(array $objects, SweepTarget $target): array {
		$counts = [];
		$terminals = $this->terminals->of(schema: $target->schema);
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

		return $counts;
	}//end sweepObjects()

	/**
	 * One page of the target's objects in a stable order, or null after logging a failed enumeration.
	 *
	 * @param SweepTarget $target The register and schema.
	 * @param MagicTableRowReaderInterface $rows Raw per-table object enumeration.
	 * @param int $offset The first object of the page.
	 *
	 * @return array<int, ObjectEntity>|null The objects.
	 */
	private function objects(SweepTarget $target, MagicTableRowReaderInterface $rows, int $offset): ?array {
		try {
			return $rows->findAllInRegisterSchemaTable(
				table: new RegisterSchema(register: $target->register, schema: $target->schema),
				listing: new ListQuery(limit: self::PAGE, offset: $offset, sort: ['@self.uuid' => 'ASC'])
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[TemporalCalculationSweep] object enumeration failed for schema ' . (string)$target->schema->getSlug() . ': ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}
	}//end objects()
}//end class
