<?php

/**
 * Every background job bundle hands its services back unchanged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\BackgroundJob\DeferredEntryForwarding
 * @covers \OCA\OpenRegister\BackgroundJob\DeferredEntryJobServices
 * @covers \OCA\OpenRegister\BackgroundJob\Support\SearchIndexSyncPlatform
 * @covers \OCA\OpenRegister\BackgroundJob\Support\SearchIndexSyncIndex
 * @covers \OCA\OpenRegister\BackgroundJob\Support\SearchIndexSyncSources
 * @covers \OCA\OpenRegister\BackgroundJob\Support\PublishedDigestRecords
 * @covers \OCA\OpenRegister\BackgroundJob\Support\PublishedDigestTargets
 * @covers \OCA\OpenRegister\BackgroundJob\Support\PublishedDigestSources
 * @covers \OCA\OpenRegister\BackgroundJob\Support\SharerAccessSweepReads
 * @covers \OCA\OpenRegister\BackgroundJob\Support\SharerAccessSweepSources
 * @covers \OCA\OpenRegister\BackgroundJob\Support\AutoTransitionActor
 * @covers \OCA\OpenRegister\BackgroundJob\Support\AutoTransitionRun
 * @covers \OCA\OpenRegister\BackgroundJob\Support\InstanceSetActor
 * @covers \OCA\OpenRegister\BackgroundJob\Support\InstanceSetRun
 * @covers \OCA\OpenRegister\BackgroundJob\Support\TaskSubstitutionTasks
 * @covers \OCA\OpenRegister\BackgroundJob\Support\TaskSubstitutionSources
 * @covers \OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionInputs
 * @covers \OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionWork
 * @covers \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventInputs
 * @covers \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventOutputs
 * @covers \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventServices
 * @covers \OCA\OpenRegister\BackgroundJob\Support\WebhookRetryServices
 * @covers \OCA\OpenRegister\BackgroundJob\Support\WebhookDeliveryServices
 * @covers \OCA\OpenRegister\BackgroundJob\Support\ConfigurationSyncSources
 * @covers \OCA\OpenRegister\BackgroundJob\Support\ExternalGrantLapseSources
 * @covers \OCA\OpenRegister\BackgroundJob\Support\DraftExpiryServices
 * @covers \OCA\OpenRegister\BackgroundJob\Support\ExampleSetRunServices
 * @covers \OCA\OpenRegister\BackgroundJob\Support\DbalIntrospectionServices
 * @covers \OCA\OpenRegister\BackgroundJob\Support\RuleRunRetentionServices
 * @covers \OCA\OpenRegister\BackgroundJob\Support\FormUploadStores
 */
class JobBundlesTest extends TestCase {

	public function testDeferredEntryForwardingKeepsWhatItWasGiven(): void {
		$forwarded = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface::class);
		$resolver = $this->createMock(\OCA\OpenRegister\Service\Deferral\DeferredEntryObjectResolverInterface::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\DeferredEntryForwarding(forwarded: $forwarded, resolver: $resolver);

		$this->assertSame($forwarded, $bundle->forwarded);
		$this->assertSame($resolver, $bundle->resolver);
	}//end testDeferredEntryForwardingKeepsWhatItWasGiven()

	public function testDeferredEntryJobServicesKeepsWhatItWasGiven(): void {
		$runtimeTime = $this->createMock(\OCP\AppFramework\Utility\ITimeFactory::class);
		$runtimeLogger = $this->createMock(\Psr\Log\LoggerInterface::class);
		$runtime = new \OCA\OpenRegister\BackgroundJob\JobRuntime(time: $runtimeTime, logger: $runtimeLogger);
		$entriesForwarded = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface::class);
		$entriesResolver = $this->createMock(\OCA\OpenRegister\Service\Deferral\DeferredEntryObjectResolverInterface::class);
		$entries = new \OCA\OpenRegister\BackgroundJob\DeferredEntryForwarding(forwarded: $entriesForwarded, resolver: $entriesResolver);
		$bundle = new \OCA\OpenRegister\BackgroundJob\DeferredEntryJobServices(runtime: $runtime, entries: $entries);

