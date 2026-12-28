<?php

/**
 * OpenRegister dedup-collided-schemas command
 *
 * Backwards remediation for the cross-app schema-slug collision (#2150).
 *
 * The per-register slug-uniqueness fix is PREVENTIVE only — its own design
 * states "no data dedup, cannot fail on existing rows". Every collision that
 * predates it therefore persists: two or more registers keep pointing at one
 * shared schema row, and whichever app imported last owns its shape.
 *
 * Observed 2026-07-28: schema #21 `skill` carries `application=pipelinq` and
 * declares `required: ["title"]`, yet register #8 `larpingapp` also points at
 * it while larpingapp's own register JSON declares `required: ["name"]`. Every
 * larpingapp skill create therefore failed with
 * HTTP 400 "The required property (title) is missing" — the app was broken for
 * users, not merely for tests.
 *
 * This command splits such rows: each non-owning register gets its OWN copy of
 * the schema and is repointed at it. Object data needs no row migration because
 * storage is already per register+schema (`oc_openregister_table_<reg>_<schema>`),
 * so the table is simply renamed to follow the new schema id.
 *
 * Ownership rule (in order):
 *   1. the register whose `application` equals the schema's `application`;
 *   2. failing that, the register with the lowest id (the original creator).
 *
 * Dry-run by default. Pass --apply to write.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec exclude Backwards data-remediation tool for the #2150 collision class; no user-facing capability spec.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCP\IDBConnection;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Split schemas that more than one register points at.
 */
class DedupCollidedSchemasCommand extends Command {
	/**
	 * Clone a schema row except its identity columns, under a new uuid and owning app.
	 */
	private const CLONE_SCHEMA_SQL = 'INSERT INTO *PREFIX*openregister_schemas
             (uuid, title, slug, description, version, summary, required, properties,
              application, organisation, owner, created, updated)
             SELECT :uuid, title, slug, description, version, summary, required, properties,
                    :app, organisation, owner, NOW(), NOW()
               FROM *PREFIX*openregister_schemas WHERE id = :sid';

	/**
	 * Replace the shared schema id with the clone's in one register's schemas array.
	 *
	 * Every parameter is CAST explicitly: Postgres cannot infer the type of a
	 * bare placeholder inside to_jsonb() and fails with "could not determine
	 * polymorphic type because input has type unknown".
	 */
	private const REPOINT_REGISTER_SQL = 'UPDATE *PREFIX*openregister_registers
                SET schemas = (
                    SELECT jsonb_agg(
                        CASE WHEN elem::text IN (CAST(:sidTxt AS text), CAST(:sidQuoted AS text))
                             THEN to_jsonb(CAST(:newIdTxt AS text))
                             ELSE elem END)
                      FROM jsonb_array_elements(schemas::jsonb) AS elem)
              WHERE id = :rid';

	/**
	 * Every schema referenced by more than one register, one row per (schema, register).
	 *
	 * `schemas` is a JSON array that may hold ids as numbers OR strings,
	 * so containment is checked against both shapes. A LIKE/substring
	 * match would be wrong here — '21' also matches '210' and '121',
	 * which inflates the collision count dramatically.
	 */
	private const COLLISIONS_SQL = 'SELECT s.id AS schema_id, s.slug AS schema_slug, s.application AS schema_app,
                       r.id AS register_id, r.slug AS register_slug, r.application AS register_app
                  FROM *PREFIX*openregister_schemas s
                  JOIN *PREFIX*openregister_registers r
                    ON (r.schemas::jsonb @> to_jsonb(s.id::text) OR r.schemas::jsonb @> to_jsonb(s.id))
                 WHERE s.id IN (
                       SELECT s2.id FROM *PREFIX*openregister_schemas s2
                        JOIN *PREFIX*openregister_registers r2
                          ON (r2.schemas::jsonb @> to_jsonb(s2.id::text) OR r2.schemas::jsonb @> to_jsonb(s2.id))
                        GROUP BY s2.id HAVING COUNT(*) > 1)';

