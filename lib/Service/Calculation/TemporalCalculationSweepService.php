<?php

/**
 * OpenRegister Temporal Calculation Sweep Service
 *
 * The clockwork that makes time-dependent declared behaviour LIVE without
 * object writes (dsar-escalation-and-dpia, closing the pipelinq
 * `consume-or-dsar` deadline-escalation gap): materialised calculations whose
 * expressions reference the evaluation clock (`now`) — e.g. the DSAR
 * `escalationTier` — go stale on objects nobody touches, so the schema's
 * declared `calculatedChange` notification rules (reminder / escalation /
 * breach) never fire for exactly the proactive case they exist for.
 *
 * The sweep periodically re-evaluates those calculations for objects in
 * non-terminal lifecycle states and persists ONLY changed values through the
 * normal `ObjectService` write path. The write re-runs the save-time
 * materialisation listener and emits the standard object-updated event with
 * old+new data, so `AnnotationNotificationListener` evaluates the declared
 * `calculatedChange` rules — zero new notification machinery (ADR-031:
 * behaviour stays declared on the schema; this job is generic clockwork any
 * future `now`-dependent schema inherits for free).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/dsar-escalation-and-dpia/specs/dsar-deadline-escalation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation;

use OCA\OpenRegister\Db\MagicMapper\MagicTableRowReaderInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\SweepPages;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\SweepPass;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\SweepRun;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\SweepTarget;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalCalculations;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalSchemaScan;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalSchemaSweeper;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalSweepCursor;

/**
 * Re-materialise `now`-dependent calculations for untouched objects.
 *
 * The enumeration, the temporal detection and the per-schema sweep are each
 * a collaborator in the TemporalSweep namespace; this class runs the pass and
 * keeps the summary.
 *
 * @spec openspec/changes/dsar-escalation-and-dpia/specs/dsar-deadline-escalation/spec.md
 *   (Requirement: Time-dependent calculated fields re-evaluate without object writes)
 */
class TemporalCalculationSweepService implements TemporalCalculationSweepServiceInterface {

	/**
	 * Pages one run may read over every table: 50 pages of 200 rows. A larger
	 * sweep stops there and the next run continues from the stored cursor.
	 *
	 * @var int
	 */
	public const PAGES_PER_RUN = 50;

	/**
	 * Materialised and `now`-dependent calculation detection; stateless, so the sweep builds its own.
	 *
	 * @var TemporalCalculations
	 */
	private readonly TemporalCalculations $calculations;

	/**
	 * Constructor.
	 *
	 * @param TemporalSchemaScan $scan Schema and register enumeration (system scope).
	 * @param TemporalSchemaSweeper $sweeper Sweeps the objects of one temporal schema.
	 * @param MagicTableRowReaderInterface $objectMapper Raw per-table object enumeration.
	 * @param TemporalSweepCursor $cursor Where a sweep that ran out of pages stopped.
	 */
	public function __construct(
		private readonly TemporalSchemaScan $scan,
		private readonly TemporalSchemaSweeper $sweeper,
		private readonly MagicTableRowReaderInterface $objectMapper,
		private readonly TemporalSweepCursor $cursor,
	) {
		$this->calculations = new TemporalCalculations();
	}//end __construct()

	/**
	 * Run one sweep over every schema with `now`-dependent materialised
	 * calculations.
	 *
	 * @return array{schemasScanned: int, temporalSchemas: int, objectsEvaluated: int, objectsRewritten: int, errors: int} Sweep summary.
	 *
	 * @spec openspec/changes/dsar-escalation-and-dpia/specs/dsar-deadline-escalation/spec.md
	 *   (Scenario: Untouched case crosses the reminder tier)
	 */
	#[\Override]
	public function runSweep(): array {
		$summary = $this->emptySummary();
		$schemas = $this->scan->schemas();
		if ($schemas === null) {
			$summary['errors']++;
			return $summary;
		}

		$this->sweepAll(schemas: $schemas, summary: $summary);

		return $summary;
	}//end runSweep()

	/**
	 * Sweep every temporal schema that a register holds, from the stored cursor on.
	 *
	 * A run reads at most PAGES_PER_RUN pages. When they run out mid-table the
	 * cursor keeps the schema and row offset, and the next run starts there.
	 * A run that reaches the end of the last table clears the cursor.
	 *
	 * @param array<int, Schema> $schemas Every schema.
	 * @param array<string, int> $summary Running summary counters (by reference).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
	 */
	private function sweepAll(array $schemas, array &$summary): void {
		[$first, $offset] = $this->cursor->position(schemas: $schemas);
		$pass      = $this->newPass(offset: $offset, summary: $summary);
		$stoppedIn = $this->sweepUntilBudgetEnds(schemas: array_slice(array_values($schemas), $first), pass: $pass);
		$summary   = $pass->summary;
		if ($stoppedIn !== null) {
			$this->cursor->stopAt(schema: $stoppedIn, offset: $pass->pages->offset);
			return;
		}

		$this->cursor->clear();
	}//end sweepAll()

