<?php

/**
 * Tests for a set that requires a register OpenRegister ships only as a mock.
 *
 * `brp` and `kvk` are mock descriptors (`x-openregister.type: mock`), so the
 * real-configuration re-import finds no descriptor for them and a fresh
 * instance refused the zuiddrecht set. These tests read the shipped cast and
 * OpenRegister's own lib/Settings through the real catalogue, registers and
 * descriptor service; only the database and the configuration import are fakes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\AppHost\Service\RegisterDocumentLoader;
use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\AppHost\AppContainerLocator;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput;
use OCA\OpenRegister\Service\AppRegisterImportRunner;
use OCA\OpenRegister\Service\Configuration\AppImportJobRecorder;
use OCA\OpenRegister\Service\ConfigurationService;
use OCA\OpenRegister\Service\CountedRegisterImport;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetException;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRegisters;
use OCA\OpenRegister\Service\RegisterDescriptorService;
use OCA\OpenRegister\Service\DescriptorImports;
use OCA\OpenRegister\Service\ShippedDescriptorFiles;
use OCA\OpenRegister\Service\RegisterImporters;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedAuthorizationDecision;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-imports-the-openregister-registers-it-requires-req-exs-009
 */
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPrerequisites::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRegisters::class)]
#[UsesClass(\OCA\OpenRegister\AppHost\Service\RegisterDocumentLoader::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Service\AppRegisterImportRunner::class)]
#[UsesClass(\OCA\OpenRegister\Service\CountedRegisterImport::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppConfig::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFiles::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnFilesAccount::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrganisationCreator::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrder::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPaths::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeople::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetProof::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemover::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRemoval::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetUserPreferences::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterDescriptorService::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEngineRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTasks::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ExampleSet\ExampleSetViews::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\DescriptorConfigIds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppointments::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetArchival::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAuditEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCasePlans::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCollectivesPages::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetDeckCards::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEmailLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetExportRuns::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLock::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetNotes::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetParties::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetReadStates::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetTalkConversations::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWatchers::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedBaseline\ShippedAuthorizationDecision::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinkMint::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetGrants::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFlowRuns::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCastShape::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigShape::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentFile::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetProofPlace::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Service\DescriptorImportTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\DescriptorReimportRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\CastOrganisationsRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppAndHistoryRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAppRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCastOrganisations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFields::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFollower::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeReadBack::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetHistoryRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerSetup::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallerWriters::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLinkRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOwnRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverObjects::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemoverSettings::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWorkRowKinds::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentOrdering::class)]
#[UsesClass(\OCA\OpenRegister\Service\MockImportRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterImportCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterImportDocument::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterImporters::class)]
#[UsesClass(\OCA\OpenRegister\Service\ShippedRegister::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountTerms::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountsInstall::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAccountsRemoval::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetCheckRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFillRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFillScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstallRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetNewAccount::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordPart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRecordedObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRemovalRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRequiredRegister::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetResolveScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetResolvedObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRestorePart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetRowInstall::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetVouchedAccounts::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\FragmentPart::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ObjectCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RecordLedger::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\RowInstallRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Event\ExampleSetInstalledEvent::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\DescriptorImports::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEntryCompleteness::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetEventIcs::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetLetGo::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeoplePlan::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPeopleRefusals::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetSeedShape::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\ShippedDescriptorFiles::class)]
class ExampleSetMockRegisterImportTest extends ExampleSetTestCase {
	/** @var array<string, string> Registers on the fake instance, slug to version. */
	private array $instance = [];

	/** @var array<string, array<int, array<string, mixed>>> Recorded import jobs per configuration id. */
	private array $recorded = [];

	/** @var array<int, string> The configuration ids the imports ran under. */
	private array $importedAs = [];

	/**
	 * The real registers service over OpenRegister's own lib/Settings.
	 *
	 * @return ExampleSetRegisters
	 */
	private function realRegisters(): ExampleSetRegisters {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn(dirname(__DIR__, 4));

		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('findAll')->willReturnCallback(function (): array {
			$registers = [];
			foreach ($this->instance as $slug => $version) {
				$register = new Register();
				$register->setSlug($slug);
				$register->setVersion($version);
				$registers[] = $register;
			}

			return $registers;
		});

		$configuration = $this->createMock(ConfigurationService::class);
		$configuration->method('importApp')->willReturnCallback(
			function (AppImport $import): array {
				[$appId, $data, $version, $force] = [$import->appId, $import->data, $import->version, $import->force];
				$this->importedAs[] = $appId;
				foreach (array_keys((array) ($data['components']['registers'] ?? [])) as $slug) {
					$this->instance[strtolower((string) $slug)] = $version;
				}

				$jobId = 'job-'.count($this->importedAs);
				$this->recorded[$appId][] = ['jobId' => $jobId, 'version' => $version, 'created' => 1, 'importedAt' => ''];

				// As ImportHandler does: the result names the job the import ran under.
				return ['objects' => array_keys((array) ($data['components']['objects'] ?? [])), 'skipped' => [], 'importJobId' => $jobId];
			}
		);

		$descriptors = new RegisterDescriptorService(
			descriptors: new ShippedDescriptorFiles(appManager: $appManager, logger: $this->createMock(LoggerInterface::class)),
			registerMapper: $registerMapper,
			imports: new DescriptorImports(
				importers: new RegisterImporters(
					$configuration,
					new CountedRegisterImport(
					catalog: new SchemaCatalog(registers: $registerMapper, schemas: $this->createMock(SchemaMapper::class), tables: $this->createMock(MagicMapperInterface::class)),
					decision: new ShippedAuthorizationDecision()
				),
					new AppRegisterImportRunner(
					appManager: $appManager,
					containers: $this->createMock(AppContainerLocator::class),
					configurationService: $configuration,
					documents: new RegisterDocumentLoader(appManager: $appManager)
				)
				),
				logger: $this->createMock(LoggerInterface::class)
			)
		);

		$jobs = $this->createMock(AppImportJobRecorder::class);
		$jobs->method('jobs')->willReturnCallback(fn (string $appId): array => ($this->recorded[$appId] ?? []));

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (string $id): object => match ($id) {
			RegisterDescriptorService::class => $descriptors,
			AppImportJobRecorder::class      => $jobs,
		});

