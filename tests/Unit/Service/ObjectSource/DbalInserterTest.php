<?php

/**
 * Tests for the INSERT path of the database object source.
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
use OCA\OpenRegister\Service\ObjectSource\DbalInserter;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectRef;
use OCA\OpenRegister\Service\ObjectSource\DbalSourceConfig;
use OCA\OpenRegister\Service\ObjectSource\DbalTarget;
use OCA\OpenRegister\Service\ObjectSource\DbalWriteException;
use PHPUnit\Framework\TestCase;

/**
 * Each key shape answers the id of the row it inserted, on in-memory SQLite.
 */
final class DbalInserterTest extends TestCase {

	/**
	 * The in-memory database.
	 *
	 * @var Connection
	 */
	private Connection $connection;

	/**
	 * Create the tables.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
		$this->connection->executeStatement('CREATE TABLE people (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)');
		$this->connection->executeStatement('CREATE TABLE pairs (a TEXT, b TEXT, name TEXT, PRIMARY KEY (a, b))');
		$this->connection->executeStatement('CREATE TABLE notes (name TEXT)');
	}//end setUp()

	/**
	 * A target on a table with the given config.
	 *
	 * @param array<string, mixed> $config The config block.
	 *
	 * @return DbalTarget
	 */
	private function target(array $config): DbalTarget {
		$ref = new DbalObjectRef(register: new Register(), schema: new Schema(), config: $config);
		return new DbalTarget(connection: $this->connection, ref: $ref, columns: ['id', 'a', 'b', 'name']);
	}//end target()

	/**
	 * The inserter under test.
	 *
	 * @return DbalInserter
	 */
	private function inserter(): DbalInserter {
		return new DbalInserter(config: new DbalSourceConfig());
	}//end inserter()

	/**
	 * A generated key is read back; a supplied key wins.
	 *
	 * @return void
	 */
	public function testGeneratedKeyIsReadBackAndSuppliedKeyWins(): void {
		$target = $this->target(config: ['table' => 'people', 'idColumn' => 'id']);
		$first  = $this->inserter()->executeInsert(target: $target, values: ['name' => 'A']);
		$this->assertSame('1', $first);
		$this->assertSame('40', $this->inserter()->executeInsert(target: $target, values: ['id' => 40, 'name' => 'B']));
		$this->assertSame('B', $this->connection->fetchOne('SELECT name FROM people WHERE id = 40'));
	}//end testGeneratedKeyIsReadBackAndSuppliedKeyWins()

	/**
	 * A composite key is joined from the payload, and must be complete.
	 *
	 * @return void
	 */
	public function testCompositeKey(): void {
		$target = $this->target(config: ['table' => 'pairs', 'idColumns' => ['a', 'b']]);
		$this->assertSame('x::y', $this->inserter()->executeInsert(target: $target, values: ['a' => 'x', 'b' => 'y', 'name' => 'N']));

		try {
			$this->inserter()->executeInsert(target: $target, values: ['a' => 'x']);
			$this->fail('A composite insert without every key column was accepted.');
		} catch (DbalWriteException $e) {
			$this->assertSame(400, $e->getStatusCode());
		}
	}//end testCompositeKey()

	/**
	 * A table without a key inserts the row and answers no id.
	 *
	 * @return void
	 */
	public function testTableWithoutKeyAnswersNoId(): void {
		$target = $this->target(config: ['table' => 'notes']);
		$this->assertNull($this->inserter()->executeInsert(target: $target, values: ['name' => 'N']));
		$this->assertSame(1, (int)$this->connection->fetchOne('SELECT COUNT(*) FROM notes'));
	}//end testTableWithoutKeyAnswersNoId()
}//end class
