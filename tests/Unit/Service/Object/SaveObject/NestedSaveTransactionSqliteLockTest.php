<?php

/**
 * How a save transaction takes SQLite's write lock (ConductionNL/openregister#18966).
 *
 * Two saves on SQLite that each read before they write could both hold the
 * shared lock, and the second to write then failed at once with "database is
 * locked". The outermost save transaction now takes the write lock as it
 * opens. These tests pin that it does so on SQLite only, once per outermost
 * transaction, and that against a real SQLite file a second connection can no
 * longer write while the save runs.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\SaveObject\NestedSaveTransaction;
use OCP\IDBConnection;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class NestedSaveTransactionSqliteLockTest extends TestCase {

	/**
	 * What the fake connection was asked to do, in order.
	 *
	 * @var list<string>
	 */
	private array $log = [];

	/**
	 * Transactions the fake connection holds open.
	 *
	 * @var integer
	 */
	private int $open = 0;

	/**
	 * The SQLite file of the real-database test.
	 *
	 * @var string
	 */
	private string $file = '';

	protected function tearDown(): void {
		if ($this->file !== '' && file_exists($this->file) === true) {
			unlink($this->file);
		}
	}//end tearDown()

	/**
	 * A connection on the given platform that logs begin, commit and statements.
	 *
	 * @param string $platform One of the IDBConnection::PLATFORM_* values.
	 *
	 * @return IDBConnection
	 */
	private function connection(string $platform): IDBConnection {
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getDatabaseProvider')->willReturn($platform);
		$db->method('inTransaction')->willReturnCallback(fn (): bool => $this->open > 0);
		$db->method('beginTransaction')->willReturnCallback(function (): void {
			$this->log[] = 'begin';
			$this->open++;
		});
		$db->method('commit')->willReturnCallback(function (): void {
			$this->log[] = 'commit';
			$this->open--;
		});
		$db->method('executeStatement')->willReturnCallback(function (string $sql): int {
			$this->log[] = $sql;
			return 0;
		});

		return $db;
	}//end connection()

	public function testOnSqliteTheOutermostTransactionTakesTheWriteLockOnceAsItOpens(): void {
		$transaction = new NestedSaveTransaction(db: $this->connection(platform: IDBConnection::PLATFORM_SQLITE));

		$transaction->run(opens: true, heal: function (): void {
			$this->log[] = 'heal';
		}, save: function () use ($transaction): string {
			$this->log[] = 'save';
			return $transaction->run(opens: true, heal: static function (): void {
			}, save: static fn (): string => 'child');
		});

		$this->assertSame(
			expected: ['heal', 'begin', 'DELETE FROM *PREFIX*appconfig WHERE 1 = 0', 'save', 'begin', 'commit', 'commit'],
			actual: $this->log
		);
	}//end testOnSqliteTheOutermostTransactionTakesTheWriteLockOnceAsItOpens()

	public function testOtherDatabasesTakeNoLockUpFront(): void {
		foreach ([IDBConnection::PLATFORM_MYSQL, IDBConnection::PLATFORM_POSTGRES] as $platform) {
			$this->log  = [];
			$transaction = new NestedSaveTransaction(db: $this->connection(platform: $platform));

			$transaction->run(opens: true, heal: static function (): void {
			}, save: static fn (): string => 'parent');

			$this->assertSame(expected: ['begin', 'commit'], actual: $this->log, message: $platform);
		}
	}//end testOtherDatabasesTakeNoLockUpFront()

	public function testASaveInsideACallersSqliteTransactionLeavesTheLockToTheCaller(): void {
		$db = $this->connection(platform: IDBConnection::PLATFORM_SQLITE);
		$db->beginTransaction();
		$this->log = [];

		(new NestedSaveTransaction(db: $db))->run(opens: true, heal: static function (): void {
		}, save: static fn (): string => 'parent');

		$this->assertSame(expected: ['begin', 'commit'], actual: $this->log);
	}//end testASaveInsideACallersSqliteTransactionLeavesTheLockToTheCaller()

	/**
	 * When the lock cannot be taken, the transaction just opened is rolled back and the save never runs.
	 *
	 * @return void
	 */
	public function testALockThatTimesOutRollsTheTransactionBack(): void {
		$db = $this->connection(platform: IDBConnection::PLATFORM_SQLITE);
		$db->method('executeStatement')->willThrowException(new RuntimeException(message: 'database is locked'));
		$db->method('rollBack')->willReturnCallback(function (): void {
			$this->log[] = 'rollBack';
			$this->open--;
		});

		$saved = false;
		try {
			(new NestedSaveTransaction(db: $db))->run(opens: true, heal: static function (): void {
			}, save: static function () use (&$saved): string {
				$saved = true;
				return 'parent';
			});
			$this->fail(message: 'The lock failure must reach the caller.');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'database is locked', actual: $e->getMessage());
		}

		$this->assertFalse(condition: $saved);
		$this->assertSame(expected: ['begin', 'DELETE FROM *PREFIX*appconfig WHERE 1 = 0', 'rollBack'], actual: $this->log);
		$this->assertSame(expected: 0, actual: $this->open);
	}//end testALockThatTimesOutRollsTheTransactionBack()

	public function testOnARealSqliteFileNoOtherConnectionWritesWhileTheSaveRuns(): void {
		if (extension_loaded('pdo_sqlite') === false) {
			$this->markTestSkipped(message: 'pdo_sqlite is not installed');
		}

		$this->file = tempnam(sys_get_temp_dir(), 'or-lock-');
		$own        = new PDO('sqlite:' . $this->file);
		$own->exec('CREATE TABLE oc_appconfig (configkey TEXT)');
		$own->exec('CREATE TABLE oc_objects (name TEXT)');
		$own->exec("INSERT INTO oc_objects VALUES ('one')");
		$other = new PDO('sqlite:' . $this->file);
		$other->setAttribute(PDO::ATTR_TIMEOUT, 0);
		$other->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->method('getDatabaseProvider')->willReturn(IDBConnection::PLATFORM_SQLITE);
		$db->method('inTransaction')->willReturnCallback(static fn (): bool => $own->inTransaction());
		$db->method('beginTransaction')->willReturnCallback(static fn (): bool => $own->beginTransaction());
		$db->method('commit')->willReturnCallback(static fn (): bool => $own->commit());
		$db->method('rollBack')->willReturnCallback(static fn (): bool => $own->rollBack());
		$db->method('executeStatement')->willReturnCallback(
			static fn (string $sql): int => (int)$own->exec(str_replace('*PREFIX*', 'oc_', $sql))
		);

		$refused = '';
		(new NestedSaveTransaction(db: $db))->run(opens: true, heal: static function (): void {
		}, save: static function () use ($other, &$refused): string {
			// Before the fix the save held no lock yet, so this write went through.
			try {
				$other->exec("UPDATE oc_objects SET name = 'other'");
			} catch (PDOException $e) {
				$refused = $e->getMessage();
			}

			return 'saved';
		});

		$this->assertStringContainsString(needle: 'database is locked', haystack: $refused);
		$this->assertSame(expected: 'one', actual: $own->query('SELECT name FROM oc_objects')->fetchColumn());
	}//end testOnARealSqliteFileNoOtherConnectionWritesWhileTheSaveRuns()
}//end class
