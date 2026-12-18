<?php

/**
 * DatabaseIntrospectionService — turns a live DBAL connection for a `type:
 * database` Source into an OpenRegister Register plus one Schema per table/view.
 *
 * Uses DBAL's `AbstractSchemaManager` so dialect differences (MySQL / PostgreSQL
 * / SQLite) are normalised by the platform layer (design D3). Column types map
 * through {@see SqlTypeMapper}; a `NOT NULL` column that is neither the primary
 * key nor database-defaulted becomes `required`; single-column foreign keys map
 * onto the canonical relation dialect (`$ref` + `objectConfiguration.handling:
 * related-object`, plus an `inversedBy` reverse side) so `_extend` resolves them
 * unchanged (design D6). Each produced schema carries the
 * `x-openregister-object-source` annotation `{provider: 'dbal-source', config:
 * {sourceId, table, idColumn}}`. Re-introspection UPDATES the existing register
 * and schemas (matched by source id / table name) rather than duplicating them.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Dbal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\Table;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\SourceInterface;
use OCA\OpenRegister\Service\Schema\SchemaDiffService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Introspects an external SQL database into an OpenRegister register + schemas.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Introspection inherently walks
 *   tables, views, columns, keys and relations in one cohesive pass; splitting it
 *   would scatter the D3-D7 design decisions across artificial helper classes.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Depends on the DBAL schema value
 *   objects plus the OR mapper/diff seams the design names explicitly.
 */
class DatabaseIntrospectionService implements DatabaseIntrospectionServiceInterface {
	/**
	 * The engine namespaces whose objects are never user tables.
	 *
	 * @var array<int, string>
	 */
	private const SYSTEM_NAMESPACES = [
		'pg_catalog.',
		'information_schema.',
		'pg_toast.',
		'mysql.',
		'performance_schema.',
		'sys.',
	];

	/**
	 * The object-source provider id every introspected schema is bound to.
	 *
	 * @var string
	 */
	public const PROVIDER_ID = 'dbal-source';

	/**
	 * Separator joining the parts of a synthesised composite-primary-key id.
	 *
	 * @var string
	 */
	public const COMPOSITE_ID_SEPARATOR = '::';

	/**
	 * Constructor.
	 *
	 * @param IntrospectionTools $tools The connection factory, the SQL type mapper and the schema differ.
	 * @param RegisterMapperInterface $registerMapper Register persistence.
	 * @param SchemaMapperInterface $schemaMapper Schema persistence.
	 * @param LoggerInterface $logger Secret-free diagnostics.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IntrospectionTools $tools,
		private readonly RegisterMapperInterface $registerMapper,
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Build the pure introspection blueprint for a source (no persistence).
	 *
	 * Returns a deterministic structure — `register` metadata plus a
	 * table-name-ordered `schemas` list — suitable for golden-file assertions
	 * and as the input to {@see introspect()}.
	 *
	 * @param SourceInterface $source The `type: database` source to introspect.
	 *
	 * @return array{register: array<string, mixed>, schemas: array<int, array<string, mixed>>}
	 *
	 * @throws DbalConnectionException When the source cannot be connected.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function buildBlueprint(SourceInterface $source): array {
		$sourceId = $this->sourceId(source: $source);
		$tables   = $this->introspectSource(source: $source, sourceId: $sourceId);

		$authConfig = ($source->getAuthConfig() ?? []);
		$writable   = (($authConfig['writable'] ?? false) === true);

		$schemas = [];
		foreach ($tables as $record) {
			$schemas[] = $this->toSchemaDefinition(record: $record, writable: $writable);
		}

		return [
			'register' => $this->registerBlueprint(source: $source, sourceId: $sourceId),
			'schemas' => $schemas,
		];
	}//end buildBlueprint()

	/**
	 * The user tables and views of a source, for an administrator to pick from.
	 *
	 * Opens the connection and reads names only: no rows, no persistence.
	 *
	 * @param SourceInterface $source The `type: database` source.
	 *
	 * @return array{tables: array<int, string>, views: array<int, string>, chosen: array<int, string>}
	 *
	 * @throws DbalConnectionException When the source cannot be connected.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	#[\Override]
	public function listTables(SourceInterface $source): array {
		$schemaManager = $this->tools->connectionFactory->getConnection(source: $source)->createSchemaManager();
		$tables        = $this->userTableNames(schemaManager: $schemaManager);
		$views         = array_values(array_diff($this->userViewNames(schemaManager: $schemaManager), $tables));

		return [
			'tables' => $tables,
			'views' => $views,
			'chosen' => $this->chosenTables(source: $source),
		];
	}//end listTables()

	/**
	 * The tables and views an administrator picked for a source; empty means all.
	 *
	 * @param SourceInterface $source The `type: database` source.
	 *
	 * @return array<int, string> The picked names.
	 */
	private function chosenTables(SourceInterface $source): array {
		$picked = (($source->getAuthConfig() ?? [])['tables'] ?? []);
		if (is_array($picked) === false) {
			return [];
		}

		return array_values(array_filter($picked, fn ($name): bool => is_string($name) === true && $name !== ''));
	}//end chosenTables()

