<?php

/**
 * TargetedSchemaChange: hand a migration step a schema of the tables it names, and apply what it changed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-migration-step-reads-only-the-tables-it-changes
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\StringType;
use Doctrine\DBAL\Types\Type;
use OC\DB\Connection;
use OC\DB\ConnectionAdapter;
use OC\DB\SchemaWrapper;
use OCP\DB\ISchemaWrapper;

/**
 * One migration step's change to the database, worked out from the tables the step touched.
 *
 * Does for those tables what Nextcloud's `MigrationService` and `Migrator` do
 * for the whole database: compare the tables as they were with the tables as
 * the step left them, and run the statements that make the difference. The
 * step works on Nextcloud's own schema wrapper, so it sees the interface it
 * always saw.
 *
 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-migration-step-reads-only-the-tables-it-changes
 */
final class TargetedSchemaChange {

	/**
	 * The schema of the tables the step names.
	 *
	 * @var TargetedSchema
	 */
	private readonly TargetedSchema $schema;

	/**
	 * Nextcloud's wrapper around that schema: what the step is handed.
	 *
	 * @var SchemaWrapper
	 */
	private readonly SchemaWrapper $wrapper;

	/**
	 * Nextcloud's database connection the change reads and writes through.
	 *
	 * @var Connection
	 */
	private readonly Connection $connection;

	/**
	 * Constructor.
	 *
	 * Anything other than Nextcloud's own connection or its adapter is refused with a TypeError.
	 *
	 * @param object $connection Nextcloud's database connection, or the adapter around it that a
	 *                           repair step is injected with as its database connection.
	 */
	public function __construct(object $connection) {
		$this->connection = $this->serverConnection(connection: $connection);
		$this->schema = new TargetedSchema(manager: $this->connection->createSchemaManager());
		$this->wrapper = new SchemaWrapper($this->connection, $this->schema);
	}//end __construct()

	/**
	 * Nextcloud's own connection: the one given, or the one behind its adapter.
	 *
	 * @param object $connection The connection the caller holds.
	 *
	 * @return Connection
	 */
	private function serverConnection(object $connection): Connection {
		if ($connection instanceof ConnectionAdapter) {
			return $connection->getInner();
		}

		// Anything that is not Nextcloud's own connection is refused here by the return type (a TypeError).
		return $connection;
	}//end serverConnection()

	/**
	 * The schema wrapper to hand the step.
	 *
	 * @return ISchemaWrapper
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-migration-step-reads-only-the-tables-it-changes
	 */
	public function wrapper(): ISchemaWrapper {
		return $this->wrapper;
	}//end wrapper()

	/**
	 * Bring the database to what the step left in the wrapper.
	 *
	 * Where the database has transactional DDL (PostgreSQL, SQLite) a step that
	 * fails halfway is undone as a whole and its transaction is closed, so the
	 * rest of the process keeps a connection it can use.
	 *
	 * @return void
	 *
	 * @throws \Throwable When a statement fails.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-migration-step-reads-only-the-tables-it-changes
	 */
	public function apply(): void {
		$statements = $this->statements();

		// MySQL and MariaDB commit on every DDL statement, so a transaction around them is one in name only.
		if ($this->connection->getDatabasePlatform() instanceof MySQLPlatform) {
			$this->run(statements: $statements);
			$this->wrapper->performDropTableCalls();
			return;
		}

		$this->runInTransaction(statements: $statements);
		$this->wrapper->performDropTableCalls();
	}//end apply()

	/**
	 * Run the statements in one transaction, rolled back as a whole when one fails.
	 *
	 * @param list<string> $statements The statements.
	 *
	 * @return void
	 *
	 * @throws \Throwable When a statement fails, after the transaction is rolled back.
	 */
	private function runInTransaction(array $statements): void {
		$this->connection->beginTransaction();
		try {
			$this->run(statements: $statements);
			$this->connection->commit();
		} catch (\Throwable $refused) {
			$this->rollBack();
			throw $refused;
		}
	}//end runInTransaction()

	/**
	 * Run the statements in order.
	 *
	 * @param list<string> $statements The statements.
	 *
	 * @return void
	 */
	private function run(array $statements): void {
		foreach ($statements as $statement) {
			$this->connection->executeStatement($statement);
		}
	}//end run()

	/**
	 * Close the transaction of a refused step.
	 *
	 * @return void
	 */
	private function rollBack(): void {
		try {
			$this->connection->rollBack();
		} catch (\Throwable $e) {
			// The refusal of the statement is what the caller is told; a connection that cannot roll back adds nothing to it.
			unset($e);
		}
	}//end rollBack()

	/**
	 * The statements that turn the tables as they were into the tables as the step left them.
	 *
	 * Without the drop of a table the step dropped: that goes through the wrapper, as Nextcloud does it.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-migration-step-reads-only-the-tables-it-changes
	 */
	public function statements(): array {
		$manager = $this->connection->createSchemaManager();
		$platform = $this->connection->getDatabasePlatform();
		$after = new Schema(tables: $this->schema->touched(), schemaConfig: $manager->createSchemaConfig());
		$this->asNextcloudStores(schema: $after, withComments: ($platform instanceof SqlitePlatform) === false);

		$before = $this->schema->before();
		foreach ($before->getTables() as $table) {
			if ($after->hasTable($table->getName()) === false) {
				$before->dropTable($table->getName());
			}
		}

		return array_values($platform->getAlterSchemaSQL($manager->createComparator()->compareSchemas($before, $after)));
	}//end statements()

	/**
	 * Adjust the step's columns the way Nextcloud's migrators do before they compare.
	 *
	 * A string column longer than 4000 becomes text, on every database alike
	 * (Migrator). A column comment is dropped where the database has none to
	 * store, which is SQLite (SQLiteMigrator): kept, it would differ from the
	 * table read back on every later step.
	 *
	 * @param Schema $schema       The tables the step left.
	 * @param bool   $withComments Whether the database stores column comments.
	 *
	 * @return void
	 */
	private function asNextcloudStores(Schema $schema, bool $withComments): void {
		foreach ($schema->getTables() as $table) {
			foreach ($table->getColumns() as $column) {
				$this->asNextcloudStoresColumn(column: $column, withComments: $withComments);
			}
		}
	}//end asNextcloudStores()

	/**
	 * Adjust one column the way Nextcloud's migrators do: a long string becomes text,
	 * and its comment goes where the database stores none.
	 *
	 * No native type hint on $column: phpmd counts it as one more class this
	 * class depends on, which would put it over the coupling limit.
	 *
	 * @param Column $column       The column the step left.
	 * @param bool   $withComments Whether the database stores column comments.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Doctrine's type registry has no other entry
	 */
	private function asNextcloudStoresColumn($column, bool $withComments): void {
		if ($column->getType() instanceof StringType && $column->getLength() > 4000) {
			$column->setType(Type::getType('text'));
			$column->setLength(null);
		}

		if ($withComments === false && $column->getComment() !== null) {
			$column->setComment(null);
		}
	}//end asNextcloudStoresColumn()
}//end class
