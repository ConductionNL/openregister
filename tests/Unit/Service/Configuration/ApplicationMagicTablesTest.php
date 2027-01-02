<?php

/**
 * Unit tests for ApplicationMagicTables.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTableLifecycleInterface;
use OCA\OpenRegister\Service\Configuration\ApplicationMagicTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;

/**
 * Each imported schema gets its magic table; a failed one is logged and the rest still run.
 */
#[CoversClass(ApplicationMagicTables::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class ApplicationMagicTablesTest extends TestCase {

	/**
	 * A schema with an id and a slug.
	 *
	 * @param int    $id   The schema id.
	 * @param string $slug The schema slug.
	 *
	 * @return Schema
	 */
	private static function schema(int $id, string $slug): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);

		return $schema;
	}//end schema()

	/**
	 * The application register.
	 *
	 * @return Register
	 */
	private static function register(): Register {
		$register = new Register();
		$register->setId(7);

		return $register;
	}//end register()

	/**
	 * Every Schema gets its table, in order; an entry that is no Schema is skipped.
	 *
	 * @return void
	 */
	public function testEverySchemaGetsItsTable(): void {
		$calls  = [];
		$mapper = $this->createMock(type: ObjectTableLifecycleInterface::class);
		$mapper->method('ensureTableForRegisterSchema')->willReturnCallback(
			static function (Register $register, Schema $schema) use (&$calls): bool {
				$calls[] = [$register->getId(), $schema->getId()];
				return true;
			}
		);
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$schemas = [self::schema(id: 11, slug: 'call_log'), new stdClass(), self::schema(id: 12, slug: 'job_log')];
		(new ApplicationMagicTables(logger: $logger, magicMapper: $mapper))->ensure(register: self::register(), schemas: $schemas);

		$this->assertSame(expected: [[7, 11], [7, 12]], actual: $calls);
	}//end testEverySchemaGetsItsTable()

	/**
	 * A table that cannot be created is logged with its schema and register, and the next schema still gets its table.
	 *
	 * @return void
	 */
	public function testAFailedTableIsLoggedAndTheRestRun(): void {
		$calls  = [];
		$mapper = $this->createMock(type: ObjectTableLifecycleInterface::class);
		$mapper->method('ensureTableForRegisterSchema')->willReturnCallback(
			static function (Register $register, Schema $schema) use (&$calls): bool {
				$calls[] = $schema->getId();
				if ($schema->getId() === 11) {
					throw new RuntimeException('relation exists');
				}

				return true;
			}
		);
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'Failed to pre-create magic mapper table'),
			$this->callback(
				callback: static fn (array $context): bool => $context['schema_id'] === 11
					&& $context['schema_slug'] === 'call_log'
					&& $context['register_id'] === 7
					&& $context['error'] === 'relation exists'
			)
		);

		$schemas = [self::schema(id: 11, slug: 'call_log'), self::schema(id: 12, slug: 'job_log')];
		(new ApplicationMagicTables(logger: $logger, magicMapper: $mapper))->ensure(register: self::register(), schemas: $schemas);

		$this->assertSame(expected: [11, 12], actual: $calls);
	}//end testAFailedTableIsLoggedAndTheRestRun()
}//end class
