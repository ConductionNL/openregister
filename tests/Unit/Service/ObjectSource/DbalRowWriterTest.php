<?php

/**
 * Tests for the UPDATE and DELETE statements of the database object source.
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
use OCA\OpenRegister\Service\ObjectSource\DbalObjectRef;
use OCA\OpenRegister\Service\ObjectSource\DbalRowWriter;
use OCA\OpenRegister\Service\ObjectSource\DbalSourceConfig;
use OCA\OpenRegister\Service\ObjectSource\DbalTarget;
use OCA\OpenRegister\Service\ObjectSource\DbalWriteException;
use OCA\OpenRegister\Service\ObjectSource\DbalWritePayload;
use PHPUnit\Framework\TestCase;

/**
 * Updates and deletes touch only the addressed row, on in-memory SQLite.
 */
final class DbalRowWriterTest extends TestCase {

	/**
	 * The in-memory database.
	 *
	 * @var Connection
	 */
	private Connection $connection;

	/**
	 * Create and fill the tables.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
		$this->connection->executeStatement('CREATE TABLE people (id INTEGER PRIMARY KEY, name TEXT UNIQUE)');
		$this->connection->executeStatement("INSERT INTO people (id, name) VALUES (1, 'A'), (2, 'B')");
		$this->connection->executeStatement('CREATE TABLE pairs (a TEXT, b TEXT, name TEXT, PRIMARY KEY (a, b))');
		$this->connection->executeStatement("INSERT INTO pairs (a, b, name) VALUES ('x', 'y', 'P'), ('x', 'z', 'Q')");
	}//end setUp()

	/**
	 * A target on a table with the given config and object id.
	 *
	 * @param array<string, mixed> $config The config block.
	 * @param string               $id     The object id.
	 *
	 * @return DbalTarget
	 */
	private function target(array $config, string $id): DbalTarget {
		$ref = new DbalObjectRef(register: new Register(), schema: new Schema(), config: $config, id: $id);
		return new DbalTarget(connection: $this->connection, ref: $ref, columns: ['id', 'a', 'b', 'name']);
	}//end target()

	/**
	 * The writer under test.
	 *
	 * @return DbalRowWriter
	 */
	private function writer(): DbalRowWriter {
		return new DbalRowWriter(config: new DbalSourceConfig(), payload: new DbalWritePayload());
	}//end writer()

	/**
	 * Assert that a write is refused with a write error carrying the given HTTP status.
	 *
	 * @param int      $status The expected status.
	 * @param callable $write  The write to run.
	 *
	 * @return void
	 */
	private function assertRefusedWith(int $status, callable $write): void {
		try {
			$write();
		} catch (DbalWriteException $e) {
			$this->assertSame($status, $e->getStatusCode());
			return;
		}

		$this->fail('The write was not refused.');
	}//end assertRefusedWith()

	/**
	 * The key column is dropped from the update values.
	 *
	 * @return void
	 */
	public function testUpdateValuesDropKeyColumns(): void {
		$target = $this->target(config: ['table' => 'pairs', 'idColumns' => ['a', 'b']], id: 'x::y');
		$values = $this->writer()->updateValues(data: ['a' => 'q', 'b' => 'r', 'name' => 'N'], target: $target);
		$this->assertSame(['name' => 'N'], $values);
	}//end testUpdateValuesDropKeyColumns()

	/**
	 * An update with only key columns has nothing to write.
	 *
	 * @return void
	 */
	public function testUpdateValuesRefuseKeyOnlyPayload(): void {
		$target = $this->target(config: ['table' => 'people', 'idColumn' => 'id'], id: '1');
		$this->assertRefusedWith(status: 400, write: fn () => $this->writer()->updateValues(data: ['id' => 5], target: $target));
	}//end testUpdateValuesRefuseKeyOnlyPayload()

	/**
	 * An update changes only the addressed row; a missing row affects nothing.
	 *
	 * @return void
	 */
	public function testUpdateTouchesOnlyAddressedRow(): void {
		$writer = $this->writer();
		$config = ['table' => 'people', 'idColumn' => 'id'];

		$this->assertSame(1, $writer->executeUpdate(target: $this->target(config: $config, id: '2'), values: ['name' => 'C']));
		$this->assertSame('C', $this->connection->fetchOne('SELECT name FROM people WHERE id = 2'));
		$this->assertSame('A', $this->connection->fetchOne('SELECT name FROM people WHERE id = 1'));

		$this->assertSame(0, $writer->executeUpdate(target: $this->target(config: $config, id: '9'), values: ['name' => 'D']));
	}//end testUpdateTouchesOnlyAddressedRow()

	/**
	 * A composite id addresses one row through every key part.
	 *
	 * @return void
	 */
	public function testCompositeKeyUpdateAndDelete(): void {
		$writer = $this->writer();
		$config = ['table' => 'pairs', 'idColumns' => ['a', 'b']];

		$this->assertSame(1, $writer->executeUpdate(target: $this->target(config: $config, id: 'x::z'), values: ['name' => 'R']));
		$this->assertSame('P', $this->connection->fetchOne("SELECT name FROM pairs WHERE b = 'y'"));
		$this->assertSame('R', $this->connection->fetchOne("SELECT name FROM pairs WHERE b = 'z'"));

		$this->assertSame(1, $writer->executeDelete(target: $this->target(config: $config, id: 'x::y')));
		$this->assertSame(1, (int)$this->connection->fetchOne('SELECT COUNT(*) FROM pairs'));
	}//end testCompositeKeyUpdateAndDelete()

	/**
	 * A composite id of the wrong shape is refused before any SQL runs.
	 *
	 * @return void
	 */
	public function testMalformedCompositeIdIsRefused(): void {
		$target = $this->target(config: ['table' => 'pairs', 'idColumns' => ['a', 'b']], id: 'only-one-part');
		$this->assertRefusedWith(status: 400, write: fn () => $this->writer()->executeDelete(target: $target));
	}//end testMalformedCompositeIdIsRefused()

	/**
	 * A delete removes only the addressed row; a missing row affects nothing.
	 *
	 * @return void
	 */
	public function testDeleteTouchesOnlyAddressedRow(): void {
		$writer = $this->writer();
		$config = ['table' => 'people', 'idColumn' => 'id'];

		$this->assertSame(1, $writer->executeDelete(target: $this->target(config: $config, id: '1')));
		$this->assertSame(0, $writer->executeDelete(target: $this->target(config: $config, id: '1')));
		$this->assertSame(['2'], array_map('strval', $this->connection->fetchFirstColumn('SELECT id FROM people')));
	}//end testDeleteTouchesOnlyAddressedRow()

	/**
	 * A constraint violation surfaces as a sanitized write error, not a driver exception.
	 *
	 * @return void
	 */
	public function testConstraintViolationIsTranslated(): void {
		$target = $this->target(config: ['table' => 'people', 'idColumn' => 'id'], id: '2');
		$this->assertRefusedWith(status: 409, write: fn () => $this->writer()->executeUpdate(target: $target, values: ['name' => 'A']));
		$this->assertSame('B', $this->connection->fetchOne('SELECT name FROM people WHERE id = 2'));
	}//end testConstraintViolationIsTranslated()
}//end class
