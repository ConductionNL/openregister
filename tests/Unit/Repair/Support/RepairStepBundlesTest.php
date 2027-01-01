<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair\Support;

use OCA\OpenRegister\Command\MagicTableSelection;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Configuration\MovedJobStateInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTablesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RevealInterface;
use OCA\OpenRegister\Repair\CreateMissingMagicTableIndexes;
use OCA\OpenRegister\Repair\MigratedFlowOrigins;
use OCA\OpenRegister\Repair\PurgePhantomMigratedFlows;
use OCA\OpenRegister\Repair\RechainAuditTrailForFlowAttribution;
use OCA\OpenRegister\Repair\RegisterOpenRegisterWithDoriath;
use OCA\OpenRegister\Repair\RepointMovedBackgroundJobs;
use OCA\OpenRegister\Repair\SeedTablesVirtualSchemas;
use OCA\OpenRegister\Repair\Support\AuditRechainSources;
use OCA\OpenRegister\Repair\Support\DoriathRegistrationServices;
use OCA\OpenRegister\Repair\Support\MagicTableIndexTargets;
use OCA\OpenRegister\Repair\Support\MovedJobRepointing;
use OCA\OpenRegister\Repair\Support\MovedJobTargets;
use OCA\OpenRegister\Repair\Support\PhantomFlowSources;
use OCA\OpenRegister\Repair\Support\PhantomFlowStores;
use OCA\OpenRegister\Repair\Support\RepairRuntime;
use OCA\OpenRegister\Repair\Support\RevealRelationSources;
use OCA\OpenRegister\Repair\Support\RevealRelationTables;
use OCA\OpenRegister\Repair\Support\TablesSeedSources;
use OCA\OpenRegister\Repair\Support\TablesVirtualSchemaSeeding;
use OCA\OpenRegister\Repair\WithholdRevealValuesFromRelations;
use OCA\OpenRegister\Service\AuditRechainInterface;
use OCA\OpenRegister\Service\ObjectSource\TablesCatalogueInterface;
use OCA\OpenRegister\Service\ObjectSource\TablesSchemaReconcilerInterface;
use OCP\App\IAppManager;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\Security\ICredentialsManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * Every bundle the four-parameter repair steps now take hands back exactly the collaborators it
 * was given, and every one of those steps takes at most two constructor parameters.
 *
 * @covers \OCA\OpenRegister\Repair\Support\AuditRechainSources
 * @covers \OCA\OpenRegister\Repair\Support\DoriathRegistrationServices
 * @covers \OCA\OpenRegister\Repair\Support\MagicTableIndexTargets
 * @covers \OCA\OpenRegister\Repair\Support\MovedJobRepointing
 * @covers \OCA\OpenRegister\Repair\Support\MovedJobTargets
 * @covers \OCA\OpenRegister\Repair\Support\PhantomFlowSources
 * @covers \OCA\OpenRegister\Repair\Support\PhantomFlowStores
 * @covers \OCA\OpenRegister\Repair\Support\RepairRuntime
 * @covers \OCA\OpenRegister\Repair\Support\RevealRelationSources
 * @covers \OCA\OpenRegister\Repair\Support\RevealRelationTables
 * @covers \OCA\OpenRegister\Repair\Support\TablesSeedSources
 * @covers \OCA\OpenRegister\Repair\Support\TablesVirtualSchemaSeeding
 */
final class RepairStepBundlesTest extends TestCase {

	public function testTheRuntimeHoldsTheConfigAndTheLogger(): void {
		$config = $this->createMock(IAppConfig::class);
		$logger = $this->createMock(LoggerInterface::class);
		$runtime = new RepairRuntime($config, $logger);
		$this->assertSame($config, $runtime->config);
		$this->assertSame($logger, $runtime->logger);
	}