	/**
	 * The virtual register a database source is introspected into.
	 *
	 * @param SourceInterface $source   The database source.
	 * @param string          $sourceId The owning source id.
	 *
	 * @return array<string, string> title, slug, source and description.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function registerBlueprint(SourceInterface $source, string $sourceId): array {
		return [
			'title' => (string)($source->getTitle() ?? ('Database ' . $sourceId)),
			'slug' => $this->slugify(value: 'db-' . $sourceId),
			'source' => $sourceId,
			'description' => 'Virtual register introspected from database source ' . $sourceId . '.',
		];
	}//end registerBlueprint()

	/**
	 * Introspect every user table and view of a source into working records, foreign keys applied.
	 *
	 * @param SourceInterface $source   The `type: database` source.
	 * @param string          $sourceId The source id.
	 *
	 * @return array<string, array<string, mixed>> The working records, keyed by table name.
	 *
	 * @throws DbalConnectionException When the source cannot be connected.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function introspectSource(SourceInterface $source, string $sourceId): array {
		$pass = new SourceIntrospection(
			connection: $this->tools->connectionFactory->getConnection(source: $source),
			sourceId: $sourceId
		);

		// First pass: introspect every table/view into a working record so the
		// second pass can resolve foreign-key targets and add inverse sides.
		$tables = $this->workingRecords(pass: $pass, only: $this->chosenTables(source: $source));

		// Second pass: map single-column foreign keys onto the relation dialect
		// and add the inverse side on the referenced schema.
		$this->applyForeignKeys(schemaManager: $pass->schemaManager, tables: $tables);

		return $tables;
	}//end introspectSource()

	/**
	 * The working record of every user table, then of every user view not already a table.
	 *
	 * @param SourceIntrospection $pass The schema manager and the owning source id.
	 * @param array<int, string>  $only The table and view names to keep; empty keeps all.
	 *
	 * @return array<string, array<string, mixed>> The records, keyed by table name.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function workingRecords(SourceIntrospection $pass, array $only=[]): array {
		$tableNames = $this->userTableNames(schemaManager: $pass->schemaManager);
		$viewNames  = $this->userViewNames(schemaManager: $pass->schemaManager);
		if ($only !== []) {
			$tableNames = array_values(array_intersect($tableNames, $only));
			$viewNames  = array_values(array_intersect($viewNames, $only));
		}

		$tables = [];
		foreach ($tableNames as $tableName) {
			$tables[$tableName] = $this->introspectTable(pass: $pass, table: new TableRef(name: $tableName, isView: false));
		}

		foreach ($viewNames as $viewName) {
			if (isset($tables[$viewName]) === false) {
				$tables[$viewName] = $this->introspectView(pass: $pass, viewName: $viewName);
			}
		}

		return $tables;
	}//end workingRecords()

	/**
	 * The source's table names, system objects left out, sorted.
	 *
	 * @param AbstractSchemaManager $schemaManager The schema manager.
	 *
	 * @return array<int, string> The table names.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function userTableNames(AbstractSchemaManager $schemaManager): array {
		$tableNames = array_values(
			array_filter(
				$schemaManager->listTableNames(),
				fn (string $name): bool => $this->isSystemObject(name: $name) === false
			)
		);
		sort($tableNames);

		return $tableNames;
	}//end userTableNames()

	/**
	 * The source's view names, unqualified, system objects left out, each once, sorted.
	 *
	 * @param AbstractSchemaManager $schemaManager The schema manager.
	 *
	 * @return array<int, string> The view names.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function userViewNames(AbstractSchemaManager $schemaManager): array {
		$viewNames = [];
		foreach ($schemaManager->listViews() as $view) {
			if ($this->isSystemObject(name: $view->getName()) === true) {
				continue;
			}

			$short = $this->shortName(name: $view->getName());
			if (in_array($short, $viewNames, true) === false) {
				$viewNames[] = $short;
			}
		}

		sort($viewNames);

		return $viewNames;
	}//end userViewNames()

	/**
	 * Introspect one view into a working record.
	 *
	 * DBAL 3.x schema managers list columns for TABLES only; a view's
	 * properties are derived from a single sample row instead (portable
	 * across mysql/pgsql/sqlite). An empty view yields no properties but is
	 * still served list-only via SELECT *.
	 *
	 * @param SourceIntrospection $pass     The open connection, its schema manager and the owning source id.
	 * @param string              $viewName The view name.
	 *
	 * @return array<string, mixed> The working record.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function introspectView(SourceIntrospection $pass, string $viewName): array {
		$record = $this->introspectTable(pass: $pass, table: new TableRef(name: $viewName, isView: true));

		if ($record['properties'] === []) {
			$record['properties'] = $this->viewColumnsFromSample(connection: $pass->connection, viewName: $viewName);
		}

		return $record;
	}//end introspectView()

	/**
	 * Introspect a source and persist the register + schemas idempotently.
	 *
	 * A second run over the same source updates the existing register and
	 * schemas (matched by source id / table name) and logs structural drift via
	 * {@see SchemaDiffService}; it never creates duplicates.
	 *
	 * @param SourceInterface $source The `type: database` source to introspect.
	 *
	 * @return array{register: int, created: array<int, string>, updated: array<int, string>, drift: array<int, array<string, mixed>>}
	 *
	 * @throws DbalConnectionException When the source cannot be connected.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	#[\Override]
	public function introspect(SourceInterface $source): array {
		$blueprint = $this->buildBlueprint(source: $source);
		$sourceId  = $this->sourceId(source: $source);

		$register = $this->upsertRegister(definition: $blueprint['register'], sourceId: $sourceId);
		$run      = new SchemaPersistRun();
		$run->existingSchemas = $this->existingSchemasByTable(register: $register);

		foreach ($blueprint['schemas'] as $definition) {
			$this->persistSchema(run: $run, definition: $definition);
		}

		// Keep the register's schema-id list in sync with what we just wrote.
		$register->setSchemas(array_values(array_unique($run->schemaIds)));
		$this->registerMapper->update($register);

		return $this->persistResult(run: $run, register: $register);
	}//end introspect()

	/**
	 * Write one blueprint schema: update the one already bound to its table, else create it.
	 *
	 * @param SchemaPersistRun     $run        The persistence pass.
	 * @param array<string, mixed> $definition The blueprint schema definition.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function persistSchema(SchemaPersistRun $run, array $definition): void {
		$table = $definition['configuration']['x-openregister-object-source']['config']['table'];

		if (isset($run->existingSchemas[$table]) === true) {
			$this->updateSchema(run: $run, definition: $definition);
			return;
		}

		$saved = $this->schemaMapper->createFromArray(object: $definition);
		$run->created[]   = $table;
		$run->schemaIds[] = (int)$saved->getId();
	}//end persistSchema()

	/**
	 * Update the schema already bound to a blueprint table, logging any structural drift first.
	 *
	 * @param SchemaPersistRun     $run        The persistence pass.
	 * @param array<string, mixed> $definition The blueprint schema definition.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function updateSchema(SchemaPersistRun $run, array $definition): void {
		$table    = $definition['configuration']['x-openregister-object-source']['config']['table'];
		$existing = $run->existingSchemas[$table];
		$this->recordDrift(run: $run, definition: $definition);

		$saved = $this->schemaMapper->updateFromArray(id: (int)$existing->getId(), object: $definition);
		$run->updated[]   = $table;
		$run->schemaIds[] = (int)$saved->getId();
	}//end updateSchema()

	/**
	 * Diff a blueprint schema against the one bound to its table; record and log the drift when there is any.
	 *
	 * @param SchemaPersistRun     $run        The persistence pass.
	 * @param array<string, mixed> $definition The blueprint schema definition.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function recordDrift(SchemaPersistRun $run, array $definition): void {
		$table     = $definition['configuration']['x-openregister-object-source']['config']['table'];
		$existing  = $run->existingSchemas[$table];
		$changeSet = $this->tools->diffService->diff(
			old: ['properties' => $existing->getProperties(), 'required' => $existing->getRequired()],
			new: ['properties' => $definition['properties'], 'required' => ($definition['required'] ?? [])]
		);

		if ($changeSet->hasChanges() === true) {
			$run->drift[] = ['table' => $table, 'changes' => $changeSet->getChanges()];
			$this->logger->info(
				sprintf('[DbalIntrospection] drift on table "%s": %d change(s)', $table, count($changeSet->getChanges()))
			);
		}
	}//end recordDrift()

	/**
	 * The outcome of a persistence pass: the register id and what was created, updated and drifted.
	 *
	 * @param SchemaPersistRun $run      The finished persistence pass.
	 * @param Register         $register The persisted register.
	 *
	 * @return array{register: int, created: array<int, string>, updated: array<int, string>, drift: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function persistResult(SchemaPersistRun $run, Register $register): array {
		return [
			'register' => (int)$register->getId(),
			'created' => $run->created,
			'updated' => $run->updated,
			'drift' => $run->drift,
		];
	}//end persistResult()

	/**
	 * Introspect one table/view into a working record.
	 *
	 * @param SourceIntrospection $pass  The schema manager and the owning source id.
	 * @param TableRef            $table The table/view name, and whether it is a view.
	 *
	 * @return array<string, mixed> The working table record.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function introspectTable(SourceIntrospection $pass, TableRef $table): array {
		$tableName  = $table->name;
		$isView     = $table->isView;
		$columns    = $pass->schemaManager->listTableColumns($tableName);
		$primaryKey = $this->primaryKeyColumns(schemaManager: $pass->schemaManager, table: $table);

		[$properties, $required, $nonFilterable] = $this->columnProperties(columns: $columns, primaryKey: $primaryKey);
		[$idColumn, $idColumns] = $this->resolveIdentity(primaryKey: $primaryKey, tableName: $tableName);

		return [
			'table' => $tableName,
			'slug' => $this->slugify(value: $tableName),
			'title' => $tableName,
			'isView' => $isView,
			'idColumn' => $idColumn,
			'idColumns' => $idColumns,
			'properties' => $this->withStringPrimaryKeys(properties: $properties, primaryKey: $primaryKey),
			'required' => $required,
			'nonFilterable' => $nonFilterable,
			'sourceId' => $pass->sourceId,
		];
	}//end introspectTable()

	/**
	 * The JSON-Schema property of each column, the required columns, and the columns that cannot be filtered on.
	 *
	 * @param array<int|string, Column> $columns    The table's columns.
	 * @param array<int, string>        $primaryKey The primary-key columns.
	 *
	 * @return array{0: array<string, array<string, mixed>>, 1: array<int, string>, 2: array<int, string>}
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function columnProperties(array $columns, array $primaryKey): array {
		$properties    = [];
		$required      = [];
		$nonFilterable = [];

		foreach ($columns as $column) {
			$name     = $column->getName();
			$fragment = $this->tools->typeMapper->mapColumn(column: $column);

			if (($fragment['x-filterable'] ?? true) === false) {
				$nonFilterable[] = $name;
			}

			unset($fragment['x-filterable']);
			$properties[$name] = $fragment;

			if ($this->isRequired(column: $column, primaryKey: $primaryKey) === true) {
				$required[] = $name;
			}
		}

		return [$properties, $required, $nonFilterable];
	}//end columnProperties()

	/**
	 * The properties with every primary-key column declared `type: string`.
	 *
	 * The virtual object id IS a string (reads present it as one, URLs deliver
	 * it as one), so an integer declaration would fail write validation for the
	 * very value the read path returns. The database still stores/coerces the
	 * native column type.
	 *
	 * The id columns are exactly the primary-key columns: one for a single id,
	 * all of them for a composite id, none when there is no primary key.
	 *
	 * @param array<string, array<string, mixed>> $properties The column properties.
	 * @param array<int, string>                  $primaryKey The ordered primary-key columns (possibly empty).
	 *
	 * @return array<string, array<string, mixed>> The properties.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function withStringPrimaryKeys(array $properties, array $primaryKey): array {
		foreach ($primaryKey as $pkColumn) {
			if (isset($properties[$pkColumn]) === true) {
				$properties[$pkColumn] = array_merge(
					$properties[$pkColumn],
					['type' => 'string', 'description' => 'External primary key (presented as a string).']
				);
				unset($properties[$pkColumn]['format']);
			}
		}

		return $properties;
	}//end withStringPrimaryKeys()

	/**
	 * Derive a view's properties from a single sample row.
	 *
	 * DBAL 3.x schema managers only introspect columns of real tables, so a
	 * view's shape is read from `SELECT * … LIMIT 1` and typed from the PHP
	 * value types. An empty view yields no properties (list-only via SELECT *).
	 *
	 * @param Connection $connection The open connection.
	 * @param string $viewName The view name.
	 *
	 * @return array<string, array<string, mixed>> Property name → JSON-Schema fragment.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function viewColumnsFromSample(Connection $connection, string $viewName): array {
		$row = $this->sampleViewRow(connection: $connection, viewName: $viewName);
		if (is_array($row) === false) {
			return [];
		}

		$properties = [];
		foreach ($row as $column => $value) {
			$properties[(string)$column] = $this->sampledValueType(value: $value);
		}

		return $properties;
	}//end viewColumnsFromSample()

	/**
	 * Read one row of a view with `SELECT * … LIMIT 1`, logging a warning when the view cannot be sampled.
	 *
	 * @param Connection $connection The open connection.
	 * @param string     $viewName   The view name.
	 *
	 * @return array<string, mixed>|false The sample row; false when the view is empty or could not be sampled.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function sampleViewRow(Connection $connection, string $viewName): array|false {
		try {
			$qb = $connection->createQueryBuilder();
			$qb->select('*')
				->from($connection->getDatabasePlatform()->quoteIdentifier($viewName))
				->setMaxResults(1);
			return $qb->executeQuery()->fetchAssociative();
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('[DbalIntrospection] could not sample view "%s": %s', $viewName, $e->getMessage())
			);
			return false;
		}
	}//end sampleViewRow()

	/**
	 * Type a sampled view value from its PHP type.
	 *
	 * @param mixed $value The sampled value.
	 *
	 * @return array<string, string> The JSON-Schema type fragment.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function sampledValueType(mixed $value): array {
		return match (gettype($value)) {
			'integer' => ['type' => 'integer'],
			'double' => ['type' => 'number'],
			'boolean' => ['type' => 'boolean'],
			default => ['type' => 'string'],
		};
	}//end sampledValueType()

	/**
	 * Resolve the ordered primary-key column names for a table.
	 *
	 * @param AbstractSchemaManager $schemaManager The schema manager.
	 * @param TableRef              $table         The table name, and whether it is a view (never has a PK).
	 *
	 * @return array<int, string> The PK column names in order (possibly empty).
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function primaryKeyColumns(AbstractSchemaManager $schemaManager, TableRef $table): array {
		if ($table->isView === true) {
			return [];
		}

		try {
			$introspected = $schemaManager->introspectTable($table->name);
		} catch (Throwable $e) {
			return [];
		}

		return $this->tablePrimaryKey(table: $introspected);
	}//end primaryKeyColumns()

	/**
	 * Extract the ordered primary-key column list from a DBAL Table.
	 *
	 * @param Table $table The introspected table.
	 *
	 * @return array<int, string> The PK column names in order (possibly empty).
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function tablePrimaryKey(Table $table): array {
		$pk = $table->getPrimaryKey();
		if ($pk === null) {
			return [];
		}

		return array_values($pk->getColumns());
	}//end tablePrimaryKey()

	/**
	 * Decide the id shape from the primary key (single / composite / none).
	 *
	 * @param array<int, string> $primaryKey The ordered PK column names.
	 * @param string $tableName The table name (for logging).
	 *
	 * @return array{0: string|null, 1: array<int, string>|null} [idColumn, idColumns].
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function resolveIdentity(array $primaryKey, string $tableName): array {
		if (count($primaryKey) === 1) {
			return [$primaryKey[0], null];
		}

		if (count($primaryKey) > 1) {
			$this->logger->info(
				sprintf('[DbalIntrospection] table "%s" has a composite primary key (%s) — using a joined id', $tableName, implode(', ', $primaryKey))
			);
			return [null, array_values($primaryKey)];
		}

		$this->logger->info(
			sprintf('[DbalIntrospection] table "%s" has no primary key — schema is read-list-only', $tableName)
		);
		return [null, null];
	}//end resolveIdentity()

	/**
	 * Whether a column becomes a `required` property.
	 *
	 * `NOT NULL` columns are required EXCEPT the primary key and any column that
	 * carries a database default (both are server-populated, so their absence in
	 * a read projection is valid — design D5).
	 *
	 * @param Column $column The introspected column.
	 * @param array<int, string> $primaryKey The PK column names.
	 *
	 * @return bool True when the column is required.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function isRequired(Column $column, array $primaryKey): bool {
		if ($column->getNotnull() === false) {
			return false;
		}

		if (in_array($column->getName(), $primaryKey, true) === true) {
			return false;
		}

		return ($column->getDefault() === null);
	}//end isRequired()

	/**
	 * Map single-column foreign keys onto the relation dialect and add inverses.
	 *
	 * Each record carries its schema slug; the records' keys are the tables a
	 * key may target.
	 *
	 * @param AbstractSchemaManager               $schemaManager The schema manager.
	 * @param array<string, array<string, mixed>> $tables        The working records, keyed by table name (mutated).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function applyForeignKeys(AbstractSchemaManager $schemaManager, array &$tables): void {
		foreach ($tables as $tableName => $record) {
			if ($record['isView'] === true) {
				continue;
			}

			foreach ($this->foreignKeysFor(schemaManager: $schemaManager, tableName: $tableName) as $key) {
				$this->applyForeignKey(key: $key, tables: $tables);
			}
		}
	}//end applyForeignKeys()

	/**
	 * Map one foreign key onto the relation dialect and add its inverse.
	 *
	 * A multi-column key is skipped (v1 maps single-column keys only), as is
	 * a key whose target table is not introspected.
	 *
	 * @param TableForeignKey                     $key    The constraint and its owning table.
	 * @param array<string, array<string, mixed>> $tables The working records, keyed by table name (mutated).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function applyForeignKey(TableForeignKey $key, array &$tables): void {
		if (count($key->constraint->getLocalColumns()) !== 1) {
			$this->logger->info(
				sprintf('[DbalIntrospection] skipping multi-column foreign key on "%s" (v1 maps single-column FKs only)', $key->tableName)
			);
			return;
		}

		if (isset($tables[$this->foreignTableOf(key: $key)]) === false) {
			return;
		}

		$this->applyOwningSide(key: $key, tables: $tables);
		$this->applyInverseSide(key: $key, tables: $tables);
	}//end applyForeignKey()

	/**
	 * Type the local column of a single-column foreign key as a relation to the referenced schema.
	 *
	 * @param TableForeignKey                     $key    The constraint and its owning table.
	 * @param array<string, array<string, mixed>> $tables The working records, keyed by table name (mutated).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function applyOwningSide(TableForeignKey $key, array &$tables): void {
		$localColumn    = $this->localColumnOf(key: $key);
		$existingFormat = ($tables[$key->tableName]['properties'][$localColumn]['format'] ?? null);
		$tables[$key->tableName]['properties'][$localColumn] = $this->relationProperty(
			targetSlug: $tables[$this->foreignTableOf(key: $key)]['slug'],
			existingFormat: $existingFormat
		);
	}//end applyOwningSide()

	/**
	 * Add the inverse side of a single-column foreign key on the referenced schema,
	 * flagged `x-openregister-inverse` so a detail page does not list it as a field.
	 *
	 * @param TableForeignKey                     $key    The constraint and its owning table.
	 * @param array<string, array<string, mixed>> $tables The working records, keyed by table name (mutated).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function applyInverseSide(TableForeignKey $key, array &$tables): void {
		$localColumn = $this->localColumnOf(key: $key);
		$inverseName = $key->tableName . '_via_' . $localColumn;
		$tables[$this->foreignTableOf(key: $key)]['properties'][$inverseName] = [
			'type' => 'array',
			'items' => [
				'$ref' => $tables[$key->tableName]['slug'],
				'inversedBy' => $localColumn,
			],
			'objectConfiguration' => ['handling' => 'related-object'],
			// A derived relation, not a field: off the Data card and form (#2181).
			'x-openregister-inverse' => true,
		];
	}//end applyInverseSide()

	/**
	 * The local column of a single-column foreign key.
	 *
	 * @param TableForeignKey $key The constraint and its owning table.
	 *
	 * @return string The column name.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function localColumnOf(TableForeignKey $key): string {
		return array_values($key->constraint->getLocalColumns())[0];
	}//end localColumnOf()

	/**
	 * The short name of the table a foreign key references.
	 *
	 * @param TableForeignKey $key The constraint and its owning table.
	 *
	 * @return string The referenced table name.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function foreignTableOf(TableForeignKey $key): string {
		return $this->shortName(name: $key->constraint->getForeignTableName());
	}//end foreignTableOf()

	/**
	 * The owning side of a foreign key: the raw key, typed as a relation.
	 *
	 * A `format` is carried over only when the column's own type mapping
	 * produced one (e.g. GUID → uuid): external primary keys are commonly
	 * plain integers/strings with no JSON-Schema format, and relation
	 * resolution keys on $ref + handling.
	 *
	 * @param string $targetSlug     The referenced schema's slug.
	 * @param mixed  $existingFormat The column's mapped format, if any.
	 *
	 * @return array<string, mixed> The relation property.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function relationProperty(string $targetSlug, mixed $existingFormat): array {
		$relationProperty = [
			'type' => 'string',
			'$ref' => $targetSlug,
			'objectConfiguration' => ['handling' => 'related-object'],
		];

		if (is_string($existingFormat) === true && $existingFormat !== '') {
			$relationProperty['format'] = $existingFormat;
		}

		return $relationProperty;
	}//end relationProperty()

	/**
	 * List the foreign keys for a table, tolerating platforms/views that error.
	 *
	 * @param AbstractSchemaManager $schemaManager The schema manager.
	 * @param string $tableName The table name.
	 *
	 * @return array<int, TableForeignKey> The foreign-key constraints with their table (possibly empty).
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function foreignKeysFor(AbstractSchemaManager $schemaManager, string $tableName): array {
		try {
			$constraints = array_values($schemaManager->listTableForeignKeys($tableName));
		} catch (Throwable $e) {
			return [];
		}

		return array_map(
			static fn (ForeignKeyConstraint $constraint): TableForeignKey => new TableForeignKey(tableName: $tableName, constraint: $constraint),
			$constraints
		);
	}//end foreignKeysFor()

	/**
	 * Serialise a working record into a Schema definition array.
	 *
	 * @param array<string, mixed> $record The working table record.
	 * @param bool $writable Whether the backing source currently allows writes.
	 *
	 * @return array<string, mixed> The schema definition for the mapper.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function toSchemaDefinition(array $record, bool $writable): array {
		return [
			'title' => $record['title'],
			'slug' => $record['slug'],
			'properties' => $record['properties'],
			'required' => $record['required'],
			'configuration' => [
				'x-openregister-object-source' => [
					'provider' => self::PROVIDER_ID,
					'readOnly' => $this->isReadOnlySchema(record: $record, writable: $writable),
					'config' => $this->objectSourceConfig(record: $record),
				],
			],
		];
	}//end toSchemaDefinition()

	/**
	 * The provider config of a working record: source, table and id column, then the optional keys it carries.
	 *
	 * @param array<string, mixed> $record The working table record.
	 *
	 * @return array<string, mixed> The `config` block of the object-source annotation.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function objectSourceConfig(array $record): array {
		$config = [
			'sourceId' => $record['sourceId'],
			'table' => $record['table'],
			'idColumn' => $record['idColumn'],
		];

		return array_merge($config, $this->optionalSourceConfig(record: $record));
	}//end objectSourceConfig()

	/**
	 * The optional provider config keys of a working record: composite id columns, non-filterable columns, view flag.
	 *
	 * @param array<string, mixed> $record The working table record.
	 *
	 * @return array<string, mixed> The keys the record carries, in that order.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function optionalSourceConfig(array $record): array {
		$config = [];
		if ($record['idColumns'] !== null) {
			$config['idColumns'] = $record['idColumns'];
		}

		if (empty($record['nonFilterable']) === false) {
			$config['nonFilterable'] = $record['nonFilterable'];
		}

		if ($record['isView'] === true) {
			$config['isView'] = true;
		}

		return $config;
	}//end optionalSourceConfig()

	/**
	 * Whether the schema of a working record is read-only.
	 *
	 * Opt-in writes (design D2): tables of a writable source get
	 * `readOnly: false`; views are read-only ALWAYS. The write dispatch
	 * additionally re-verifies the Source's writable flag live, so a stale
	 * annotation can never authorize a write on its own.
	 *
	 * @param array<string, mixed> $record   The working table record.
	 * @param bool                 $writable Whether the backing source currently allows writes.
	 *
	 * @return bool True unless the source is writable and the record is a table.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function isReadOnlySchema(array $record, bool $writable): bool {
		return ($writable === true && $record['isView'] !== true) === false;
	}//end isReadOnlySchema()

	/**
	 * Find or create the register for a source and return it.
	 *
	 * @param array<string, mixed> $definition The register blueprint.
	 * @param string          $sourceId The owning source id.
	 *
	 * @return Register The persisted register.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function upsertRegister(array $definition, string $sourceId): Register {
		$existing = $this->registerMapper->findAll(filters: ['source' => $sourceId]);
		if (empty($existing) === false) {
			return $existing[0];
		}

		return $this->registerMapper->createFromArray(object: $definition);
	}//end upsertRegister()

	/**
	 * Index a register's existing schemas by their bound source table name.
	 *
	 * @param Register $register The register whose schemas to load.
	 *
	 * @return array<string, Schema> Table name → schema.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function existingSchemasByTable(Register $register): array {
		$ids = $register->getSchemas();
		if (empty($ids) === true) {
			return [];
		}

		$byTable = [];
		foreach ($this->schemaMapper->findMultiple(ids: $ids) as $schema) {
			$source = $schema->getObjectSource();
			$table = ($source['config']['table'] ?? null);
			if (is_string($table) === true && $table !== '') {
				$byTable[$table] = $schema;
			}
		}

		return $byTable;
	}//end existingSchemasByTable()

	/**
	 * Resolve the source id used as the register `source` and config `sourceId`.
	 *
	 * @param SourceInterface $source The database source.
	 *
	 * @return string The stable source identifier.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function sourceId(SourceInterface $source): string {
		$uuid = $source->getUuid();
		if ($uuid !== null && $uuid !== '') {
			return (string)$uuid;
		}

		return (string)$source->getId();
	}//end sourceId()

	/**
	 * Reduce a possibly-qualified identifier (`schema.table`) to its short name.
	 *
	 * @param string $name The identifier.
	 *
	 * @return string The unqualified name.
	 *
	 * @spec exclude Private identifier helper; no behavioural contract.
	 */
	private function shortName(string $name): string {
		$pos = strrpos($name, '.');
		if ($pos === false) {
			return $name;
		}

		return substr($name, ($pos + 1));
	}//end shortName()