	/**
	 * A sweep run with this run's page budget, starting at a row offset.
	 *
	 * @param int                $offset  The row offset to start the first schema at.
	 * @param array<string, int> $summary The summary counters so far.
	 *
	 * @return SweepPass
	 */
	private function newPass(int $offset, array $summary): SweepPass {
		return new SweepPass(
			registers: $this->scan->registers(),
			pages: new SweepPages(pagesLeft: self::PAGES_PER_RUN),
			offset: $offset,
			summary: $summary
		);
	}//end newPass()

	/**
	 * Sweep the schemas in order until the page budget runs out.
	 *
	 * @param array<int, Schema> $schemas The schemas from the starting one on.
	 * @param SweepPass          $pass    The run's registers, page budget and summary.
	 *
	 * @return Schema|null The schema whose table the budget ran out in; null when every table was read to its end.
	 *
	 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
	 */
	private function sweepUntilBudgetEnds(array $schemas, SweepPass $pass): ?Schema {
		foreach ($schemas as $schema) {
			if ($this->sweepSchema(schema: $schema, pass: $pass) === false) {
				return $schema;
			}
		}

		return null;
	}//end sweepUntilBudgetEnds()

	/**
	 * Sweep one schema when it is temporal and a register holds it.
	 *
	 * @param Schema    $schema The schema.
	 * @param SweepPass $pass   The run's registers, page budget and summary.
	 *
	 * @return bool False when the page budget ran out before the end of its table.
	 *
	 * @spec openspec/changes/temporal-sweep-paged/specs/dsar-deadline-escalation/spec.md
	 */
	private function sweepSchema(Schema $schema, SweepPass $pass): bool {
		$pass->summary['schemasScanned']++;
		$offset = $pass->takeOffset();
		$target = $this->targetFor(schema: $schema, registers: $pass->registers);
		if ($target === null) {
			return true;
		}

		$pass->summary['temporalSchemas']++;
		$pass->pages->start(offset: $offset);
		$pass->add(counts: $this->sweeper->sweepFrom(run: new SweepRun(target: $target, rows: $this->objectMapper, pages: $pass->pages)));
		return $pass->pages->complete;
	}//end sweepSchema()

	/**
	 * Whether any materialised calculation references the evaluation clock.
	 *
	 * Detects both the `{"now": []}` operator anywhere in the expression tree
	 * and the literal `"now"` argument accepted by `dateDiff`-style
	 * operators.
	 *
	 * @param array<string, mixed> $calculations The schema's materialised calculations.
	 *
	 * @return bool True when at least one expression is time-dependent.
	 *
	 * @spec openspec/changes/dsar-escalation-and-dpia/specs/dsar-deadline-escalation/spec.md
	 *   (Requirement: Time-dependent calculated fields re-evaluate without object writes)
	 */
	public function hasTemporalCalculation(array $calculations): bool {
		return $this->calculations->anyTemporal(calculations: $calculations);
	}//end hasTemporalCalculation()

	/**
	 * The sweep target for a schema, or null when it is skipped.
	 *
	 * Schemas with no `now`-dependent materialised calculation are skipped
	 * entirely, as are schemas no register holds.
	 *
	 * @param Schema $schema The schema.
	 * @param array<int, Register> $registers All registers.
	 *
	 * @return SweepTarget|null The target, or null.
	 */
	private function targetFor(Schema $schema, array $registers): ?SweepTarget {
		$calcs = $this->calculations->materialised(schema: $schema);
		if ($calcs === [] || $this->hasTemporalCalculation(calculations: $calcs) === false) {
			return null;
		}

		$register = $this->scan->registerOf(schema: $schema, registers: $registers);
		if ($register === null) {
			return null;
		}

		return new SweepTarget(register: $register, schema: $schema, calcs: $calcs);
	}//end targetFor()

	/**
	 * The summary counters, all zero.
	 *
	 * @return array{schemasScanned: int, temporalSchemas: int, objectsEvaluated: int, objectsRewritten: int, errors: int} The summary.
	 */
	private function emptySummary(): array {
		return [
			'schemasScanned' => 0,
			'temporalSchemas' => 0,
			'objectsEvaluated' => 0,
			'objectsRewritten' => 0,
			'errors' => 0,
		];
	}//end emptySummary()
}//end class
