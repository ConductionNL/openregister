<?php

/**
 * Unit tests for TargetedSchemaChange.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Migration\TargetedSchemaChange;
use OCP\DB\Types;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use stdClass;
use TypeError;

/**
 * TargetedSchemaChange applies only the tables a migration step touched, on Nextcloud's own connection.
 *
 * The tests that change tables run on the database of a bootstrapped Nextcloud, on a table
 * of their own that is dropped again afterwards; outside one they are skipped.
 */
class TargetedSchemaChangeTest extends TestCase {

	/**
	 * The table these tests create, without the instance's table prefix.
	 *
	 * @var string
	 */
	private string $table = '';

	/**
	 * The live connection, when a Nextcloud is bootstrapped.
	 *
	 * @var IDBConnection|null
	 */
	private ?IDBConnection $db = null;

	/**
	 * Name a fresh table for this test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->table = 'or_tsc_' . bin2hex(random_bytes(4));
	}//end setUp()

	/**
	 * Drop the test's table if a test left it behind.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->db !== null && $this->db->tableExists($this->table) === true) {
			$this->db->dropTable($this->table);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * The real connection, or skip outside a bootstrapped Nextcloud.
	 *
	 * @return IDBConnection
	 */
	private function connection(): IDBConnection {
		$connection = null;
		if (class_exists(\OC::class) === true && isset(\OC::$server) === true) {
			// phpcs:ignore CustomSniffs.Nextcloud.NoServiceLocator.GlobalContainerLookup -- a live test reads the connection the app runs on.
			$connection = \OC::$server->get(IDBConnection::class);
		}

		if (($connection instanceof IDBConnection) === false) {
			$this->markTestSkipped('TargetedSchemaChangeTest needs a bootstrapped Nextcloud (real IDBConnection).');
		}

		$this->db = $connection;
		return $connection;
	}//end connection()

	/**
	 * Create the test's table through a change and apply it.
	 *
	 * @param IDBConnection $db The live connection.
	 *
	 * @return void
	 */
	private function createTestTable(IDBConnection $db): void {
		$change = new TargetedSchemaChange($db);
		$table  = $change->wrapper()->createTable($this->table);
		$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true]);
		$table->addColumn('body', Types::STRING, ['length' => 5000, 'notnull' => false]);
		$table->setPrimaryKey(['id']);
		$change->apply();
	}//end createTestTable()

	/**
	 * A connection that is not Nextcloud's own is refused.
	 *
	 * @return void
	 */
	public function testAConnectionThatIsNotNextcloudsIsRefused(): void {
		$this->expectException(TypeError::class);
		new TargetedSchemaChange(new stdClass());
	}//end testAConnectionThatIsNotNextcloudsIsRefused()

	/**
	 * A step that touches no table yields no statement at all, so it never alters a table it did not name.
	 *
	 * @return void
	 */
	public function testAStepThatTouchesNothingYieldsNoStatements(): void {
		$change = new TargetedSchemaChange($this->connection());

		$this->assertSame([], $change->statements());
	}//end testAStepThatTouchesNothingYieldsNoStatements()

	/**
	 * A table created through the wrapper exists after apply(), and its over-long string is stored as text.
	 *
	 * On SQLite the platform stores such a string as text anyway, so there this checks the created table;
	 * on MySQL and PostgreSQL it also checks the conversion over 4,000 characters.
	 *
	 * @return void
	 */
	public function testACreatedTableExistsAndAnOverLongStringBecomesText(): void {
		$db = $this->connection();
		$this->assertFalse($db->tableExists($this->table));

		$this->createTestTable($db);

		$this->assertTrue($db->tableExists($this->table));
		$reread = (new TargetedSchemaChange($db))->wrapper()->getTable($this->table);
		$this->assertSame('text', $reread->getColumn('body')->getType()->value);
	}//end testACreatedTableExistsAndAnOverLongStringBecomesText()

	/**
	 * Reading a table without changing it yields no statements.
	 *
	 * @return void
	 */
	public function testReadingATableWithoutChangingItYieldsNoStatements(): void {
		$db = $this->connection();
		$this->createTestTable($db);

		$change = new TargetedSchemaChange($db);
		$change->wrapper()->getTable($this->table);

		$this->assertSame([], $change->statements());
	}//end testReadingATableWithoutChangingItYieldsNoStatements()

	/**
	 * A column added through the wrapper is there after apply(), and the rows already in the table stay.
	 *
	 * @return void
	 */
	public function testAnAddedColumnKeepsTheRows(): void {
		$db = $this->connection();
		$this->createTestTable($db);
		$qb = $db->getQueryBuilder();
		$qb->insert($this->table)->values(['body' => $qb->createNamedParameter('kept')])->executeStatement();

		$change = new TargetedSchemaChange($db);
		$change->wrapper()->getTable($this->table)->addColumn('note', Types::STRING, ['length' => 64, 'notnull' => false]);
		$this->assertNotSame([], $change->statements());
		$change->apply();

		$this->assertTrue((new TargetedSchemaChange($db))->wrapper()->getTable($this->table)->hasColumn('note'));
		$rows = $db->getQueryBuilder()->select('body')->from($this->table)->executeQuery()->fetchAll();
		$this->assertSame('kept', $rows[0]['body'] ?? null);
	}//end testAnAddedColumnKeepsTheRows()

	/**
	 * A table dropped through the wrapper is gone after apply().
	 *
	 * @return void
	 */
	public function testADroppedTableIsGone(): void {
		$db = $this->connection();
		$this->createTestTable($db);

		$change = new TargetedSchemaChange($db);
		$change->wrapper()->dropTable($this->table);
		$change->apply();

		$this->assertFalse($db->tableExists($this->table));
	}//end testADroppedTableIsGone()
}//end class
