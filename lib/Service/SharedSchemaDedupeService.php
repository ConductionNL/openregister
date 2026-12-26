<?php

/**
 * OpenRegister SharedSchemaDedupeService
 *
 * Detects schema entities that more than one register co-owns, attributes the
 * canonical owner from the referencing registers' own app configuration, and
 * splits the non-canonical ones onto their own schema entity — moving their
 * object rows with it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Service\SharedSchema\SharedSchemaOwnership;
use OCA\OpenRegister\Service\SharedSchema\SharedSchemaPlanner;
use OCA\OpenRegister\Service\SharedSchema\SharedSchemaSplitWriter;
use OCA\OpenRegister\Service\SharedSchema\SharedSchemaStore;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Split schema entities that several registers wrongly share.
 *
 * A schema row carries no register column: the relation lives only as a JSON id
 * list on the register. Before the per-register slug-uniqueness fix in
 * {@see ImportHandler}, an import that resolved a slug globally re-used whatever
 * schema row already carried that slug, so two apps could end up pointing at one
 * entity. From then on every import of either app rewrote the definition for
 * both — last import wins, instance-wide.
 *
 * `occ openregister:registers:relink-schemas` ADDS lost linkage; this service is
 * its counterpart, which SPLITS linkage that was never meant to be shared.
 *
 * Attribution is evidence-based rather than heuristic, and lives in
 * {@see SchemaAttribution}. When the evidence does not single one owner out the
 * repair REFUSES and asks for an explicit `--keep`: guessing an owner is what
 * produced the damage in the first place.
 *
 * @spec openspec/changes/archive/2026-10-30-dedupe-shared-schemas/proposal.md
 */
class SharedSchemaDedupeService implements SharedSchemaDedupeServiceInterface {

	/**
	 * Plans each shared schema.
	 *
	 * @var SharedSchemaPlanner
	 */
	private readonly SharedSchemaPlanner $planner;

	/**
	 * Carries out one split.
	 *
	 * @var SharedSchemaSplitWriter
	 */
	private readonly SharedSchemaSplitWriter $writer;

	/**
	 * Constructor.
	 *
	 * @param SharedSchemaStore     $store     The database connection, the register and schema mappers and the table migrator
	 * @param SharedSchemaOwnership $ownership The import handler, the configuration locator and the attribution rules
	 * @param LoggerInterface       $logger    Audit trail for every mutation.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SharedSchemaStore $store,
		private readonly SharedSchemaOwnership $ownership,
		private readonly LoggerInterface $logger,
	) {
		$this->planner = new SharedSchemaPlanner(store: $store, ownership: $ownership);
		$this->writer  = new SharedSchemaSplitWriter(store: $store, ownership: $ownership);
	}//end __construct()

	/**
	 * Parse the repeatable `--keep` option.
	 *
	 * @param array<int, mixed> $raw The raw option values.
	 *
	 * @return array{perSchema: array<int,int>, global: int|null} The parsed overrides.
	 *
	 * @throws RuntimeException When a value is not a positive id or id pair.
	 *
	 * @spec openspec/changes/archive/2026-10-30-dedupe-shared-schemas/proposal.md
	 */
	#[\Override]
	public function parseKeep(array $raw): array {
		return $this->ownership->attribution->parseKeep(raw: $raw);
	}//end parseKeep()

	/**
	 * Inspect the instance and produce the full repair plan.
	 *
	 * Reports only — never mutates, so the operator sees every split, every row
	 * move and every column that would be left behind before opting in.
	 *
	 * @param int|null          $registerId Limit to plans involving this register, or null for all.
	 * @param array<string, mixed> $keep    The parsed `--keep` overrides.
	 *
	 * @return array<int, array<string, mixed>> One entry per shared schema.
	 *
	 * @spec openspec/changes/archive/2026-10-30-dedupe-shared-schemas/proposal.md
	 */
	#[\Override]
	public function inspect(?int $registerId, array $keep): array {
		$run    = new SharedSchemaPlanRun(registers: $this->loadRegisters(), keep: $keep);
		$stored = array_map(fn (Register $register) => $register->getSchemas(), $run->registers);

		$plan = [];
		foreach ($this->ownership->attribution->indexShared(registerSchemas: $stored) as $schemaId => $registerIds) {
			if ($this->involves(registerId: $registerId, registerIds: $registerIds) === false) {
				continue;
			}

			$entry = $this->planner->plan(run: $run, use: new SharedSchemaUse(schemaId: $schemaId, registerIds: $registerIds));
			if ($entry !== null) {
				$plan[] = $entry;
			}
		}

		return $plan;
	}//end inspect()

	/**
	 * Whether a shared schema is in scope: no register filter, or the filtered register references it.
	 *
	 * @param int|null $registerId  The register filter, or null for all.
	 * @param int[]    $registerIds The registers referencing the schema.
	 *
	 * @return bool
	 */
	private function involves(?int $registerId, array $registerIds): bool {
		return $registerId === null || in_array($registerId, $registerIds, true) === true;
	}//end involves()