	/**
	 * The command's options: name, mode and description.
	 */
	private const OPTIONS = [
		['apply', InputOption::VALUE_NONE, 'Actually write changes. Without this the command only reports.'],
		['register', InputOption::VALUE_REQUIRED, 'Limit to a single register slug.'],
		['schema', InputOption::VALUE_REQUIRED, 'Limit to a single schema id.'],
	];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection.
	 * @param ObjectIndexMapper|null $objectIndex Marked incomplete when a table is renamed.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly ?ObjectIndexMapper $objectIndex=null,
	) {
		parent::__construct();

	}//end __construct()

	/**
	 * Configure the command.
	 *
	 * @return void
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'openregister:schemas:dedup')
			->setDescription(
				description: 'Split schemas shared by multiple registers so each register owns its own copy (#2150 backwards fix)'
			);

		foreach (self::OPTIONS as [$name, $mode, $description]) {
			$this->addOption(name: $name, shortcut: null, mode: $mode, description: $description);
		}

	}//end configure()

	/**
	 * Find every schema referenced by more than one register.
	 *
	 * @param string|null $registerSlug Optional register slug filter.
	 * @param string|null $schemaId Optional schema id filter.
	 *
	 * @return array<int, array<string, mixed>> Collision rows.
	 */
	private function findCollisions(?string $registerSlug, ?string $schemaId): array {
		[$sql, $params] = self::collisionsQuery(schemaId: $schemaId);

		$rows = $this->db->executeQuery($sql, $params)->fetchAll();

		if ($registerSlug === null) {
			return $rows;
		}

		return self::groupsInvolving(rows: $rows, registerSlug: $registerSlug);

	}//end findCollisions()

	/**
	 * Build the collision query and its parameters, narrowed to one schema when asked.
	 *
	 * @param string|null $schemaId Optional schema id filter.
	 *
	 * @return array{0: string, 1: array<string, int>} The SQL and its parameters.
	 */
	private static function collisionsQuery(?string $schemaId): array {
		$sql    = self::COLLISIONS_SQL;
		$params = [];
		if ($schemaId !== null) {
			$sql .= ' AND s.id = :sid';
			$params['sid'] = (int)$schemaId;
		}

		return [$sql . ' ORDER BY s.id, r.id', $params];
	}//end collisionsQuery()

	/**
	 * Keep whole collision groups that involve the requested register.
	 *
	 * The owner stays visible in the report.
	 *
	 * @param array<int, array<string, mixed>> $rows         Collision rows.
	 * @param string                           $registerSlug The register slug.
	 *
	 * @return array<int, array<string, mixed>> The rows of every group the register is in.
	 */
	private static function groupsInvolving(array $rows, string $registerSlug): array {
		$keep = [];
		foreach ($rows as $row) {
			if ($row['register_slug'] === $registerSlug) {
				$keep[$row['schema_id']] = true;
			}
		}

		return array_values(
			array_filter($rows, static fn (array $r): bool => isset($keep[$r['schema_id']]) === true)
		);
	}//end groupsInvolving()

	/**
	 * Pick the register that keeps the original schema row.
	 *
	 * @param array<int, array<string, mixed>> $group All registers referencing one schema.
	 *
	 * @return array<string, mixed> The owning register row.
	 */
	private function pickOwner(array $group): array {
		$schemaApp = ($group[0]['schema_app'] ?? null);
		if (empty($schemaApp) === false) {
			foreach ($group as $row) {
				if ($row['register_app'] === $schemaApp) {
					return $row;
				}
			}
		}

		// Fallback: the oldest register wins.
		usort($group, static fn (array $a, array $b): int => ((int)$a['register_id'] <=> (int)$b['register_id']));

		return $group[0];
	}//end pickOwner()

	/**
	 * Clone a schema row, repoint the register at the clone, and move its table.
	 *
	 * @param array<string, mixed> $row The collision row of the register that must stop sharing
	 *                                  (schema_id, register_id, register_app).
	 *
	 * @return int The new schema id.
	 */
	private function splitOne(array $row): int {
		// All three steps are one unit: an earlier revision let the clone
		// INSERT commit while the repoint UPDATE failed on a type error,
		// leaving orphaned schema rows referenced by nobody. Either the
		// register ends up owning a clone, or nothing changes.
		$this->db->beginTransaction();
		try {
			$newId = $this->splitOneLocked(row: $row);
			$this->db->commit();
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}

		return $newId;
	}//end splitOne()

	/**
	 * Perform the split inside an open transaction.
	 *
	 * @param array<string, mixed> $row The collision row of the register that must stop sharing.
	 *
	 * @return int The new schema id.
	 */
	private function splitOneLocked(array $row): int {
		$newId = $this->cloneSchema(row: $row);
		$this->repointRegister(row: $row, newId: $newId);
		$this->moveTable(row: $row, newId: $newId);

		return $newId;
	}//end splitOneLocked()

	/**
	 * Clone every column of the shared schema except the identity ones, owned by the register's app.
	 *
	 * @param array<string, mixed> $row The collision row of the register that must stop sharing.
	 *
	 * @return int The new schema id.
	 */
	private function cloneSchema(array $row): int {
		$newUuid = sprintf(
			'%s-%s',
			substr(bin2hex(random_bytes(8)), 0, 8),
			substr(bin2hex(random_bytes(12)), 0, 24)
		);

		$this->db->executeStatement(
			self::CLONE_SCHEMA_SQL,
			['uuid' => $newUuid, 'app' => $row['register_app'], 'sid' => (int)$row['schema_id']]
		);

		return (int)$this->db->lastInsertId('*PREFIX*openregister_schemas');
	}//end cloneSchema()

	/**
	 * Repoint the register: replace the shared id with the clone, in whichever
	 * shape (string or number) the array happens to use.
	 *
	 * @param array<string, mixed> $row   The collision row of the register that must stop sharing.
	 * @param int                  $newId The clone's schema id.
	 *
	 * @return void
	 */
	private function repointRegister(array $row, int $newId): void {
		$schemaId = (int)$row['schema_id'];
		$this->db->executeStatement(
			self::REPOINT_REGISTER_SQL,
			[
				'sidTxt' => (string)$schemaId,
				'sidQuoted' => '"' . $schemaId . '"',
				'newIdTxt' => (string)$newId,
				'rid' => (int)$row['register_id'],
			]
		);
	}//end repointRegister()

	/**
	 * Rename the register's magic table to the clone's id and restamp its rows.
	 *
	 * Object storage is already per register+schema, so the rows only need the
	 * table to follow the new schema id — no row migration.
	 *
	 * @param array<string, mixed> $row   The collision row of the register that must stop sharing.
	 * @param int                  $newId The clone's schema id.
	 *
	 * @return void
	 */
	private function moveTable(array $row, int $newId): void {
		$schemaId = (int)$row['schema_id'];
		$registerId = (int)$row['register_id'];
		$old = 'openregister_table_' . $registerId . '_' . $schemaId;
		$new = '*PREFIX*openregister_table_' . $registerId . '_' . $newId;
		if ($this->db->tableExists($old) === false) {
			return;
		}

		$this->db->executeStatement(sprintf('ALTER TABLE *PREFIX*%s RENAME TO %s', $old, $new));
		$this->restampSchema(table: $new, ids: ['old' => $schemaId, 'new' => $newId]);

		// A renamed table holds its rows under a new name: the object index no longer says where they live.
		$this->objectIndex?->markIncomplete(reason: 'table ' . $old . ' renamed to ' . $new);
	}//end moveTable()

	/**
	 * Point every row of a renamed table at the clone's schema id.
	 *
	 * The rename alone is NOT enough: every row still carries the OLD
	 * schema id in its `_schema` column, so anything filtering by
	 * schema (queries, exports, RBAC scoping) would miss them or
	 * attribute them to the register that kept the original. Verified
	 * on the larpingapp split — 139 rows sat at `_schema = 21` inside
	 * `openregister_table_8_5440` until this ran.
	 *
	 * @param string                     $table The renamed table, with its prefix placeholder.
	 * @param array{old: int, new: int} $ids   The original schema id and the clone's schema id.
	 *
	 * @return void
	 */
	private function restampSchema(string $table, array $ids): void {
		$this->db->executeStatement(
			sprintf('UPDATE %s SET _schema = :new WHERE _schema = :old', $table),
			['new' => (string)$ids['new'], 'old' => (string)$ids['old']]
		);
	}//end restampSchema()

	/**
	 * Execute the command.
	 *
	 * @param InputInterface $input Console input.
	 * @param OutputInterface $output Console output.
	 *
	 * @return int Exit code.
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$apply = (bool)$input->getOption('apply');
		$register = $input->getOption('register');
		$schema = $input->getOption('schema');

		$rows = $this->findCollisions(registerSlug: $register, schemaId: $schema);
		if (empty($rows) === true) {
			$output->writeln('<info>No collided schemas found.</info>');
			return 0;
		}

		return $this->dedup(rows: $rows, run: new SchemaDedupRun(output: $output, apply: $apply));
	}//end execute()

	/**
	 * Report and split every shared schema in the collision rows, then summarise.
	 *
	 * @param array<int, array<string, mixed>> $rows Collision rows.
	 * @param SchemaDedupRun                   $run  Whether to write, and the console output stream.
	 *
	 * @return int Exit code: 1 when any split failed.
	 */
	private function dedup(array $rows, SchemaDedupRun $run): int {
		$groups = self::groupBySchema(rows: $rows);
		self::reportFound(groupCount: count($groups), run: $run);

		$tally = $this->splitGroups(groups: $groups, run: $run);
		$run->output->writeln($run->summaryLine(tally: $tally));

		if ($tally['failed'] === 0) {
			return 0;
		}

		return 1;
	}//end dedup()

	/**
	 * Say how many shared schemas were found, and that nothing is written on a dry run.
	 *
	 * @param int            $groupCount The number of shared schemas.
	 * @param SchemaDedupRun $run        Whether to write, and the console output stream.
	 *
	 * @return void
	 */
	private static function reportFound(int $groupCount, SchemaDedupRun $run): void {
		$run->output->writeln(sprintf('Found <comment>%d</comment> schema(s) shared by more than one register.', $groupCount));
		if ($run->apply === false) {
			$run->output->writeln('<comment>DRY RUN</comment> — pass --apply to write. Nothing has been changed.');
		}
	}//end reportFound()

	/**
	 * Split every shared schema and add up the outcomes.
	 *
	 * @param array<int, array<int, array<string, mixed>>> $groups Rows per schema id.
	 * @param SchemaDedupRun                               $run    Whether to write, and the console output stream.
	 *
	 * @return array{split: int, failed: int} The tally over all schemas.
	 */
	private function splitGroups(array $groups, SchemaDedupRun $run): array {
		$tally = ['split' => 0, 'failed' => 0];
		foreach ($groups as $group) {
			$outcome = $this->splitGroup(group: $group, run: $run);
			$tally['split']  += $outcome['split'];
			$tally['failed'] += $outcome['failed'];
		}

		return $tally;
	}//end splitGroups()

	/**
	 * Group collision rows by schema id, in row order.
	 *
	 * @param array<int, array<string, mixed>> $rows Collision rows.
	 *
	 * @return array<int, array<int, array<string, mixed>>> Rows per schema id.
	 */
	private static function groupBySchema(array $rows): array {
		$groups = [];
		foreach ($rows as $row) {
			$groups[(int)$row['schema_id']][] = $row;
		}

		return $groups;
	}//end groupBySchema()

	/**
	 * Report one shared schema and split it off every register but its owner.
	 *
	 * @param array<int, array<string, mixed>> $group The collision rows of one shared schema.
	 * @param SchemaDedupRun                   $run   Whether to write, and the console output stream.
	 *
	 * @return array{split: int, failed: int} The tally for this schema.
	 */
	private function splitGroup(array $group, SchemaDedupRun $run): array {
		$tally = ['split' => 0, 'failed' => 0];
		$owner = $this->pickOwner(group: $group);
		$run->output->writeln(self::ownerLine(first: $group[0], owner: $owner));

		foreach ($group as $row) {
			if ((int)$row['register_id'] === (int)$owner['register_id']) {
				continue;
			}

			$tally[$this->splitRow(row: $row, run: $run)]++;
		}

		return $tally;
	}//end splitGroup()

	/**
	 * The report line naming a shared schema and the register that keeps it.
	 *
	 * @param array<string, mixed> $first The schema's first collision row.
	 * @param array<string, mixed> $owner The owner's collision row.
	 *
	 * @return string
	 */
	private static function ownerLine(array $first, array $owner): string {
		return sprintf(
			"\nschema #%d <info>%s</info> (application=%s) — owner: register #%s %s",
			(int)$first['schema_id'],
			$first['schema_slug'],
			($first['schema_app'] ?? '-'),
			$owner['register_id'],
			$owner['register_slug']
		);
	}//end ownerLine()

	/**
	 * Split the schema off one register, or report that it would be.
	 *
	 * @param array<string, mixed> $row The register's collision row.
	 * @param SchemaDedupRun       $run Whether to write, and the console output stream.
	 *
	 * @return string 'split' or 'failed'.
	 */
	private function splitRow(array $row, SchemaDedupRun $run): string {
		$output = $run->output;
		if ($run->apply === false) {
			$output->writeln(sprintf('    would split -> register #%s %s', $row['register_id'], $row['register_slug']));
			return 'split';
		}

		return $this->applySplit(row: $row, output: $output);
	}//end splitRow()

	/**
	 * Split the schema off one register and say how it went.
	 *
	 * @param array<string, mixed> $row    The register's collision row.
	 * @param OutputInterface      $output The console output stream.
	 *
	 * @return string 'split' or 'failed'.
	 */
	private function applySplit(array $row, OutputInterface $output): string {
		try {
			$newId = $this->splitOne(row: $row);
			$output->writeln(
				sprintf('    <info>split</info> -> register #%s %s now owns schema #%d', $row['register_id'], $row['register_slug'], $newId)
			);
			return 'split';
		} catch (Throwable $e) {
			$output->writeln(sprintf('    <error>failed</error> register #%s: %s', $row['register_id'], $e->getMessage()));
			return 'failed';
		}
	}//end applySplit()
}//end class
