<?php

/**
 * Tests for the SELECT statements of the database object source.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Dbal\ReadOnlyQueryGuard;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectRef;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectSourceException;
use OCA\OpenRegister\Service\ObjectSource\DbalSelectStatements;
use OCA\OpenRegister\Service\ObjectSource\DbalSourceConfig;
use OCA\OpenRegister\Service\ObjectSource\DbalTarget;
use PHPUnit\Framework\TestCase;

/**
 * Find, list and count statements read the right rows, on in-memory SQLite.
 */
final class DbalSelectStatementsTest extends TestCase {

	/**
	 * The in-memory database.
	 *
	 * @var Connection
	 */
	private Connection $connection;

	/**
	 * Create a table of 1,205 people, every third one in Utrecht.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
		$this->connection->executeStatement('CREATE TABLE people (id INTEGER PRIMARY KEY, name TEXT, city TEXT)');
		for ($i = 1; $i <= 1205; $i++) {
			$city = ($i % 3 === 0) ? 'Utrecht' : 'Amsterdam';
			$this->connection->insert('people', ['id' => $i, 'name' => 'P' . $i, 'city' => $city]);
		}
	}//end setUp()

	/**
	 * A target on the people table, or on a query-backed definition.
	 *
	 * @param array<string, mixed> $config The config block.
	 * @param string|null          $id     The object id, if any.
	 *
	 * @return DbalTarget
	 */
	private function target(array $config = ['table' => 'people', 'idColumn' => 'id'], ?string $id = null): DbalTarget {
		$ref = new DbalObjectRef(register: new Register(), schema: new Schema(), config: $config, id: $id);
		return new DbalTarget(connection: $this->connection, ref: $ref, columns: ['id', 'name', 'city']);
	}//end target()

	/**
	 * The builder under test.
	 *
	 * @return DbalSelectStatements
	 */
	private function selects(): DbalSelectStatements {
		return new DbalSelectStatements(config: new DbalSourceConfig(), queryGuard: new ReadOnlyQueryGuard());
	}//end selects()

	/**
	 * A find reads exactly the addressed row.
	 *
	 * @return void
	 */
	public function testFindReadsTheAddressedRow(): void {
		$rows = $this->selects()->findStatement(target: $this->target(id: '42'))->executeQuery()->fetchAllAssociative();

		$this->assertCount(1, $rows);
		$this->assertSame('P42', $rows[0]['name']);
	}//end testFindReadsTheAddressedRow()

	/**
	 * An absent limit takes the default page, a large one is capped, an explicit unlimited is honoured.
	 *
	 * @return void
	 */
	public function testListPageIsBounded(): void {
		$selects = $this->selects();

		$this->assertCount(200, $selects->listStatement(target: $this->target(), query: [])->executeQuery()->fetchAllAssociative());
		$this->assertCount(1000, $selects->listStatement(target: $this->target(), query: ['limit' => 5000])->executeQuery()->fetchAllAssociative());
		$this->assertCount(1205, $selects->listStatement(target: $this->target(), query: ['limit' => false])->executeQuery()->fetchAllAssociative());
	}//end testListPageIsBounded()

	/**
	 * A list applies its filter, sort and offset.
	 *
	 * @return void
	 */
	public function testListFiltersSortsAndPages(): void {
		$query = ['filters' => ['city' => 'Utrecht'], 'sort' => ['id' => 'desc'], 'limit' => 2, 'offset' => 1];
		$rows  = $this->selects()->listStatement(target: $this->target(), query: $query)->executeQuery()->fetchAllAssociative();

		$this->assertSame(['P1200', 'P1197'], array_column($rows, 'name'));
	}//end testListFiltersSortsAndPages()

	/**
	 * A count applies the list's filter but no page.
	 *
	 * @return void
	 */
	public function testCountAppliesTheFilterOnly(): void {
		$selects = $this->selects();

		$this->assertSame(1205, (int)$selects->countStatement(target: $this->target(), query: ['limit' => 2])->executeQuery()->fetchOne());
		$this->assertSame(401, (int)$selects->countStatement(target: $this->target(), query: ['filters' => ['city' => 'Utrecht']])->executeQuery()->fetchOne());
	}//end testCountAppliesTheFilterOnly()

	/**
	 * A query-backed schema reads from its definition as a derived table.
	 *
	 * @return void
	 */
	public function testQueryBackedSchemaReadsFromItsDefinition(): void {
		$config = ['query' => "SELECT id, name, city FROM people WHERE city = 'Utrecht';", 'idColumn' => 'id'];

		$from = $this->selects()->fromExpression(connection: $this->connection, config: $config);
		$this->assertStringEndsWith(') or_src', $from);

		$count = $this->selects()->countStatement(target: $this->target(config: $config), query: [])->executeQuery()->fetchOne();
		$this->assertSame(401, (int)$count);
	}//end testQueryBackedSchemaReadsFromItsDefinition()

	/**
	 * A query-backed definition that is not a single read is refused (422).
	 *
	 * @return void
	 */
	public function testNonReadDefinitionIsRefused(): void {
		$config = ['query' => 'DELETE FROM people'];

		try {
			$this->selects()->fromExpression(connection: $this->connection, config: $config);
			$this->fail('A write definition was accepted.');
		} catch (DbalObjectSourceException $e) {
			$this->assertSame(422, $e->getStatusCode());
		}

		$this->assertSame(1205, (int)$this->connection->fetchOne('SELECT COUNT(*) FROM people'));
	}//end testNonReadDefinitionIsRefused()
}//end class