	/**
	 * Execute one planned split.
	 *
	 * Creation of the schema, the relink and the row move are one unit: a
	 * half-applied split leaves a register pointing at an entity whose table holds
	 * no rows, which is worse than the shared state it started from.
	 *
	 * Unmapped columns are moved without them; {@see self::applySplitStrictly()} refuses instead.
	 *
	 * @param array<string, mixed> $entry  One {@see self::inspect()} plan entry.
	 * @param int                  $target The non-canonical register id to split off.
	 *
	 * @return array{newSchemaId: int, rows: int, unmapped: string[], backup: string|null} The outcome.
	 *
	 * @throws RuntimeException When the split is refused or fails; nothing is committed.
	 *
	 * @spec openspec/changes/archive/2026-10-30-dedupe-shared-schemas/proposal.md
	 */
	#[\Override]
	public function applySplit(array $entry, int $target): array {
		return $this->applyRun(run: new SchemaSplitRun(entry: $entry, target: $target), strict: false);
	}//end applySplit()

	/**
	 * Execute one planned split, refused when any source column has no destination.
	 *
	 * @param array<string, mixed> $entry  One {@see self::inspect()} plan entry.
	 * @param int                  $target The non-canonical register id to split off.
	 *
	 * @return array{newSchemaId: int, rows: int, unmapped: string[], backup: string|null} The outcome.
	 *
	 * @throws RuntimeException When the split is refused or fails; nothing is committed.
	 *
	 * @spec openspec/changes/archive/2026-10-30-dedupe-shared-schemas/proposal.md
	 */
	#[\Override]
	public function applySplitStrictly(array $entry, int $target): array {
		return $this->applyRun(run: new SchemaSplitRun(entry: $entry, target: $target), strict: true);
	}//end applySplitStrictly()

	/**
	 * Check one split run, then execute it in a single transaction.
	 *
	 * @param SchemaSplitRun $run    The plan entry and the register to split off.
	 * @param bool           $strict Whether unmapped columns must refuse the move.
	 *
	 * @return array{newSchemaId: int, rows: int, unmapped: string[], backup: string|null} The outcome.
	 *
	 * @throws RuntimeException When the split is refused or fails; nothing is committed.
	 */
	private function applyRun(SchemaSplitRun $run, bool $strict): array {
		$split = $this->attributedSplit(run: $run);
		if ($strict === true) {
			$this->assertNothingUnmapped(unmapped: ($split['unmapped'] ?? []));
		}

		$this->store->db->beginTransaction();
		try {
			$outcome = $this->splitAndLog(run: $run, split: $split);
			$this->store->db->commit();
		} catch (Throwable $e) {
			$this->store->db->rollBack();
			throw $e;
		}

		return $outcome;
	}//end applyRun()

	/**
	 * Carry out the split and log it.
	 *
	 * @param SchemaSplitRun       $run   The split run.
	 * @param array<string, mixed> $split The plan's split for the target register.
	 *
	 * @return array{newSchemaId: int, rows: int, unmapped: list<string>, backup: string} The outcome.
	 */
	private function splitAndLog(SchemaSplitRun $run, array $split): array {
		$outcome = $this->writer->split(run: $run, split: $split);
		$this->logSplit(run: $run, rows: $outcome['rows']);

		return $outcome;
	}//end splitAndLog()

	/**
	 * The split planned for the target register, refused when it is not in the plan or the owner is unknown.
	 *
	 * @param SchemaSplitRun $run The plan entry and the register to split off.
	 *
	 * @return array<string, mixed> The planned split.
	 *
	 * @throws RuntimeException When the target is not in the plan or the plan has no owner.
	 */
	private function attributedSplit(SchemaSplitRun $run): array {
		$split = ($run->entry['splits'][$run->target] ?? null);
		if (is_array($split) === false) {
			throw new RuntimeException(sprintf('Register %d is not part of this plan.', $run->target));
		}

		if (($run->entry['owner'] ?? null) === null) {
			throw new RuntimeException(
				sprintf('Schema %d is unattributed; pass --keep to name the owner.', $run->oldId())
			);
		}

		return $split;
	}//end attributedSplit()

	/**
	 * Strict mode: refuse a move that would leave source columns without a destination.
	 *
	 * @param string[] $unmapped The source columns with no destination.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When any column is unmapped.
	 */
	private function assertNothingUnmapped(array $unmapped): void {
		if ($unmapped === []) {
			return;
		}

		throw new RuntimeException(
			sprintf(
				'Strict mode: %d source column(s) have no destination (%s).',
				count($unmapped),
				implode(', ', $unmapped)
			)
		);
	}//end assertNothingUnmapped()

	/**
	 * Record the split in the log.
	 *
	 * @param SchemaSplitRun $run  The finished split run.
	 * @param int            $rows The number of rows moved.
	 *
	 * @return void
	 */
	private function logSplit(SchemaSplitRun $run, int $rows): void {
		$this->logger->warning(
			message: sprintf(
				'[SharedSchemaDedupe] Register %d split off shared schema %d onto %d (%d row(s) moved).',
				$run->target,
				$run->oldId(),
				$run->newId,
				$rows
			),
			context: ['file' => __FILE__, 'line' => __LINE__, 'register' => $run->target, 'schema' => $run->oldId()]
		);
	}//end logSplit()

	/**
	 * Load every register keyed by id.
	 *
	 * @return array<int, Register> registerId => register.
	 */
	private function loadRegisters(): array {
		$registers = [];
		// No instanceof filter: findAll() is declared to return Register[].
		foreach ($this->store->registerMapper->findAll(_multitenancy: false) as $register) {
			$registers[(int)$register->getId()] = $register;
		}

		return $registers;
	}//end loadRegisters()
}//end class