	public function testThePairsHoldWhatTheyAreGiven(): void {
		$selection = $this->createMock(MagicTableSelection::class);
		$tables = $this->createMock(ObjectTablesInterface::class);
		$targets = new MagicTableIndexTargets($selection, $tables);
		$this->assertSame($selection, $targets->selection);
		$this->assertSame($tables, $targets->tables);

		$db = $this->createMock(IDBConnection::class);
		$hashes = $this->createMock(AuditRechainInterface::class);
		$rechain = new AuditRechainSources($db, $hashes);
		$this->assertSame($db, $rechain->db);
		$this->assertSame($hashes, $rechain->hashes);

		$apps = $this->createMock(IAppManager::class);
		$credentials = $this->createMock(ICredentialsManager::class);
		$doriath = new DoriathRegistrationServices($apps, $credentials);
		$this->assertSame($apps, $doriath->appManager);
		$this->assertSame($credentials, $doriath->credentialsManager);
	}

	public function testTheNestedBundlesReachEveryCollaborator(): void {
		$flows = $this->createMock(FlowMapperInterface::class);
		$runs = $this->createMock(FlowRunMapperInterface::class);
		$origins = new MigratedFlowOrigins($this->createMock(MagicMapperInterface::class), $this->createMock(SchemaMapperInterface::class));
		$phantom = new PhantomFlowSources(new PhantomFlowStores($flows, $runs), $origins);
		$this->assertSame($flows, $phantom->stores->flowMapper);
		$this->assertSame($runs, $phantom->stores->flowRunMapper);
		$this->assertSame($origins, $phantom->origins);

		$jobs = $this->createMock(IJobList::class);
		$state = $this->createMock(MovedJobStateInterface::class);
		$logger = $this->createMock(LoggerInterface::class);
		$repoint = new MovedJobRepointing(new MovedJobTargets($jobs, $state), $logger);
		$this->assertSame($jobs, $repoint->targets->jobList);
		$this->assertSame($state, $repoint->targets->state);
		$this->assertSame($logger, $repoint->logger);

		$reader = $this->createMock(TablesCatalogueInterface::class);
		$sync = $this->createMock(TablesSchemaReconcilerInterface::class);
		$groups = $this->createMock(IGroupManager::class);
		$seeding = new TablesVirtualSchemaSeeding(new TablesSeedSources($reader, $sync), $groups);
		$this->assertSame($reader, $seeding->sources->reader);
		$this->assertSame($sync, $seeding->sources->syncService);
		$this->assertSame($groups, $seeding->groupManager);

		$selection = $this->createMock(MagicTableSelection::class);
		$db = $this->createMock(IDBConnection::class);
		$reveal = $this->createMock(RevealInterface::class);
		$withhold = new RevealRelationSources(new RevealRelationTables($selection, $db), $reveal);
		$this->assertSame($selection, $withhold->tables->selection);
		$this->assertSame($db, $withhold->tables->db);
		$this->assertSame($reveal, $withhold->reveal);
	}

	/**
	 * @return array<string, array{class-string}>
	 */
	public static function steps(): array {
		return [
			'indexes' => [CreateMissingMagicTableIndexes::class],
			'phantom flows' => [PurgePhantomMigratedFlows::class],
			'rechain' => [RechainAuditTrailForFlowAttribution::class],
			'doriath' => [RegisterOpenRegisterWithDoriath::class],
			'moved jobs' => [RepointMovedBackgroundJobs::class],
			'tables seed' => [SeedTablesVirtualSchemas::class],
			'reveal' => [WithholdRevealValuesFromRelations::class],
		];
	}

	/**
	 * @param class-string $step The repair step.
	 */
	#[DataProvider('steps')]
	public function testTheStepTakesAtMostTwoParameters(string $step): void {
		$constructor = (new ReflectionClass($step))->getConstructor();
		$this->assertNotNull($constructor);
		$this->assertLessThanOrEqual(2, $constructor->getNumberOfParameters());
	}
}
