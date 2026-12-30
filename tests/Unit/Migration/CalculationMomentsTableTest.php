<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The moments table holds one due moment per object and subject, indexed on when it is due.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use Doctrine\DBAL\Schema\Table;
use OCA\OpenRegister\Migration\Version1Date20261230120000;
use OCA\OpenRegister\Tests\Support\Schema\DoctrineTable;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the calculation moments migration.
 */
#[CoversClass(Version1Date20261230120000::class)]
final class CalculationMomentsTableTest extends TestCase {

	/**
	 * The table has the moment's columns, an index on due_at and one row per object and subject.
	 *
	 * @return void
	 */
	public function testTheTableIsKeyedOnObjectAndSubject(): void {
		$wrapped = new Table(Version1Date20261230120000::TABLE);
		Version1Date20261230120000::define(table: new DoctrineTable($wrapped));

		$this->assertSame(
			expected: ['id', 'object_uuid', 'register_id', 'schema_id', 'subject', 'due_at', 'armed_at'],
			actual: array_values(array_map(static fn ($column): string => $column->getName(), $wrapped->getColumns()))
		);

		$unique = $wrapped->getIndex(Version1Date20261230120000::SUBJECT_UNIQUE);
		$this->assertTrue($unique->isUnique());
		$this->assertSame(expected: ['object_uuid', 'subject'], actual: $unique->getColumns());

		$due = $wrapped->getIndex(Version1Date20261230120000::DUE_INDEX);
		$this->assertFalse($due->isUnique());
		$this->assertSame(expected: ['due_at'], actual: $due->getColumns());
		$this->assertTrue($wrapped->getColumn('due_at')->getNotnull());
	}//end testTheTableIsKeyedOnObjectAndSubject()

	/**
	 * Index names fit the 30 characters Oracle allows.
	 *
	 * @return void
	 */
	public function testIndexNamesFitOracle(): void {
		$this->assertLessThanOrEqual(30, strlen(Version1Date20261230120000::DUE_INDEX));
		$this->assertLessThanOrEqual(30, strlen(Version1Date20261230120000::SUBJECT_UNIQUE));
	}//end testIndexNamesFitOracle()

	/**
	 * The Doctrine table some Nextcloud versions hand out is accepted too.
	 *
	 * @return void
	 */
	public function testADoctrineTableIsDefinedToo(): void {
		$table = new Table(Version1Date20261230120000::TABLE);
		Version1Date20261230120000::define(table: $table);

		$this->assertTrue($table->hasColumn('armed_at'));
		$this->assertTrue($table->getIndex(Version1Date20261230120000::SUBJECT_UNIQUE)->isUnique());
	}//end testADoctrineTableIsDefinedToo()

	/**
	 * A second run, with the table already there, creates nothing.
	 *
	 * @return void
	 */
	public function testAnExistingTableIsLeftAlone(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with(Version1Date20261230120000::TABLE)->willReturn(true);
		$schema->expects($this->never())->method('createTable');

		$step   = (new \ReflectionClass(Version1Date20261230120000::class))->newInstanceWithoutConstructor();
		$result = (new \ReflectionMethod($step, 'changeTargetedSchema'))
			->invoke($step, $this->createMock(IOutput::class), static fn (): ISchemaWrapper => $schema, []);

		$this->assertSame(expected: $schema, actual: $result);
	}//end testAnExistingTableIsLeftAlone()
}//end class
