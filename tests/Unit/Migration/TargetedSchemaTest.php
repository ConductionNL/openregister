<?php

/**
 * TargetedSchema: a schema that reads only the tables a migration asks about, and remembers them as they were found.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\SchemaConfig;
use Doctrine\DBAL\Schema\SchemaException;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use OCA\OpenRegister\Migration\TargetedSchema;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-migration-step-reads-only-the-tables-it-changes
 */
class TargetedSchemaTest extends TestCase {

	/**
	 * The schema manager of the database.
	 *
	 * @var AbstractSchemaManager&MockObject
	 */
	private AbstractSchemaManager&MockObject $manager;

	/**
	 * The tables the manager was asked to introspect, in order.
	 *
	 * @var string[]
	 */
	private array $introspected = [];

	protected function setUp(): void {
		$this->manager = $this->createMock(AbstractSchemaManager::class);
		$this->manager->method('createSchemaConfig')->willReturn(new SchemaConfig());
		$this->manager->method('introspectTable')->willReturnCallback(
			function (string $name): Table {
				$this->introspected[] = $name;
				$table = new Table($name);
				$table->addColumn('id', Types::BIGINT);
				return $table;
			}
		);
	}

	/**
	 * @param string[] $tables The tables the database holds.
	 *
	 * @return TargetedSchema
	 */
	private function schema(array $tables): TargetedSchema {
		$this->manager->method('listTableNames')->willReturn($tables);
		return new TargetedSchema($this->manager);
	}

	/**
	 * @param Table[] $tables The tables.
	 *
	 * @return string[] Their names, sorted.
	 */
	private static function names(array $tables): array {
		$names = array_map(static fn (Table $table): string => $table->getName(), array_values($tables));
		sort($names);
		return $names;
	}

	public function testAnExistingTableIsReadOnceWhenAsked(): void {
		$schema = $this->schema(['oc_a', 'oc_b', 'oc_c']);

		$this->assertTrue($schema->hasTable('oc_b'));
		$this->assertTrue($schema->hasTable('oc_b'));
		$schema->getTable('oc_b');

		$this->assertSame(['oc_b'], $this->introspected);
	}

	public function testAMissingTableIsNotIntrospected(): void {
		$schema = $this->schema(['oc_a']);

		$this->assertFalse($schema->hasTable('oc_missing'));
		$this->assertSame([], $this->introspected);
	}

	public function testTableNamesAreMatchedWithoutCase(): void {
		$schema = $this->schema(['oc_Mixed']);

		$this->assertTrue($schema->hasTable('OC_MIXED'));
		$this->assertSame(['OC_MIXED'], $this->introspected);
	}

	public function testTheTableListIsReadOnlyOnce(): void {
		$this->manager->expects($this->once())->method('listTableNames')->willReturn(['oc_a', 'oc_b']);
		$schema = new TargetedSchema($this->manager);

		$schema->hasTable('oc_a');
		$schema->hasTable('oc_b');
		$schema->hasTable('oc_c');
	}

	public function testTouchedHoldsOnlyTheTablesTheMigrationReached(): void {
		$schema = $this->schema(['oc_a', 'oc_b', 'oc_c']);

		$schema->getTable('oc_a');
		$schema->createTable('oc_new');

		$this->assertSame(['oc_a', 'oc_new'], self::names($schema->touched()));
	}

	public function testBeforeHoldsTheTablesAsFoundNotAsChanged(): void {
		$schema = $this->schema(['oc_a']);

		$schema->getTable('oc_a')->addColumn('added', Types::STRING, ['length' => 20]);
		$schema->createTable('oc_new');

		$before = $schema->before();
		$this->assertSame(['oc_a'], self::names($before->getTables()));
		$this->assertFalse($before->getTable('oc_a')->hasColumn('added'));
		$this->assertTrue($schema->getTable('oc_a')->hasColumn('added'));
	}

	public function testADroppedTableIsGoneFromTouchedButKeptInBefore(): void {
		$schema = $this->schema(['oc_a', 'oc_b']);

		$schema->dropTable('oc_a');

		$this->assertSame([], self::names($schema->touched()));
		$this->assertSame(['oc_a'], self::names($schema->before()->getTables()));
	}

	public function testListingTheTablesReadsEveryOne(): void {
		$schema = $this->schema(['oc_a', 'oc_b']);

		$this->assertSame(['oc_a', 'oc_b'], self::names($schema->getTables()));
		$this->assertSame(['oc_a', 'oc_b'], $this->introspected);
		$this->assertCount(2, $schema->getTableNames());
		$this->assertSame(['oc_a', 'oc_b'], $this->introspected);
	}

	public function testListingTheTableNamesAloneReadsEveryTable(): void {
		$schema = $this->schema(['oc_a', 'oc_b']);

		$this->assertCount(2, $schema->getTableNames());
		$this->assertSame(['oc_a', 'oc_b'], $this->introspected);
	}

	public function testCreatingATableTheDatabaseAlreadyHoldsIsRefused(): void {
		$schema = $this->schema(['oc_a']);

		try {
			$schema->createTable('oc_a');
			$this->fail('Expected the existing table to be refused.');
		} catch (SchemaException $e) {
			$this->assertStringContainsString('oc_a', $e->getMessage());
		}

		$this->assertSame(['oc_a'], self::names($schema->before()->getTables()));
	}
}