		$this->assertSame($runtime, $bundle->runtime);
		$this->assertSame($entries, $bundle->entries);
	}//end testDeferredEntryJobServicesKeepsWhatItWasGiven()

	public function testSearchIndexSyncPlatformKeepsWhatItWasGiven(): void {
		$db = $this->createMock(\OCP\IDBConnection::class);
		$config = $this->createMock(\OCP\IConfig::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\SearchIndexSyncPlatform(db: $db, config: $config);

		$this->assertSame($db, $bundle->db);
		$this->assertSame($config, $bundle->config);
	}//end testSearchIndexSyncPlatformKeepsWhatItWasGiven()

	public function testSearchIndexSyncIndexKeepsWhatItWasGiven(): void {
		$store = $this->createMock(\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore::class);
		$state = $this->createMock(\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexState::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\SearchIndexSyncIndex(store: $store, state: $state);

		$this->assertSame($store, $bundle->store);
		$this->assertSame($state, $bundle->state);
	}//end testSearchIndexSyncIndexKeepsWhatItWasGiven()

	public function testSearchIndexSyncSourcesKeepsWhatItWasGiven(): void {
		$platformDb = $this->createMock(\OCP\IDBConnection::class);
		$platformConfig = $this->createMock(\OCP\IConfig::class);
		$platform = new \OCA\OpenRegister\BackgroundJob\Support\SearchIndexSyncPlatform(db: $platformDb, config: $platformConfig);
		$indexStore = $this->createMock(\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore::class);
		$indexState = $this->createMock(\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexState::class);
		$index = new \OCA\OpenRegister\BackgroundJob\Support\SearchIndexSyncIndex(store: $indexStore, state: $indexState);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\SearchIndexSyncSources(platform: $platform, index: $index);

		$this->assertSame($platform, $bundle->platform);
		$this->assertSame($index, $bundle->index);
	}//end testSearchIndexSyncSourcesKeepsWhatItWasGiven()

	public function testPublishedDigestRecordsKeepsWhatItWasGiven(): void {
		$digests = $this->createMock(\OCA\OpenRegister\Db\FileDigestMapper::class);
		$service = $this->createMock(\OCA\OpenRegister\Service\File\PublishedDigestService::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\PublishedDigestRecords(digests: $digests, service: $service);

		$this->assertSame($digests, $bundle->digests);
		$this->assertSame($service, $bundle->service);
	}//end testPublishedDigestRecordsKeepsWhatItWasGiven()

	public function testPublishedDigestTargetsKeepsWhatItWasGiven(): void {
		$root = $this->createMock(\OCP\Files\IRootFolder::class);
		$objects = $this->createMock(\OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\PublishedDigestTargets(root: $root, objects: $objects);

		$this->assertSame($root, $bundle->root);
		$this->assertSame($objects, $bundle->objects);
	}//end testPublishedDigestTargetsKeepsWhatItWasGiven()

	public function testPublishedDigestSourcesKeepsWhatItWasGiven(): void {
		$recordsDigests = $this->createMock(\OCA\OpenRegister\Db\FileDigestMapper::class);
		$recordsService = $this->createMock(\OCA\OpenRegister\Service\File\PublishedDigestService::class);
		$records = new \OCA\OpenRegister\BackgroundJob\Support\PublishedDigestRecords(digests: $recordsDigests, service: $recordsService);
		$targetsRoot = $this->createMock(\OCP\Files\IRootFolder::class);
		$targetsObjects = $this->createMock(\OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface::class);
		$targets = new \OCA\OpenRegister\BackgroundJob\Support\PublishedDigestTargets(root: $targetsRoot, objects: $targetsObjects);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\PublishedDigestSources(records: $records, targets: $targets);

		$this->assertSame($records, $bundle->records);
		$this->assertSame($targets, $bundle->targets);
	}//end testPublishedDigestSourcesKeepsWhatItWasGiven()

	public function testSharerAccessSweepReadsKeepsWhatItWasGiven(): void {
		$folders = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ManagedFolderRootInterface::class);
		$objects = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\SharerAccessSweepReads(folders: $folders, objects: $objects);

		$this->assertSame($folders, $bundle->folders);
		$this->assertSame($objects, $bundle->objects);
	}//end testSharerAccessSweepReadsKeepsWhatItWasGiven()

	public function testSharerAccessSweepSourcesKeepsWhatItWasGiven(): void {
		$sharerAccess = $this->createMock(\OCA\OpenRegister\Service\Rbac\SharerFolderAccess::class);
		$readsFolders = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ManagedFolderRootInterface::class);
		$readsObjects = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface::class);
		$reads = new \OCA\OpenRegister\BackgroundJob\Support\SharerAccessSweepReads(folders: $readsFolders, objects: $readsObjects);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\SharerAccessSweepSources(sharerAccess: $sharerAccess, reads: $reads);

		$this->assertSame($sharerAccess, $bundle->sharerAccess);
		$this->assertSame($reads, $bundle->reads);
	}//end testSharerAccessSweepSourcesKeepsWhatItWasGiven()

	public function testAutoTransitionActorKeepsWhatItWasGiven(): void {
		$forwarded = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface::class);
		$userManager = $this->createMock(\OCP\IUserManager::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\AutoTransitionActor(forwarded: $forwarded, userManager: $userManager);

		$this->assertSame($forwarded, $bundle->forwarded);
		$this->assertSame($userManager, $bundle->userManager);
	}//end testAutoTransitionActorKeepsWhatItWasGiven()

	public function testAutoTransitionRunKeepsWhatItWasGiven(): void {
		$actorForwarded = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface::class);
		$actorUserManager = $this->createMock(\OCP\IUserManager::class);
		$actor = new \OCA\OpenRegister\BackgroundJob\Support\AutoTransitionActor(forwarded: $actorForwarded, userManager: $actorUserManager);
		$movesResolver = $this->createMock(\OCA\OpenRegister\Service\Deferral\DeferredEntryObjectResolverInterface::class);
		$movesEngine = $this->createMock(\OCA\OpenRegister\Service\Lifecycle\TransitionEngineInterface::class);
		$movesPass = $this->createMock(\OCA\OpenRegister\Service\Lifecycle\AutoTransitionPassInterface::class);
		$moves = new \OCA\OpenRegister\BackgroundJob\Support\AutoTransitionServices(resolver: $movesResolver, engine: $movesEngine, pass: $movesPass);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\AutoTransitionRun(actor: $actor, moves: $moves);

		$this->assertSame($actor, $bundle->actor);
		$this->assertSame($moves, $bundle->moves);
	}//end testAutoTransitionRunKeepsWhatItWasGiven()

	public function testInstanceSetActorKeepsWhatItWasGiven(): void {
		$userManager = $this->createMock(\OCP\IUserManager::class);
		$userSession = $this->createMock(\OCP\IUserSession::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\InstanceSetActor(userManager: $userManager, userSession: $userSession);

		$this->assertSame($userManager, $bundle->userManager);
		$this->assertSame($userSession, $bundle->userSession);
	}//end testInstanceSetActorKeepsWhatItWasGiven()

	public function testInstanceSetRunKeepsWhatItWasGiven(): void {
		$jobs = $this->createMock(\OCA\OpenRegister\Service\Import\InstanceSetJobs::class);
		$actorUserManager = $this->createMock(\OCP\IUserManager::class);
		$actorUserSession = $this->createMock(\OCP\IUserSession::class);
		$actor = new \OCA\OpenRegister\BackgroundJob\Support\InstanceSetActor(userManager: $actorUserManager, userSession: $actorUserSession);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\InstanceSetRun(jobs: $jobs, actor: $actor);

		$this->assertSame($jobs, $bundle->jobs);
		$this->assertSame($actor, $bundle->actor);
	}//end testInstanceSetRunKeepsWhatItWasGiven()

	public function testTaskSubstitutionTasksKeepsWhatItWasGiven(): void {
		$tasks = $this->createMock(\OCA\OpenRegister\Db\TaskMapperInterface::class);
		$tasker = $this->createMock(\OCA\OpenRegister\Service\Task\TaskService::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\TaskSubstitutionTasks(tasks: $tasks, tasker: $tasker);

		$this->assertSame($tasks, $bundle->tasks);
		$this->assertSame($tasker, $bundle->tasker);
	}//end testTaskSubstitutionTasksKeepsWhatItWasGiven()

	public function testTaskSubstitutionSourcesKeepsWhatItWasGiven(): void {
		$tasksTasks = $this->createMock(\OCA\OpenRegister\Db\TaskMapperInterface::class);
		$tasksTasker = $this->createMock(\OCA\OpenRegister\Service\Task\TaskService::class);
		$tasks = new \OCA\OpenRegister\BackgroundJob\Support\TaskSubstitutionTasks(tasks: $tasksTasks, tasker: $tasksTasker);
		$jobs = $this->createMock(\OCP\BackgroundJob\IJobList::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\TaskSubstitutionSources(tasks: $tasks, jobs: $jobs);

		$this->assertSame($tasks, $bundle->tasks);
		$this->assertSame($jobs, $bundle->jobs);
	}//end testTaskSubstitutionSourcesKeepsWhatItWasGiven()

	public function testRelatedRetentionInputsKeepsWhatItWasGiven(): void {
		$lookupCatalog = $this->createMock(\OCA\OpenRegister\Db\SchemaCatalogInterface::class);
		$lookup = new \OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionLookup(catalog: $lookupCatalog);
		$rulesIndex = $this->createMock(\OCA\OpenRegister\Service\Archival\DependantRetentionIndexInterface::class);
		$rulesCalculator = $this->createMock(\OCA\OpenRegister\Service\Archival\ArchiveReferenceReaderInterface::class);
		$rulesRetention = $this->createMock(\OCA\OpenRegister\Service\RetentionServiceInterface::class);
		$rules = new \OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionRules(index: $rulesIndex, calculator: $rulesCalculator, retention: $rulesRetention);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionInputs(lookup: $lookup, rules: $rules);

		$this->assertSame($lookup, $bundle->lookup);
		$this->assertSame($rules, $bundle->rules);
	}//end testRelatedRetentionInputsKeepsWhatItWasGiven()

	public function testRelatedRetentionWorkKeepsWhatItWasGiven(): void {
		$inputslookupCatalog = $this->createMock(\OCA\OpenRegister\Db\SchemaCatalogInterface::class);
		$inputsLookup = new \OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionLookup(catalog: $inputslookupCatalog);
		$inputsrulesIndex = $this->createMock(\OCA\OpenRegister\Service\Archival\DependantRetentionIndexInterface::class);
		$inputsrulesCalculator = $this->createMock(\OCA\OpenRegister\Service\Archival\ArchiveReferenceReaderInterface::class);
		$inputsrulesRetention = $this->createMock(\OCA\OpenRegister\Service\RetentionServiceInterface::class);
		$inputsRules = new \OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionRules(index: $inputsrulesIndex, calculator: $inputsrulesCalculator, retention: $inputsrulesRetention);
		$inputs = new \OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionInputs(lookup: $inputsLookup, rules: $inputsRules);
		$objects = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionWork(inputs: $inputs, objects: $objects);

		$this->assertSame($inputs, $bundle->inputs);
		$this->assertSame($objects, $bundle->objects);
	}//end testRelatedRetentionWorkKeepsWhatItWasGiven()

	public function testDeferredObjectEventInputsKeepsWhatItWasGiven(): void {
		$lookupCatalog = $this->createMock(\OCA\OpenRegister\Db\SchemaCatalogInterface::class);
		$lookup = new \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventLookup(catalog: $lookupCatalog);
		$actorUserSession = $this->createMock(\OCP\IUserSession::class);
		$actorUserManager = $this->createMock(\OCP\IUserManager::class);
		$actor = new \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventActor(userSession: $actorUserSession, userManager: $actorUserManager);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventInputs(lookup: $lookup, actor: $actor);

		$this->assertSame($lookup, $bundle->lookup);
		$this->assertSame($actor, $bundle->actor);
	}//end testDeferredObjectEventInputsKeepsWhatItWasGiven()

	public function testDeferredObjectEventOutputsKeepsWhatItWasGiven(): void {
		$platformEventDispatcher = $this->createMock(\OCP\EventDispatcher\IEventDispatcher::class);
		$platformLogger = $this->createMock(\Psr\Log\LoggerInterface::class);
		$platform = new \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventPlatform(eventDispatcher: $platformEventDispatcher, logger: $platformLogger);
		$snapshots = $this->createMock(\OCA\OpenRegister\Db\MagicMapper\DeferredEventSnapshots::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventOutputs(platform: $platform, snapshots: $snapshots);

		$this->assertSame($platform, $bundle->platform);
		$this->assertSame($snapshots, $bundle->snapshots);
	}//end testDeferredObjectEventOutputsKeepsWhatItWasGiven()

	public function testDeferredObjectEventServicesKeepsWhatItWasGiven(): void {
		$inputslookupCatalog = $this->createMock(\OCA\OpenRegister\Db\SchemaCatalogInterface::class);
		$inputsLookup = new \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventLookup(catalog: $inputslookupCatalog);
		$inputsactorUserSession = $this->createMock(\OCP\IUserSession::class);
		$inputsactorUserManager = $this->createMock(\OCP\IUserManager::class);
		$inputsActor = new \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventActor(userSession: $inputsactorUserSession, userManager: $inputsactorUserManager);
		$inputs = new \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventInputs(lookup: $inputsLookup, actor: $inputsActor);
		$outputsplatformEventDispatcher = $this->createMock(\OCP\EventDispatcher\IEventDispatcher::class);
		$outputsplatformLogger = $this->createMock(\Psr\Log\LoggerInterface::class);
		$outputsPlatform = new \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventPlatform(eventDispatcher: $outputsplatformEventDispatcher, logger: $outputsplatformLogger);
		$outputsSnapshots = $this->createMock(\OCA\OpenRegister\Db\MagicMapper\DeferredEventSnapshots::class);
		$outputs = new \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventOutputs(platform: $outputsPlatform, snapshots: $outputsSnapshots);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventServices(inputs: $inputs, outputs: $outputs);

		$this->assertSame($inputs, $bundle->inputs);
		$this->assertSame($outputs, $bundle->outputs);
	}//end testDeferredObjectEventServicesKeepsWhatItWasGiven()

	public function testWebhookRetryServicesKeepsWhatItWasGiven(): void {
		$storesWebhookMapper = $this->createMock(\OCA\OpenRegister\Db\WebhookMapperInterface::class);
		$storesWebhookLogMapper = $this->createMock(\OCA\OpenRegister\Db\WebhookLogMapperInterface::class);
		$stores = new \OCA\OpenRegister\BackgroundJob\Support\WebhookDeliveryStores(webhookMapper: $storesWebhookMapper, webhookLogMapper: $storesWebhookLogMapper);
		$webhookService = $this->createMock(\OCA\OpenRegister\Service\WebhookService::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\WebhookRetryServices(stores: $stores, webhookService: $webhookService);

		$this->assertSame($stores, $bundle->stores);
		$this->assertSame($webhookService, $bundle->webhookService);
	}//end testWebhookRetryServicesKeepsWhatItWasGiven()

	public function testWebhookDeliveryServicesKeepsWhatItWasGiven(): void {
		$webhookMapper = $this->createMock(\OCA\OpenRegister\Db\WebhookMapperInterface::class);
		$webhookService = $this->createMock(\OCA\OpenRegister\Service\WebhookService::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\WebhookDeliveryServices(webhookMapper: $webhookMapper, webhookService: $webhookService);

		$this->assertSame($webhookMapper, $bundle->webhookMapper);
		$this->assertSame($webhookService, $bundle->webhookService);
	}//end testWebhookDeliveryServicesKeepsWhatItWasGiven()

	public function testConfigurationSyncSourcesKeepsWhatItWasGiven(): void {
		$recordsConfigurationMapper = $this->createMock(\OCA\OpenRegister\Db\ConfigurationMapperInterface::class);
		$recordsConfigurationService = $this->createMock(\OCA\OpenRegister\Service\ConfigurationServiceInterface::class);
		$records = new \OCA\OpenRegister\Service\Config\ConfigurationRecords(configurationMapper: $recordsConfigurationMapper, configurationService: $recordsConfigurationService);
		$sourceFetchergitGithub = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\GitHub\GitHubFilesInterface::class);
		$sourceFetchergitGitlab = $this->createMock(\OCA\OpenRegister\Service\Configuration\GitLabFileReaderInterface::class);
		$sourceFetcherGit = new \OCA\OpenRegister\Service\Config\ConfigurationGitSources(github: $sourceFetchergitGithub, gitlab: $sourceFetchergitGitlab);
		$sourceFetcherHttpClient = $this->createMock(\GuzzleHttp\Client::class);
		$sourceFetcher = new \OCA\OpenRegister\Service\Config\ConfigurationSourceFetcher(git: $sourceFetcherGit, httpClient: $sourceFetcherHttpClient);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\ConfigurationSyncSources(records: $records, sourceFetcher: $sourceFetcher);

		$this->assertSame($records, $bundle->records);
		$this->assertSame($sourceFetcher, $bundle->sourceFetcher);
	}//end testConfigurationSyncSourcesKeepsWhatItWasGiven()

	public function testExternalGrantLapseSourcesKeepsWhatItWasGiven(): void {
		$schemas = $this->createMock(\OCA\OpenRegister\Db\SchemaMapperInterface::class);
		$notifier = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ExternalGrantLapseNotifierInterface::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\ExternalGrantLapseSources(schemas: $schemas, notifier: $notifier);

		$this->assertSame($schemas, $bundle->schemas);
		$this->assertSame($notifier, $bundle->notifier);
	}//end testExternalGrantLapseSourcesKeepsWhatItWasGiven()

	public function testDraftExpiryServicesKeepsWhatItWasGiven(): void {
		$expiry = $this->createMock(\OCA\OpenRegister\Service\Object\DraftExpiryInterface::class);
		$frame = $this->createMock(\OCA\OpenRegister\Service\Object\DraftRemovalFrameInterface::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\DraftExpiryServices(expiry: $expiry, frame: $frame);

		$this->assertSame($expiry, $bundle->expiry);
		$this->assertSame($frame, $bundle->frame);
	}//end testDraftExpiryServicesKeepsWhatItWasGiven()

	public function testExampleSetRunServicesKeepsWhatItWasGiven(): void {
		$service = $this->createMock(\OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface::class);
		$jobs = $this->createMock(\OCP\BackgroundJob\IJobList::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\ExampleSetRunServices(service: $service, jobs: $jobs);

		$this->assertSame($service, $bundle->service);
		$this->assertSame($jobs, $bundle->jobs);
	}//end testExampleSetRunServicesKeepsWhatItWasGiven()

	public function testDbalIntrospectionServicesKeepsWhatItWasGiven(): void {
		$sources = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ConnectedSourcesInterface::class);
		$introspectionService = $this->createMock(\OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionServiceInterface::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\DbalIntrospectionServices(sources: $sources, introspectionService: $introspectionService);

		$this->assertSame($sources, $bundle->sources);
		$this->assertSame($introspectionService, $bundle->introspectionService);
	}//end testDbalIntrospectionServicesKeepsWhatItWasGiven()

	public function testRuleRunRetentionServicesKeepsWhatItWasGiven(): void {
		$runs = $this->createMock(\OCA\OpenRegister\Db\RuleRunMapperInterface::class);
		$recorder = $this->createMock(\OCA\OpenRegister\Service\Rules\RuleRunRecorderInterface::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\RuleRunRetentionServices(runs: $runs, recorder: $recorder);

		$this->assertSame($runs, $bundle->runs);
		$this->assertSame($recorder, $bundle->recorder);
	}//end testRuleRunRetentionServicesKeepsWhatItWasGiven()

	public function testFormUploadStoresKeepsWhatItWasGiven(): void {
		$uploads = $this->createMock(\OCA\OpenRegister\Service\Form\FormUploadStoreInterface::class);
		$keys = $this->createMock(\OCA\OpenRegister\Service\Form\FormIdempotencyStoreInterface::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\FormUploadStores(uploads: $uploads, keys: $keys);

		$this->assertSame($uploads, $bundle->uploads);
		$this->assertSame($keys, $bundle->keys);
	}//end testFormUploadStoresKeepsWhatItWasGiven()
}//end class
