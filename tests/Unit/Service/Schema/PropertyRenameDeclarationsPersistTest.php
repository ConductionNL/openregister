<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct test of the persisting side of PropertyRenameDeclarations:
 * declareTargets saves the schema only when a rename adds a target,
 * retireAfter retires sources only after a completed run without failures,
 * restoreBefore puts sources back and drops targets; all are no-ops without
 * a mapper.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Service\Schema\PropertyRenameDeclarations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Schema\PropertyRenameDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaRun::class)]
final class PropertyRenameDeclarationsPersistTest extends TestCase {

	/**
	 * The schema the mapper hands out.
	 *
	 * @var Schema
	 */
	private Schema $schema;

	/**
	 * The schema mapper.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface&MockObject $mapper;

	protected function setUp(): void {
		$this->schema = new Schema();
		$this->schema->setId(5);
		$this->mapper = $this->createMock(SchemaMapperInterface::class);
		$this->mapper->method('find')->willReturnCallback(function (string|int $id, ?array $extend = [], bool $rbac = true, bool $tenancy = true): Schema {
			$this->assertSame(5, $id);
			$this->assertFalse($rbac);
			$this->assertFalse($tenancy);
			return $this->schema;
		});
	}//end setUp()

	private function schemaRun(string $state, ?array $report): SchemaRun {
		$run = new SchemaRun();
		$run->setSchemaId(5);
		$run->setState($state);
		$run->setReport($report);
		return $run;
	}//end run()

	private function record(): array {
		return ['added' => ['achternaam'], 'retire' => ['naam'], 'before' => ['naam' => ['type' => 'string']]];
	}//end record()

	public function testDeclareTargetsSavesOnlyWhenARenameAddsATarget(): void {
		$this->schema->setProperties(['naam' => ['type' => 'string'], 'bsn' => ['type' => 'string']]);
		$this->mapper->expects($this->once())->method('update')->with($this->schema);

		$this->assertSame([], (new PropertyRenameDeclarations($this->mapper))->declareTargets(5, [['op' => 'rename', 'from' => 'naam', 'to' => 'bsn']]));
		$report = (new PropertyRenameDeclarations($this->mapper))->declareTargets(5, [['op' => 'rename', 'from' => 'naam', 'to' => 'achternaam']]);

		$this->assertSame(['propertyRenames' => $this->record()], $report);
		$this->assertSame(['naam', 'bsn', 'achternaam'], array_keys($this->schema->getProperties()));
		$this->assertSame([], (new PropertyRenameDeclarations())->declareTargets(5, [['op' => 'rename', 'from' => 'naam', 'to' => 'x']]));
	}//end testDeclareTargetsSavesOnlyWhenARenameAddsATarget()

	public function testRetireAfterOnlyACompletedRunWithoutFailures(): void {
		$properties = ['naam' => ['type' => 'string'], 'achternaam' => ['type' => 'string']];
		$this->schema->setProperties($properties);
		$this->mapper->expects($this->once())->method('update')->with($this->schema);
		$renames = new PropertyRenameDeclarations($this->mapper);

		$renames->retireAfter($this->schemaRun(SchemaRun::STATE_FAILED, ['propertyRenames' => $this->record()]));
		$renames->retireAfter($this->schemaRun(SchemaRun::STATE_COMPLETED, ['propertyRenames' => $this->record(), 'failed' => 1]));
		$renames->retireAfter($this->schemaRun(SchemaRun::STATE_COMPLETED, ['propertyRenames' => ['added' => []]]));
		$renames->retireAfter($this->schemaRun(SchemaRun::STATE_COMPLETED, null));
		(new PropertyRenameDeclarations())->retireAfter($this->schemaRun(SchemaRun::STATE_COMPLETED, ['propertyRenames' => $this->record()]));
		$this->assertSame($properties, $this->schema->getProperties());

		$renames->retireAfter($this->schemaRun(SchemaRun::STATE_COMPLETED, ['propertyRenames' => $this->record(), 'failed' => 0]));
		$this->assertSame(['achternaam' => ['type' => 'string']], $this->schema->getProperties());
	}//end testRetireAfterOnlyACompletedRunWithoutFailures()

	public function testRestoreBeforePutsSourcesBackAndDropsTargets(): void {
		$this->schema->setProperties(['achternaam' => ['type' => 'string'], 'bsn' => ['type' => 'string']]);
		$this->mapper->expects($this->once())->method('update')->with($this->schema);
		$renames = new PropertyRenameDeclarations($this->mapper);

		$renames->restoreBefore($this->schemaRun(SchemaRun::STATE_FAILED, ['propertyRenames' => ['added' => []]]));
		$renames->restoreBefore($this->schemaRun(SchemaRun::STATE_FAILED, null));
		(new PropertyRenameDeclarations())->restoreBefore($this->schemaRun(SchemaRun::STATE_FAILED, ['propertyRenames' => $this->record()]));

		$renames->restoreBefore($this->schemaRun(SchemaRun::STATE_ROLLED_BACK, ['propertyRenames' => $this->record()]));
		$this->assertSame(['bsn' => ['type' => 'string'], 'naam' => ['type' => 'string']], $this->schema->getProperties());
	}//end testRestoreBeforePutsSourcesBackAndDropsTargets()
}//end class
