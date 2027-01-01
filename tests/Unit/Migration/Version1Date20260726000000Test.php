<?php

/**
 * Version1Date20260726000000: drops the per-organisation unique schema slug index, once, and only when it is there.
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

use OCP\DB\Schema\ITable;
use OCA\OpenRegister\Migration\Version1Date20260726000000;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/archive/2026-07-26-per-register-schema-slug-uniqueness
 */
class Version1Date20260726000000Test extends TestCase {

	/**
	 * The migration output.
	 *
	 * @var IOutput&MockObject
	 */
	private IOutput&MockObject $output;

	protected function setUp(): void {
		$this->output = $this->createMock(IOutput::class);
	}

	private function migrate(ISchemaWrapper $schema): ?ISchemaWrapper {
		return (new Version1Date20260726000000())->changeSchema($this->output, static fn (): ISchemaWrapper => $schema, []);
	}

	private function schemaWith(ITable $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => $name === 'openregister_schemas');
		$schema->method('getTable')->with('openregister_schemas')->willReturn($table);
		return $schema;
	}

	public function testThePerOrganisationSlugIndexIsDropped(): void {
		$table = $this->createMock(ITable::class);
		$table->method('hasIndex')->with('schemas_org_app_slug_unique')->willReturn(true);
		$table->expects($this->once())->method('dropIndex')->with('schemas_org_app_slug_unique');
		$this->output->expects($this->once())->method('info')->with($this->stringStartsWith('Dropped schemas_org_app_slug_unique'));
		$schema = $this->schemaWith($table);

		$this->assertSame($schema, $this->migrate($schema));
	}

	public function testAnIndexThatIsAlreadyGoneIsLeftAlone(): void {
		$table = $this->createMock(ITable::class);
		$table->method('hasIndex')->willReturn(false);
		$table->expects($this->never())->method('dropIndex');
		$this->output->expects($this->once())->method('info')->with($this->stringContains('already absent'));
		$schema = $this->schemaWith($table);

		$this->assertSame($schema, $this->migrate($schema));
	}

	public function testWithoutTheSchemasTableNothingIsTouched(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');
		$this->output->expects($this->never())->method('info');

		$this->assertSame($schema, $this->migrate($schema));
	}
}
