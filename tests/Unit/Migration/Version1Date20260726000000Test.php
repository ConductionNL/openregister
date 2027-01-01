<?php

/**
 * Unit tests for Version1Date20260726000000, which retires the schema slug unique index.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-no-database-level-uniqueness-constraint-scopes-schema-slugs
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260726000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The step drops the slug unique index once, and changes nothing when the table or the index is absent.
 */
#[CoversClass(Version1Date20260726000000::class)]
final class Version1Date20260726000000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * A schema without the schemas table is handed back untouched.
	 *
	 * @return void
	 */
	public function testAMissingTableIsLeftAlone(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$result = (new Version1Date20260726000000())->changeSchema($this->createStub(IOutput::class), static fn () => $schema, []);

		$this->assertSame($schema, $result);
	}//end testAMissingTableIsLeftAlone()

	/**
	 * An index that is already gone is not dropped again, and the output says so.
	 *
	 * @return void
	 */
	public function testAnAbsentIndexIsNotDroppedAgain(): void {
		$table = $this->createTableMock();
		$table->method('hasIndex')->with('schemas_org_app_slug_unique')->willReturn(false);
		$table->expects($this->never())->method('dropIndex');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringContains('already absent'));

		$result = (new Version1Date20260726000000())->changeSchema($output, fn () => $this->schemaWith(table: $table), []);

		$this->assertInstanceOf(ISchemaWrapper::class, $result);
	}//end testAnAbsentIndexIsNotDroppedAgain()

	/**
	 * A present index is dropped, and the output names it.
	 *
	 * @return void
	 */
	public function testAPresentIndexIsDropped(): void {
		$table = $this->createTableMock();
		$table->method('hasIndex')->willReturn(true);
		$table->expects($this->once())->method('dropIndex')->with('schemas_org_app_slug_unique');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with($this->stringStartsWith('Dropped schemas_org_app_slug_unique'));

		$schema = $this->schemaWith(table: $table);
		$result = (new Version1Date20260726000000())->changeSchema($output, static fn () => $schema, []);

		$this->assertSame($schema, $result);
	}//end testAPresentIndexIsDropped()

	/**
	 * A schema that has the schemas table and hands back the given double for it.
	 *
	 * @param object $table The table double.
	 *
	 * @return ISchemaWrapper The schema double.
	 */
	private function schemaWith(object $table): ISchemaWrapper {
		$schema = $this->createStub(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->willReturn($table);

		return $schema;
	}//end schemaWith()
}//end class
