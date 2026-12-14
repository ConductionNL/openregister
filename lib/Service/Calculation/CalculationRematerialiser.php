<?php

/**
 * OpenRegister calculation rematerialiser
 *
 * Re-evaluates the materialised calculations of a (register, schema) over a
 * selection (ids or the object list filters) and saves each row whose value
 * changed. The occ command, the recompute endpoint and its queued run share it,
 * so all three give the same counts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation;

use DateTimeInterface;
use OCA\OpenRegister\Command\RematerialiseRun;
use OCA\OpenRegister\Command\Support\RematerialiseEvaluation;
use OCA\OpenRegister\Command\Support\RematerialiseStorage;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\CalculationRecomputeInterface;
use OCA\OpenRegister\Kernel\Contracts\StringTypedValuesRestorerInterface;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Re-evaluates the materialised calculations over a selection and saves the rows that changed.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Reads the rows, resolves references and aggregates,
 *   asks the update right and saves; each collaborator is one of those steps.
 * @SuppressWarnings(PHPMD.TooManyMethods)          The row walk is split into one step per method.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The row walk RematerialiseCalculationsCommand carried,
 *   moved here whole so the command, the endpoint and the queued job share it; already one step per method.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
class CalculationRematerialiser implements CalculationRecomputeInterface {

	/**
	 * The most objects the endpoint recomputes within the request; more are queued.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public const SYNC_LIMIT = 500;

	/**
	 * Wire the stores, the evaluator and, for a run on behalf of a user, the permission handler.
	 *
	 * @param RematerialiseStorage               $storage    Register, schema and object stores.
	 * @param RematerialiseEvaluation            $evaluation Evaluator and reference pre-resolvers.
	 * @param StringTypedValuesRestorerInterface $types      Restores the stored form of `type: string` values the read decoded.
	 * @param ObjectUpdateRightsInterface|null   $rights     Answers the update right of a run with an actor; null refuses every such row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function __construct(
		private readonly RematerialiseStorage $storage,
		private readonly RematerialiseEvaluation $evaluation,
		private readonly StringTypedValuesRestorerInterface $types,
		private readonly ?ObjectUpdateRightsInterface $rights=null,
	) {
	}//end __construct()

	/**
	 * Re-evaluate the selection's materialised calculations and save the rows whose value changed.
	 *
	 * @param RegisterSchema       $table     The register the rows live in and the schema that declares the calculations.
	 * @param RecomputeSelection   $selection The rows: ids or filters, and the user acting (null for the system).
	 * @param bool                 $dryRun    Count only, write nothing.
	 * @param OutputInterface|null $output    Where the per-row lines go; null discards them.
	 *
	 * @return RecomputeResult The counts and the failed rows with their reasons.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) A dry run is the request's own flag.
	 * @SuppressWarnings(PHPMD.StaticAccess)        RecomputeSelection and RecomputeResult are immutable values; their named constructors hold no
	 *                                                                 state to inject.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function run(RegisterSchema $table, RecomputeSelection $selection, bool $dryRun, ?OutputInterface $output=null): RecomputeResult {
		$run = new RematerialiseRun(table: $table, output: ($output ?? new NullOutput()));
		$run->dryRun = $dryRun;
		$run->actor  = $selection->actor;
		if ($run->materialised === []) {
			return RecomputeResult::fromRun(run: $run);
		}

		foreach ($this->rows(run: $run, selection: $selection) as $entity) {
			$this->rematerialiseRow(run: $run, entity: $entity);
		}

		return RecomputeResult::fromRun(run: $run);
	}//end run()

	/**
	 * The register and the schema inside it, by slug, uuid or id.
	 *
	 * @param int|string $register The register.
	 * @param int|string $schema   The schema, looked up inside the register first.
	 *
	 * @return RegisterSchema The pair.
	 *
	 * @throws \Throwable When either is not found.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function table(int|string $register, int|string $schema): RegisterSchema {
		$found = $this->storage->registerMapper->find($register, _multitenancy: false);
		return new RegisterSchema(
			register: $found,
			schema: (new SchemaRefInRegister(schemas: $this->storage->schemaMapper))
				->find(schemaRef: $schema, register: $found, _multitenancy: false)
		);
	}//end table()

	/**
	 * Recompute the selection a queued argument names, as its actor or the system.
	 *
	 * @param array<string, mixed> $argument `{register, schema, ids|filters, actor, dryRun}`.
	 *
	 * @return array{touched: int, unchanged: int, failed: array<int, array{id: string, reason: string}>} The counts.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecomputeSelection and RecomputeResult are immutable values; their named constructors hold no state
	 *                                                          to inject.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	#[\Override]
	public function recomputeQueued(array $argument): array {
		return $this->run(
			table: $this->table(register: $argument['register'], schema: $argument['schema']),
			selection: RecomputeSelection::fromArgument(argument: $argument),
			dryRun: (($argument['dryRun'] ?? false) === true)
		)->toArray();
	}//end recomputeQueued()

	/**
	 * How many objects a selection holds, counted up to one past the limit.
	 *
	 * @param RegisterSchema     $table     The register and schema.
	 * @param RecomputeSelection $selection The rows.
	 * @param int                $limit     Stop counting past this many.
	 *
	 * @return int The count, at most $limit + 1.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function countUpTo(RegisterSchema $table, RecomputeSelection $selection, int $limit=self::SYNC_LIMIT): int {
		if ($selection->ids !== null) {
			return count($selection->ids);
		}

		return count(
			$this->storage->magicMapper->findAllInRegisterSchemaTable(
				table: $table,
				listing: new ListQuery(limit: ($limit + 1), filters: $selection->filters)
			)
		);
	}//end countUpTo()

	/**
	 * The selected rows; an id that names no row of the table is failed as not found.
	 *
	 * @param RematerialiseRun   $run       The run.
	 * @param RecomputeSelection $selection The rows.
	 *
	 * @return ObjectEntity[] The rows.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function rows(RematerialiseRun $run, RecomputeSelection $selection): array {
		if ($selection->ids === null) {
			return $this->filteredRows(run: $run, filters: $selection->filters);
		}

		$rows = [];
		foreach ($selection->ids as $id) {
			$row = $this->findRow(run: $run, id: $id);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end rows()

	/**
	 * The rows of the run's table that match the object list filters (none: every row).
	 *
	 * @param RematerialiseRun     $run     The run.
	 * @param array<string, mixed> $filters The object list filters.
	 *
	 * @return ObjectEntity[] The rows.
	 */
	private function filteredRows(RematerialiseRun $run, array $filters): array {
		return $this->storage->magicMapper->findAllInRegisterSchemaTable(
			table: new RegisterSchema(register: $run->register, schema: $run->schema),
			listing: new ListQuery(limit: 100000, filters: $filters)
		);
	}//end filteredRows()

	/**
	 * One selected row, or null (failed as not found) when the id names no row of the table.
	 *
	 * @param RematerialiseRun $run The run.
	 * @param string           $id  The object id.
	 *
	 * @return ObjectEntity|null The row.
	 */
	private function findRow(RematerialiseRun $run, string $id): ?ObjectEntity {
		try {
			return $this->storage->magicMapper->find(
				identifier: $id,
				register: $run->register,
				schema: $run->schema,
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			$run->fail(id: $id, reason: RecomputeResult::REASON_NOT_FOUND);
			return null;
		}
	}//end findRow()

	/**
	 * Whether the run may write a row: always as the system, else when the actor holds its update right.
	 *
	 * @param RematerialiseRun $run    The run.
	 * @param ObjectEntity     $entity The row.
	 *
	 * @return bool True when the row may be recomputed.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function mayUpdate(RematerialiseRun $run, ObjectEntity $entity): bool {
		if ($run->actor === null) {
			return true;
		}

		if ($this->rights === null) {
			return false;
		}

		return $this->rights->mayUpdateObject(uuid: (string)$entity->getUuid(), userId: $run->actor);
	}//end mayUpdate()

	/**
	 * Re-evaluate one row's materialised calculations and save it when a value changed.
	 *
	 * @param RematerialiseRun                  $run    The run.
	 * @param ObjectEntity $entity The row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function rematerialiseRow(RematerialiseRun $run, ObjectEntity $entity): void {
		$row = $this->changedRow(run: $run, entity: $entity);
		if ($row === null) {
			return;
		}

		if ($row['expected'] === []) {
			$run->unchanged++;
			return;
		}

		if ($run->dryRun === true) {
			$run->touched++;
			return;
		}

		$this->saveChangedRow(run: $run, row: $row);
	}//end rematerialiseRow()

	/**
	 * The row with the values its materialised calculations now give, or null when it is not to be recomputed.
	 *
	 * A row the actor may not update is failed as forbidden; a row without an
	 * evaluation payload is skipped.
	 *
	 * @param RematerialiseRun $run    The run.
	 * @param ObjectEntity     $entity The row.
	 *
	 * @return array<string, mixed>|null The row: entity, stored data, payload and the changed values.
	 */
	private function changedRow(RematerialiseRun $run, ObjectEntity $entity): ?array {
		if ($this->mayUpdate(run: $run, entity: $entity) === false) {
			$run->fail(id: (string)$entity->getUuid(), reason: RecomputeResult::REASON_FORBIDDEN);
			return null;
		}

		$payload = $this->evaluationPayload(run: $run, entity: $entity);
		if ($payload === null) {
			return null;
		}

		$row = ['entity' => $entity, 'data' => ($entity->getObject()), 'payload' => $payload];
		$row['expected'] = $this->changedValues(run: $run, row: $row);
		return $row;
	}//end changedRow()

	/**
	 * Build the payload the calculations evaluate: the row with `@self`, `@ref` and `@aggregate`.
	 *
	 * Declared cross-object references and aggregate-references are pre-resolved
	 * per object so the recompute path refreshes them the same way the save path does.
	 * An aggregate that could not be resolved is not a null to compare: the row's
	 * value is unknown, so the row FAILED and no payload is returned.
	 *
	 * @param RematerialiseRun                  $run    The run.
	 * @param ObjectEntity $entity The row.
	 *
	 * @return array<string, mixed>|null The payload, or null when an aggregate failed.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function evaluationPayload(RematerialiseRun $run, ObjectEntity $entity): ?array {
		$payload = $this->payloadWithReferences(run: $run, entity: $entity);
		if ($run->aggregateSpecs === null) {
			return $payload;
		}

		return $this->payloadWithAggregates(run: $run, row: ['entity' => $entity, 'payload' => $payload]);
	}//end evaluationPayload()

	/**
	 * The row with `@self`, and `@ref` when the schema declares cross-object references.
	 *
	 * @param RematerialiseRun                  $run    The run.
	 * @param ObjectEntity $entity The row.
	 *
	 * @return array<string, mixed> The payload.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function payloadWithReferences(RematerialiseRun $run, ObjectEntity $entity): array {
		$payload = (new CalculationPayload())->withSelf(data: $entity->getObject(), entity: $entity);
		if ($run->referenceSpecs !== null) {
			$payload['@ref'] = $this->evaluation->references->resolveAll(
				payload: $payload,
				references: $run->referenceSpecs,
				register: $entity->getRegister(),
				organisation: $entity->getOrganisation()
			);
		}

		return $payload;
	}//end payloadWithReferences()

	/**
	 * The payload with `@aggregate`, or null (and the row FAILED) when an aggregate could not be resolved.
	 *
	 * @param RematerialiseRun     $run The run.
	 * @param array<string, mixed> $row The row: entity and payload.
	 *
	 * @return array<string, mixed>|null The payload, or null when an aggregate failed.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function payloadWithAggregates(RematerialiseRun $run, array $row): ?array {
		$outcome = $this->evaluation->aggregates->resolveOutcome(
			referrer: new ReferringObject(payload: $row['payload'], register: $row['entity']->getRegister()),
			aggregates: $run->aggregateSpecs
		);
		if ($outcome['failed'] !== []) {
			$messages = $this->aggregateFailureMessages(failed: $outcome['failed'], uuid: (string)$row['entity']->getUuid());
			$this->reportFailedAggregates(run: $run, uuid: (string)$row['entity']->getUuid(), messages: $messages);
			return null;
		}

		$payload = $row['payload'];
		$payload['@aggregate'] = $outcome['values'];
		return $payload;
	}//end payloadWithAggregates()

	/**
	 * One error line per aggregate that could not be resolved.
	 *
	 * @param array<string, string> $failed The failure reason per aggregate name.
	 * @param string                $uuid   The row's uuid.
	 *
	 * @return string[] The lines.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function aggregateFailureMessages(array $failed, string $uuid): array {
		$messages = [];
		foreach ($failed as $name => $reason) {
			$messages[] = sprintf('  <error>! aggregate %s on %s: %s</error>', $name, $uuid, $reason);
		}

		return $messages;
	}//end aggregateFailureMessages()

	/**
	 * Count the row as FAILED and write its aggregate error lines.
	 *
	 * @param RematerialiseRun $run      The run.
	 * @param string           $uuid     The row's uuid.
	 * @param string[]         $messages The error lines.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function reportFailedAggregates(RematerialiseRun $run, string $uuid, array $messages): void {
		$run->fail(id: $uuid, reason: RecomputeResult::REASON_AGGREGATE);
		foreach ($messages as $message) {
			$run->output->writeln($message);
		}
	}//end reportFailedAggregates()

	/**
	 * Evaluate the materialised calculations and keep the values that differ from the stored ones.
	 *
	 * A `sequence` reserves exactly once, on create. This command has no
	 * SequenceContext, so re-evaluating would resolve the node to null and
	 * `concat` would render it as "", replacing every assigned number with
	 * a truncated stub ("2026-0013" -> "2026-"). Those are never rewritten.
	 *
	 * @param RematerialiseRun     $run The run.
	 * @param array<string, mixed> $row The row: entity, stored data and payload.
	 *
	 * @return array<string, mixed> The changed values, by calculation name.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function changedValues(RematerialiseRun $run, array $row): array {
		$expected = [];
		foreach ($this->recomputedValues(run: $run, row: $row) as $name => $value) {
			if (($row['data'][$name] ?? null) !== $value) {
				$expected[$name] = $value;
			}
		}

		return $expected;
	}//end changedValues()

	/**
	 * Evaluate every materialised calculation that does not use a sequence; a failing one is reported.
	 *
	 * @param RematerialiseRun     $run The run.
	 * @param array<string, mixed> $row The row: entity, stored data and payload.
	 *
	 * @return array<string, mixed> The evaluated values, by calculation name.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function recomputedValues(RematerialiseRun $run, array $row): array {
		$values = [];
		foreach ($this->recomputableCalculations(run: $run) as $name => $spec) {
			try {
				$values[(string)$name] = $this->evaluatedValue(payload: $row['payload'], spec: $spec);
			} catch (\Throwable $e) {
				$this->reportFailedCalculation(
					run: $run,
					uuid: (string)$row['entity']->getUuid(),
					message: sprintf('  <error>! %s on %s: %s</error>', (string)$name, (string)$row['entity']->getUuid(), $e->getMessage())
				);
			}
		}

		return $values;
	}//end recomputedValues()

	/**
	 * The materialised calculations whose expression uses no sequence.
	 *
	 * @param RematerialiseRun $run The run.
	 *
	 * @return array<string, array> The calculations, by name.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function recomputableCalculations(RematerialiseRun $run): array {
		$recomputable = [];
		foreach ($run->materialised as $name => $spec) {
			if ($this->evaluation->evaluator->expressionUsesSequence($spec['expression'] ?? null) === false) {
				$recomputable[$name] = $spec;
			}
		}

		return $recomputable;
	}//end recomputableCalculations()

	/**
	 * A calculation's value for a payload, a date written as ATOM.
	 *
	 * @param array<string, mixed> $payload The evaluation payload.
	 * @param array                $spec    The calculation.
	 *
	 * @return mixed The value.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function evaluatedValue(array $payload, array $spec): mixed {
		$value = $this->evaluation->evaluator->evaluate($payload, $spec['expression'] ?? null);
		if ($value instanceof DateTimeInterface) {
			return $value->format(DateTimeInterface::ATOM);
		}

		return $value;
	}//end evaluatedValue()

	/**
	 * Count a calculation failure and write its error line.
	 *
	 * @param RematerialiseRun $run     The run.
	 * @param string           $uuid    The row's uuid.
	 * @param string           $message The error line.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function reportFailedCalculation(RematerialiseRun $run, string $uuid, string $message): void {
		$run->fail(id: $uuid, reason: RecomputeResult::REASON_CALCULATION, message: $message);
	}//end reportFailedCalculation()

	/**
	 * Save a row whose calculations changed, unless an earlier save in this run already materialised it.
	 *
	 * The read decodes JSON held in a `type: string` property; the re-save hands
	 * it back as stored, or validation refuses the row. A `fallback` calculation
	 * gives the value only until an app's own save listener sets it, so a value
	 * the save kept is not a failure.
	 *
	 * @param RematerialiseRun     $run The run.
	 * @param array<string, mixed> $row The row: entity, stored data and the changed values.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function saveChangedRow(RematerialiseRun $run, array $row): void {
		$row = $this->withCurrentState(run: $run, row: $row);
		if ($row['expected'] === []) {
			self::reportAlreadyMaterialised(run: $run, entity: $row['entity']);
			$run->touched++;
			return;
		}

		$row['data'] = $this->types->restoreStringTypedValues(data: $row['data'], properties: $run->schema->getProperties());
		$row['expected'] = array_diff_key($row['expected'], $run->fallbacks());
		if ($this->saveForMaterialisation(run: $run, row: $row) === true) {
			$run->touched++;
			return;
		}

		$run->fail(id: (string)$row['entity']->getUuid(), reason: RecomputeResult::REASON_SAVE);
	}//end saveChangedRow()

	/**
	 * Say (verbose) that an earlier save in this run already materialised the row.
	 *
	 * @param RematerialiseRun $run    The run, for its output.
	 * @param ObjectEntity     $entity The row.
	 *
	 * @return void
	 */
	private static function reportAlreadyMaterialised(RematerialiseRun $run, ObjectEntity $entity): void {
		$run->output->writeln(
			sprintf('  <comment>%s already materialised by an earlier save in this run</comment>', (string)$entity->getUuid()),
			OutputInterface::VERBOSITY_VERBOSE
		);
	}//end reportAlreadyMaterialised()

	/**
	 * Replace the row's data with what is stored now, and drop the values it already holds.
	 *
	 * An earlier save in this run can already have materialised the row (saving
	 * one enrolment re-saves its siblings), and saving the snapshot taken at the
	 * start would then try to change the readOnly value back. When the row cannot
	 * be read again, the snapshot stays.
	 *
	 * @param RematerialiseRun     $run The run.
	 * @param array<string, mixed> $row The row: entity, stored data and the changed values.
	 *
	 * @return array<string, mixed> The row with current data and the values still to change.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function withCurrentState(RematerialiseRun $run, array $row): array {
		$current = $this->reread(run: $run, entity: $row['entity']);
		if ($current === null) {
			return $row;
		}

		$row['data'] = $current;
		$row['expected'] = array_filter(
			$row['expected'],
			static fn ($value, $name): bool => ($current[$name] ?? null) !== $value,
			ARRAY_FILTER_USE_BOTH
		);
		return $row;
	}//end withCurrentState()

	/**
	 * Read a row's stored data as it is now, not as the run's first read saw it.
	 *
	 * @param RematerialiseRun                  $run    The run, for its register and schema.
	 * @param ObjectEntity $entity The row from the run's first read.
	 *
	 * @return array<string, mixed>|null The stored data, or null when the row cannot be read again.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function reread(RematerialiseRun $run, ObjectEntity $entity): ?array {
		try {
			$fresh = $this->storage->magicMapper->find(
				identifier: (string)$entity->getUuid(),
				register: $run->register,
				schema: $run->schema,
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			return null;
		}

		return ($fresh->getObject());
	}//end reread()

	/**
	 * Re-save a row UNCHANGED so the save path materialises it, and check it did.
	 *
	 * The command does not write the values itself: materialised calculations
	 * are declared readOnly ("never edit by hand"), and ObjectService refuses a
	 * payload that changes them (live pass O8: "Cannot modify readOnly
	 * properties"). CalculationOnSaveListener writes them on every save, as the
	 * temporal sweep relies on; the command re-saves the stored data, as the
	 * sweep does, and then reads back that each changed value arrived.
	 *
	 * @param RematerialiseRun     $run The run, for its output.
	 * @param array<string, mixed> $row The row: entity, its stored data and the values the calculations now give, by name.
	 *
	 * @return bool True when every expected value is on the saved row.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private function saveForMaterialisation(RematerialiseRun $run, array $row): bool {
		$saved = $this->resave(run: $run, row: $row);
		if ($saved === null) {
			return false;
		}

		$missing = self::notMaterialised(after: $saved->getObject(), row: $row);
		if ($missing === []) {
			return true;
		}

		$run->output->writeln(
			sprintf('  <error>saved %s but the save did not materialise: %s</error>', (string)$row['entity']->getUuid(), implode(', ', $missing))
		);
		return false;
	}//end saveForMaterialisation()

	/**
	 * Save the row's data back as the system, or say why it failed.
	 *
	 * @param RematerialiseRun     $run The run, for its output.
	 * @param array<string, mixed> $row The row: its entity and the data to save.
	 *
	 * @return ObjectEntity|null The saved row, or null when the save failed.
	 */
	private function resave(RematerialiseRun $run, array $row): ?ObjectEntity {
		$entity = $row['entity'];
		try {
			// No user session under occ: write as the system (live pass O7).
			return $this->storage->objectService->saveObject(
				object: $row['data'],
				options: self::saveOptions(entity: $entity),
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			$run->output->writeln(sprintf('  <error>save failed on %s: %s</error>', (string)$entity->getUuid(), $e->getMessage()));
			return null;
		}
	}//end resave()

	/**
	 * The options that save a row in place: its register, schema and uuid.
	 *
	 * @param ObjectEntity $entity The row.
	 *
	 * @return ObjectSaveOptions
	 */
	private static function saveOptions(ObjectEntity $entity): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $entity->getRegister(), schema: $entity->getSchema()),
			uuid: $entity->getUuid()
		);
	}//end saveOptions()

	/**
	 * The expected values the save left as they were stored.
	 *
	 * @param array<string, mixed> $after The saved row's data.
	 * @param array<string, mixed> $row   The row: its stored data and the expected values, by name.
	 *
	 * @return array<int, string> The names that did not materialise.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private static function notMaterialised(array $after, array $row): array {
		$missing = [];
		foreach (array_keys($row['expected']) as $name) {
			if (($after[$name] ?? null) === ($row['data'][$name] ?? null)) {
				$missing[] = $name;
			}
		}

		return $missing;
	}//end notMaterialised()
}//end class