		return new ExampleSetRegisters(container: $container);
	}

	public function testEveryRegisterTheShippedZuiddrechtSetRequiresImportsOnAFreshInstance(): void {
		$this->apps['openregister'] = dirname(__DIR__, 4);
		$plan      = $this->catalogue->gather(set: 'zuiddrecht');
		$registers = $this->realRegisters();

		$this->assertSame(['brp', 'kvk', 'destruction-lists', 'public-space'], array_keys($plan['requires']));
		$this->assertSame([true, true, false, true], array_column($plan['requires'], 'mock'));
		foreach ($plan['requires'] as $slug => $required) {
			$import = match ($required['mock']) {
				true  => $registers->importMock(slug: $slug),
				false => $registers->import(slug: $slug),
			};

			$this->assertSame('', $import['error'], $slug.' imports from what the set declares');
			$this->assertArrayHasKey($slug, $this->instance);
		}

		$this->assertSame(
			['openregister.mock', 'openregister.mock', 'openregister.destruction-lists', 'openregister.mock'],
			$this->importedAs
		);
	}

	public function testARegisterShippedOnlyAsAMockIsNotImportedAsTheRealConfiguration(): void {
		$import = $this->realRegisters()->import(slug: 'brp');

		$this->assertStringContainsString('declares no register "brp"', $import['error']);
		$this->assertSame([], $import['jobs']);
		$this->assertSame([], $this->importedAs);
	}

	public function testARequirementWithoutARegisterSlugRefusesTheSet(): void {
		$cast             = $this->castFile();
		$cast['requires'] = [['mock' => true]];
		$this->app(app: 'openregister', fragment: $cast);

		$this->expectException(ExampleSetException::class);
		$this->expectExceptionMessage('requires 0 needs a register slug, or {"register": "<slug>", "mock": true}.');
		$this->catalogue->gather(set: 'demo');
	}

	public function testAMockRequirementIsImportedFromTheMockAndRecorded(): void {
		$this->store->offer(register: 'brp', schema: 'person');
		$this->registers->mockImportable['brp'] = true;
		$cast             = $this->castFile(objects: [['key' => 'brp-sanne', 'register' => 'brp', 'schema' => 'person', 'data' => ['bsn' => '{{cast:sanne.bsn}}']]]);
		$cast['requires'] = [['register' => 'brp', 'mock' => true]];
		$this->app(app: 'openregister', fragment: $cast);

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame(['brp' => 'imported'], $report['registers']);
		$this->assertSame(1, $this->registers->imports);
		$this->assertSame(1, $this->remover->remove(set: 'demo')['removed']['register imports']);
	}

	/**
	 * An import job that cannot be removed is reported, stays recorded, and is removed by the next remove.
	 *
	 * @return void
	 */
	public function testAnImportThatCannotBeRemovedStaysRecordedForTheNextRemove(): void {
		$this->store->offer(register: 'brp', schema: 'person');
		$this->registers->mockImportable['brp'] = true;
		$cast             = $this->castFile(objects: [['key' => 'brp-sanne', 'register' => 'brp', 'schema' => 'person', 'data' => ['bsn' => '{{cast:sanne.bsn}}']]]);
		$cast['requires'] = [['register' => 'brp', 'mock' => true]];
		$this->app(app: 'openregister', fragment: $cast);
		$this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));
		$job = array_key_first($this->registers->jobs);

		$this->registers->refuseRemoval = true;
		$first = $this->remover->remove(set: 'demo');

		$this->assertSame(0, $first['removed']['register imports']);
		$this->assertContains('register brp import job '.$job, $first['failed']);
		$this->assertArrayHasKey($job, $this->registers->jobs);

		$this->registers->refuseRemoval = false;
		$this->assertSame(1, $this->remover->remove(set: 'demo')['removed']['register imports']);
		$this->assertSame([], $this->registers->jobs);
	}
}
