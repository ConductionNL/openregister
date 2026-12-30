<?php

/**
 * The repair store hands a repair step the database and app config it was built with, and nothing can swap them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair\Support;

use Error;
use OCA\OpenRegister\Repair\Support\RepairStore;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Repair\Support\RepairStore::class)]
final class RepairStoreTest extends TestCase {

	/**
	 * The store carries exactly the database and config it was given.
	 *
	 * @return void
	 */
	public function testTheStoreCarriesTheGivenDatabaseAndConfig(): void {
		$db     = $this->createMock(IDBConnection::class);
		$config = $this->createMock(IAppConfig::class);

		$store = new RepairStore(db: $db, config: $config);

		self::assertSame($db, $store->db);
		self::assertSame($config, $store->config);
	}//end testTheStoreCarriesTheGivenDatabaseAndConfig()

	/**
	 * A repair step cannot repoint the connection it was handed.
	 *
	 * @return void
	 */
	public function testTheDatabaseCannotBeRepointed(): void {
		$db    = $this->createMock(IDBConnection::class);
		$store = new RepairStore(db: $db, config: $this->createMock(IAppConfig::class));

		try {
			$store->db = $this->createMock(IDBConnection::class);
			self::fail('A repair step must not be able to swap the connection it was handed.');
		} catch (Error $e) {
			self::assertStringContainsString('readonly', $e->getMessage());
		}

		self::assertSame($db, $store->db);
	}//end testTheDatabaseCannotBeRepointed()
}//end class
