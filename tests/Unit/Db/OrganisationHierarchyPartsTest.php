<?php

/**
 * Unit tests for OrganisationHierarchy and its pair bundles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\OrganisationHierarchy;
use OCA\OpenRegister\Db\OrganisationHierarchyDatabase;
use OCA\OpenRegister\Db\OrganisationHierarchyLookups;
use OCA\OpenRegister\Db\OrganisationHierarchyReading;
use OCA\OpenRegister\Db\OrganisationHierarchyStorage;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\OrganisationReadCache;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Every service is reachable on the bundle under its own name through the pair bundles.
 */
#[CoversClass(\OCA\OpenRegister\Db\OrganisationHierarchy::class)]
#[CoversClass(\OCA\OpenRegister\Db\OrganisationHierarchyDatabase::class)]
#[CoversClass(\OCA\OpenRegister\Db\OrganisationHierarchyLookups::class)]
#[CoversClass(\OCA\OpenRegister\Db\OrganisationHierarchyReading::class)]
#[CoversClass(\OCA\OpenRegister\Db\OrganisationHierarchyStorage::class)]
class OrganisationHierarchyPartsTest extends TestCase {

	/**
	 * Each service given to a pair is reachable on the bundle under its own name.
	 *
	 * @return void
	 */
	public function testEveryServiceIsReachableUnderItsName(): void {
		$db = $this->double(IDBConnection::class);
		$config = $this->double(IConfig::class);
		$table = 'table';
		$logger = $this->double(LoggerInterface::class);
		$mapper = $this->double(OrganisationMapperInterface::class);
		$reads = $this->double(OrganisationReadCache::class);

		$storage = new OrganisationHierarchyStorage(
			database: new OrganisationHierarchyDatabase(
				db: $db,
				config: $config
			),
			table: $table
		);
		$reading = new OrganisationHierarchyReading(
			logger: $logger,
			lookups: new OrganisationHierarchyLookups(
				mapper: $mapper,
				reads: $reads
			)
		);

		$this->assertInstanceOf(OrganisationHierarchy::class, new OrganisationHierarchy($storage, $reading));

		$this->assertSame($db, $storage->database->db);
		$this->assertSame($config, $storage->database->config);
		$this->assertSame($table, $storage->table);
		$this->assertSame($logger, $reading->logger);
		$this->assertSame($mapper, $reading->lookups->mapper);
		$this->assertSame($reads, $reading->lookups->reads);
	}//end testEveryServiceIsReachableUnderItsName()

	/**
	 * A test double of a class or interface; a final class is instantiated without its constructor.
	 *
	 * @param class-string $class The class or interface.
	 *
	 * @return object
	 */
	private function double(string $class): object {
		$reflection = new \ReflectionClass($class);
		if ($reflection->isFinal() === true && $reflection->isInterface() === false) {
			return $reflection->newInstanceWithoutConstructor();
		}

		return $this->createMock($class);
	}//end double()
}//end class
