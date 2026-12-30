<?php

/**
 * Unit tests for the objects tmlo column migration.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260325000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Version1Date20260325000000: a nullable `tmlo` text column on the objects table.
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260325000000::class)]
class Version1Date20260325000000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheTmloColumnIsAddedAsNullableText(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('tmlo')->willReturn(false);
		$table->expects($this->once())->method('addColumn')
			->with('tmlo', Types::TEXT, $this->identicalTo(['notnull' => false, 'default' => null]))
			->willReturn($this->createColumnMock());

		$schema = $this->schemaWith(table: $table);
		$this->assertSame($schema, $this->change(schema: $schema));
	}

	public function testAnExistingColumnIsLeftAlone(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('tmlo')->willReturn(true);
		$table->expects($this->never())->method('addColumn');

		$schema = $this->schemaWith(table: $table);
		$this->assertSame($schema, $this->change(schema: $schema));
	}

	public function testAMissingTableIsLeftAlone(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_objects')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, $this->change(schema: $schema));
	}

	private function schemaWith(object $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_objects')->willReturn(true);
		$schema->method('getTable')->with('openregister_objects')->willReturn($table);

		return $schema;
	}

	private function change(ISchemaWrapper $schema): ?ISchemaWrapper {
		return (new Version1Date20260325000000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
	}
}//end class
