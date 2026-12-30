<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The EXIF cache table holds one row per photo file, with the etag it was read at.
 *
 * @spec openspec/changes/photos-exif-cache/specs/integration-photos/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

use Doctrine\DBAL\Schema\Table;
use OCA\OpenRegister\Migration\Version1Date20261228220000;
use OCA\OpenRegister\Tests\Support\Schema\DoctrineTable;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the photo EXIF cache migration.
 */
#[CoversClass(Version1Date20261228220000::class)]
final class PhotoExifTableTest extends TestCase {

	/**
	 * The table has the cache's columns and one row per file id.
	 *
	 * @return void
	 */
	public function testTheTableIsKeyedOnTheFile(): void {
		$wrapped = new Table(Version1Date20261228220000::TABLE);
		Version1Date20261228220000::define(table: new DoctrineTable(table: $wrapped));

		$this->assertSame(
			expected: ['id', 'file_id', 'etag', 'exif_metadata', 'created'],
			actual: array_values(array_map(static fn ($column): string => $column->getName(), $wrapped->getColumns()))
		);
		$this->assertTrue(condition: $wrapped->getIndex('or_photo_exif_file_uniq')->isUnique());
		$this->assertSame(expected: ['file_id'], actual: $wrapped->getIndex('or_photo_exif_file_uniq')->getColumns());
		$this->assertFalse(condition: $wrapped->getColumn('exif_metadata')->getNotnull());
	}//end testTheTableIsKeyedOnTheFile()

	/**
	 * The Doctrine table some Nextcloud versions hand out is accepted too.
	 *
	 * @return void
	 */
	public function testADoctrineTableIsDefinedToo(): void {
		$table = new Table(Version1Date20261228220000::TABLE);
		Version1Date20261228220000::define(table: $table);

		$this->assertTrue(condition: $table->hasColumn('exif_metadata'));
		$this->assertTrue(condition: $table->getIndex('or_photo_exif_file_uniq')->isUnique());
	}//end testADoctrineTableIsDefinedToo()

	/**
	 * A second run, with the table already there, creates nothing.
	 *
	 * @return void
	 */
	public function testAnExistingTableIsLeftAlone(): void {
		$schema = $this->createMock(originalClassName: ISchemaWrapper::class);
		$schema->method('hasTable')->with(Version1Date20261228220000::TABLE)->willReturn(true);
		$schema->expects($this->never())->method('createTable');

		$step   = (new \ReflectionClass(Version1Date20261228220000::class))->newInstanceWithoutConstructor();
		$result = (new \ReflectionMethod($step, 'changeTargetedSchema'))
			->invoke($step, $this->createMock(originalClassName: IOutput::class), static fn (): ISchemaWrapper => $schema, []);

		$this->assertSame(expected: $schema, actual: $result);
	}//end testAnExistingTableIsLeftAlone()
}//end class
