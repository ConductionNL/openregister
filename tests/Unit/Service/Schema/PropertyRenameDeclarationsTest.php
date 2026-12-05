<?php

/**
 * A field rename keeps the schema's declared properties in step: the target is
 * declared before any value moves, the source is retired once every value moved,
 * and a rollback puts the definitions back.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/schema-migration/spec.md#requirement-migrations-are-reachable-from-the-schema-page
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Db\SchemaRunEntryMapper;
use OCA\OpenRegister\Db\SchemaRunMapper;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Schema\MigrationRequest;
use OCA\OpenRegister\Service\Schema\PropertyRenameDeclarations;
use OCA\OpenRegister\Service\Schema\SchemaMigrationPlanner;
use OCA\OpenRegister\Service\Schema\SchemaMigrationService;
use OCA\OpenRegister\Service\Schema\SchemaPopulationRuns;
use PHPUnit\Framework\TestCase;

class PropertyRenameDeclarationsTest extends TestCase {

	private const STRAAT = ['type' => 'string', 'title' => 'Straat'];

	private const PLAN = [['op' => 'rename', 'from' => 'straat', 'to' => 'straatnaam']];

	public function testDeclaresTheTargetWithTheSourceDefinitionAndKeepsTheSource(): void {
		$result = (new PropertyRenameDeclarations())->declare(['straat' => self::STRAAT, 'nummer' => ['type' => 'integer']], self::PLAN);

		$this->assertSame(['straat' => self::STRAAT, 'nummer' => ['type' => 'integer'], 'straatnaam' => self::STRAAT], $result['properties']);
		$this->assertSame(['added' => ['straatnaam'], 'retire' => ['straat'], 'before' => ['straat' => self::STRAAT]], $result['record']);
		$this->assertTrue((new PropertyRenameDeclarations())->changed($result['record']));
	}

	public function testATargetTheSchemaAlreadyDeclaresIsLeftToTheAdministrator(): void {
		$properties = ['straat' => self::STRAAT, 'straatnaam' => ['type' => 'string', 'title' => 'Mine']];
		$result = (new PropertyRenameDeclarations())->declare($properties, self::PLAN);

		$this->assertSame($properties, $result['properties']);
		$this->assertFalse((new PropertyRenameDeclarations())->changed($result['record']));
	}

	public function testOtherOpsAndUndeclaredSourcesChangeNothing(): void {
		$plan = [['op' => 'setDefault', 'field' => 'x', 'value' => 1], ['op' => 'rename', 'from' => 'onbekend', 'to' => 'iets']];
		$result = (new PropertyRenameDeclarations())->declare(['straat' => self::STRAAT], $plan);

		$this->assertSame(['straat' => self::STRAAT], $result['properties']);
		$this->assertFalse((new PropertyRenameDeclarations())->changed($result['record']));
		$this->assertFalse((new PropertyRenameDeclarations())->changed(null));
	}

	public function testAChainRetiresEveryIntermediateAndRestoresTheOriginal(): void {
		$plan = [['op' => 'rename', 'from' => 'a', 'to' => 'b'], ['op' => 'rename', 'from' => 'b', 'to' => 'c']];
		$declared = (new PropertyRenameDeclarations())->declare(['a' => self::STRAAT], $plan);

		$this->assertSame(['a' => self::STRAAT, 'b' => self::STRAAT, 'c' => self::STRAAT], $declared['properties']);
		$this->assertSame(['c' => self::STRAAT], (new PropertyRenameDeclarations())->retire($declared['properties'], $declared['record']));
		$this->assertSame(['a' => self::STRAAT], (new PropertyRenameDeclarations())->restore(['c' => self::STRAAT], $declared['record']));
	}

	public function testRetireKeepsTheSourceWhenTheTargetWasRemovedSince(): void {
		$record = (new PropertyRenameDeclarations())->declare(['straat' => self::STRAAT], self::PLAN)['record'];

		$this->assertSame(['straat' => self::STRAAT], (new PropertyRenameDeclarations())->retire(['straat' => self::STRAAT], $record));
	}

	public function testRestoreKeepsWhatWasAddedSinceAndOnlyDropsTheRunsOwnTarget(): void {
		$record = (new PropertyRenameDeclarations())->declare(['straat' => self::STRAAT], self::PLAN)['record'];

		$this->assertSame(
			['postcode' => ['type' => 'string'], 'straat' => self::STRAAT],
			(new PropertyRenameDeclarations())->restore(['straatnaam' => self::STRAAT, 'postcode' => ['type' => 'string']], $record)
		);
	}

	/**
	 * The service: a run declares before it starts, retires on a clean finish, restores before a rollback.
	 */
	public function testTheRunDeclaresRetiresAndRestoresThroughTheSchemaMapper(): void {
		$schema = new Schema();
		$schema->setProperties(['straat' => self::STRAAT]);
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturn($schema);
		$saved = [];
		$schemaMapper->method('update')->willReturnCallback(
			function (Schema $s) use (&$saved): Schema {
				$saved[] = $s->getProperties();
				return $s;
			}
		);
		$runMapper = $this->createMock(SchemaRunMapper::class);
		$runMapper->method('findActiveForSchema')->willReturn(null);
		$created = null;
		$runMapper->method('createFromArray')->willReturnCallback(
			function (array $a) use (&$created): SchemaRun {
				$created = new SchemaRun();
				$created->setId(7);
				$created->setSchemaId(1);
				$created->setRegisterId(2);
				$created->setType($a['type']);
				$created->setState($a['state']);
				$created->setPlan($a['plan']);
				$created->setReport($a['report']);
				return $created;
			}
		);
		$runMapper->method('find')->willReturnCallback(function () use (&$created): SchemaRun {
			return $created;
		});
		$entries = $this->createMock(SchemaRunEntryMapper::class);
		$entries->method('findByRun')->willReturn([]);
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturn([]);
		$service = new SchemaMigrationService(new SchemaMigrationPlanner(), new SchemaPopulationRuns($runMapper, $entries, $schemaMapper, $objects));

		$run = $service->startMigration(new MigrationRequest(1, 2, self::PLAN));
		$this->assertSame([['straat' => self::STRAAT, 'straatnaam' => self::STRAAT]], $saved, 'the target is declared before any value moves');
		$this->assertSame(['straatnaam'], $run->getReport()[PropertyRenameDeclarations::REPORT_KEY]['added']);

		$this->assertFalse($service->processBatch($run, 100));
		$this->assertSame(SchemaRun::STATE_COMPLETED, $run->getState());
		$this->assertSame(['straatnaam' => self::STRAAT], $saved[1], 'the source is retired once the run completed');

		$service->rollback(7);
		$this->assertSame(['straat' => self::STRAAT], $saved[2], 'a rollback puts the source back and drops the target');
	}

	public function testARunWithAFailureKeepsTheSource(): void {
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturn(new Schema());
		$schemaMapper->expects($this->never())->method('update');
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturn([]);
		$service = new SchemaMigrationService(
			new SchemaMigrationPlanner(),
			new SchemaPopulationRuns($this->createMock(SchemaRunMapper::class), $this->createMock(SchemaRunEntryMapper::class), $schemaMapper, $objects)
		);
		$run = new SchemaRun();
		$run->setSchemaId(1);
		$run->setRegisterId(2);
		$run->setType(SchemaRun::TYPE_MIGRATION);
		$run->setState(SchemaRun::STATE_RUNNING);
		$run->setPlan(self::PLAN);
		$run->setReport(
			['migrated' => 3, 'unchanged' => 0, 'failed' => 1, PropertyRenameDeclarations::REPORT_KEY => ['added' => ['straatnaam'], 'retire' => ['straat'], 'before' => ['straat' => self::STRAAT]]]
		);

		$this->assertFalse($service->processBatch($run, 100));
	}
}
