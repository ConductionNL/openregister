<?php

/**
 * SchemaEvolution delegates to the versioning and migration services.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Exception\BreakingSchemaChangeException;
use OCA\OpenRegister\Exception\SchemaRunConcurrencyException;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaApplicationMigratorInterface;
use OCA\OpenRegister\Service\Schema\IncomingDefinition;
use OCA\OpenRegister\Service\Schema\MigrationRequest;
use OCA\OpenRegister\Service\Schema\SchemaChangeRecord;
use OCA\OpenRegister\Service\Schema\SchemaChangeSet;
use OCA\OpenRegister\Service\Schema\SchemaEvolution;
use OCA\OpenRegister\Service\Schema\SchemaMigrationServiceInterface;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Each method passes its arguments on unchanged and returns, or throws, what the service does.
 */
final class SchemaEvolutionTest extends TestCase {

	private SchemaVersioningService&MockObject $versioning;

	private SchemaMigrationServiceInterface&MockObject $migration;

	private SchemaApplicationMigratorInterface&MockObject $applications;

	private SchemaEvolution $evolution;

	protected function setUp(): void {
		$this->versioning = $this->createMock(SchemaVersioningService::class);
		$this->migration  = $this->createMock(SchemaMigrationServiceInterface::class);
		$this->applications = $this->createMock(SchemaApplicationMigratorInterface::class);
		$this->evolution    = new SchemaEvolution(versioning: $this->versioning, migration: $this->migration, applications: $this->applications);
	}

	public function testTheApplicationMoveCallsAreDelegated(): void {
		$result = ['ok' => true, 'reason' => '', 'collisions' => [], 'schemas' => 2, 'registers' => 1];
		$this->applications->expects($this->once())->method('countFor')->with('openregister_schemas', 'procest')->willReturn(2);
		$this->applications->expects($this->once())->method('collidingSlugs')->with('procest', 'dossiq')->willReturn(['case']);
		$this->applications->expects($this->once())->method('migrate')->with('procest', 'dossiq')->willReturn($result);

		$this->assertSame(2, $this->evolution->countOwnedBy(table: 'openregister_schemas', application: 'procest'));
		$this->assertSame(['case'], $this->evolution->collidingSlugsOnRename(from: 'procest', to: 'dossiq'));
		$this->assertSame($result, $this->evolution->moveApplication(from: 'procest', to: 'dossiq'));
	}

	public function testTheVersioningCallsAreDelegated(): void {
		$schema   = new Schema();
		$incoming = new IncomingDefinition(definition: ['properties' => []]);
		$changes  = new SchemaChangeSet([], 'patch', 'patch');
		$record   = new SchemaChangeRecord(changeSet: $changes, acknowledged: true);
		$entry    = new SchemaChangelog();

		$this->versioning->expects($this->once())->method('classify')->with($schema, $incoming)->willReturn($changes);
		$this->versioning->expects($this->once())->method('nextVersion')->with($schema, $changes)->willReturn('1.0.1');
		$this->versioning->expects($this->once())->method('recordChange')->with(7, $record)->willReturn($entry);
		$this->versioning->expects($this->once())->method('gateChange')->with(7, $record);

		$this->assertSame($changes, $this->evolution->classify(existing: $schema, incoming: $incoming));
		$this->assertSame('1.0.1', $this->evolution->nextVersion(existing: $schema, changeSet: $changes));
		$this->assertSame($entry, $this->evolution->recordChange(schemaId: 7, record: $record));
		$this->evolution->gateChange(schemaId: 7, record: $record);
	}

	public function testTheLatestBreakingChangeIsAskedOfTheVersioning(): void {
		$since = new \DateTime('-30 days');
		$entry = new SchemaChangelog();
		$this->versioning->expects($this->once())->method('latestBreakingSince')->with(12, $since)->willReturn($entry);
		$this->assertSame($entry, $this->evolution->latestBreakingSince(schemaId: 12, since: $since));
	}

	public function testABreakingChangeRefusalPassesThrough(): void {
		$record = new SchemaChangeRecord(changeSet: new SchemaChangeSet([], 'breaking', 'major'), acknowledged: false);
		$this->versioning->method('gateChange')->willThrowException(new BreakingSchemaChangeException(changes: [], invalidCount: 0));

		$this->expectException(BreakingSchemaChangeException::class);
		$this->evolution->gateChange(schemaId: 7, record: $record);
	}

	public function testTheMigrationCallsAreDelegated(): void {
		$request = new MigrationRequest(schemaId: 3, registerId: 4, plan: []);
		$run     = new SchemaRun();
		$back    = new SchemaRun();

		$this->migration->expects($this->once())->method('startMigration')->with($request, 'admin')->willReturn($run);
		$this->migration->expects($this->once())->method('rollback')->with(11, null)->willReturn($back);

		$this->assertSame($run, $this->evolution->startMigration(request: $request, startedBy: 'admin'));
		$this->assertSame($back, $this->evolution->rollback(runId: 11));
	}

	public function testAConcurrentRunRefusalPassesThrough(): void {
		$this->migration->method('rollback')->willThrowException(new SchemaRunConcurrencyException('already rolled back'));

		$this->expectException(SchemaRunConcurrencyException::class);
		$this->evolution->rollback(runId: 11, startedBy: 'admin');
	}
}