	/**
	 * Whether a table/view name belongs to a database system catalog.
	 *
	 * DBAL's schema manager can surface engine-internal objects — on
	 * PostgreSQL `listViews()` returns `pg_catalog.*` and
	 * `information_schema.*` views (observed live: `pg_user_mappings`
	 * appears in BOTH namespaces, colliding on one slug); MySQL exposes
	 * `mysql`/`performance_schema`/`sys`, SQLite reserves the `sqlite_`
	 * prefix. None of these are user data — a virtual register must never
	 * contain them.
	 *
	 * @param string $name The (possibly namespace-qualified) object name.
	 *
	 * @return bool True when the object is engine-internal.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function isSystemObject(string $name): bool {
		$lower = strtolower($name);
		$short = strtolower($this->shortName(name: $name));

		foreach (self::SYSTEM_NAMESPACES as $prefix) {
			if (str_starts_with($lower, $prefix) === true) {
				return true;
			}
		}

		// Unqualified engine-internal names: SQLite reserved tables and
		// PostgreSQL catalog objects surfaced without their namespace.
		return str_starts_with($short, 'sqlite_') === true
			|| str_starts_with($short, 'pg_') === true;
	}//end isSystemObject()

	/**
	 * Build a lowercase hyphenated slug from an arbitrary identifier.
	 *
	 * @param string $value The raw value.
	 *
	 * @return string The slug.
	 *
	 * @spec exclude Private slug helper; no behavioural contract.
	 */
	private function slugify(string $value): string {
		$slug = strtolower($value);
		$slug = (string)preg_replace('/[^a-z0-9]+/', '-', $slug);
		return trim($slug, '-');
	}//end slugify()
}//end class
