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
 * @covers \OCA\OpenRegister\BackgroundJob\Support\SearchIndexSyncIndex
 * @covers \OCA\OpenRegister\BackgroundJob\Support\SearchIndexSyncSources
 * @covers \OCA\OpenRegister\BackgroundJob\Support\PublishedDigestWork
 * @covers \OCA\OpenRegister\BackgroundJob\Support\SharerAccessSweepSources
 * @covers \OCA\OpenRegister\BackgroundJob\Support\AutoTransitionRun
 * @covers \OCA\OpenRegister\BackgroundJob\Support\InstanceSetRun
 * @covers \OCA\OpenRegister\BackgroundJob\Support\TaskSubstitutionTasks
 * @covers \OCA\OpenRegister\BackgroundJob\Support\TaskSubstitutionSources
 * @covers \OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionInputs
 * @covers \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventInputs
 * @covers \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventServices
 * @covers \OCA\OpenRegister\BackgroundJob\Support\TranslationProjectionWork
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

	public function testSearchIndexSyncIndexKeepsWhatItWasGiven(): void {
		$store = $this->createMock(\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore::class);
		$state = $this->createMock(\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexState::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\SearchIndexSyncIndex(store: $store, state: $state);

		$this->assertSame($store, $bundle->store);
		$this->assertSame($state, $bundle->state);
	}//end testSearchIndexSyncIndexKeepsWhatItWasGiven()

	public function testSearchIndexSyncSourcesKeepsWhatItWasGiven(): void {
		$objectTables = new \OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexObjectTables(db: $this->createMock(\OCP\IDBConnection::class), config: $this->createMock(\OCP\IConfig::class), logger: $this->createMock(\Psr\Log\LoggerInterface::class));
		$indexStore = $this->createMock(\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore::class);
		$indexState = $this->createMock(\OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexState::class);
		$index = new \OCA\OpenRegister\BackgroundJob\Support\SearchIndexSyncIndex(store: $indexStore, state: $indexState);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\SearchIndexSyncSources(objectTables: $objectTables, index: $index);

		$this->assertSame($objectTables, $bundle->objectTables);
		$this->assertSame($index, $bundle->index);
	}//end testSearchIndexSyncSourcesKeepsWhatItWasGiven()

	public function testPublishedDigestWorkKeepsWhatItWasGiven(): void {
		$records = new \OCA\OpenRegister\Service\File\PublishedDigestRecords($this->createMock(\OCA\OpenRegister\Db\FileDigestMapper::class), $this->createMock(\OCP\Files\IRootFolder::class), $this->createMock(\OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface::class));
		$service = $this->createMock(\OCA\OpenRegister\Service\File\PublishedDigestService::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\PublishedDigestWork(records: $records, service: $service);

		$this->assertSame($records, $bundle->records);
		$this->assertSame($service, $bundle->service);
	}//end testPublishedDigestWorkKeepsWhatItWasGiven()

	public function testSharerAccessSweepSourcesKeepsWhatItWasGiven(): void {
		$runtime = new \OCA\OpenRegister\BackgroundJob\JobRuntime(time: $this->createMock(\OCP\AppFramework\Utility\ITimeFactory::class), logger: $this->createMock(\Psr\Log\LoggerInterface::class));
		$source = new \OCA\OpenRegister\BackgroundJob\Support\SharerViewSource(folders: $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ManagedFolderRootInterface::class), objects: $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface::class));
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\SharerAccessSweepSources(runtime: $runtime, source: $source);

		$this->assertSame($runtime, $bundle->runtime);
		$this->assertSame($source, $bundle->source);
	}//end testSharerAccessSweepSourcesKeepsWhatItWasGiven()

	public function testAutoTransitionRunKeepsWhatItWasGiven(): void {
		$forwarded = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ActorForwardedRunInterface::class);
		$moves = $this->instance(class: \OCA\OpenRegister\BackgroundJob\Support\AutoTransitionServices::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\AutoTransitionRun(forwarded: $forwarded, moves: $moves);

		$this->assertSame($forwarded, $bundle->forwarded);
		$this->assertSame($moves, $bundle->moves);
	}//end testAutoTransitionRunKeepsWhatItWasGiven()

	public function testInstanceSetRunKeepsWhatItWasGiven(): void {
		$jobs = $this->createMock(\OCA\OpenRegister\Service\Import\InstanceSetJobs::class);
		$actor = $this->instance(class: \OCA\OpenRegister\Service\Import\InstanceSetActor::class);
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
		$lookup = $this->instance(class: \OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionLookup::class);
		$rules = $this->instance(class: \OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionRules::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionInputs(lookup: $lookup, rules: $rules);

		$this->assertSame($lookup, $bundle->lookup);
		$this->assertSame($rules, $bundle->rules);
	}//end testRelatedRetentionInputsKeepsWhatItWasGiven()

	public function testDeferredObjectEventInputsKeepsWhatItWasGiven(): void {
		$lookup = $this->instance(class: \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventLookup::class);
		$actor = $this->instance(class: \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventActor::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventInputs(lookup: $lookup, actor: $actor);

		$this->assertSame($lookup, $bundle->lookup);
		$this->assertSame($actor, $bundle->actor);
	}//end testDeferredObjectEventInputsKeepsWhatItWasGiven()

	public function testDeferredObjectEventServicesKeepsWhatItWasGiven(): void {
		$inputs = $this->instance(class: \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventInputs::class);
		$platform = $this->instance(class: \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventPlatform::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\DeferredObjectEventServices(inputs: $inputs, platform: $platform);

		$this->assertSame($inputs, $bundle->inputs);
		$this->assertSame($platform, $bundle->platform);
	}//end testDeferredObjectEventServicesKeepsWhatItWasGiven()

	public function testTranslationProjectionWorkKeepsWhatItWasGiven(): void {
		$entries = $this->instance(class: \OCA\OpenRegister\BackgroundJob\Support\DeferredEntryObjects::class);
		$projection = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\TranslationProjectionInterface::class);
		$bundle = new \OCA\OpenRegister\BackgroundJob\Support\TranslationProjectionWork(entries: $entries, projection: $projection);

		$this->assertSame($entries, $bundle->entries);
		$this->assertSame($projection, $bundle->projection);
	}//end testTranslationProjectionWorkKeepsWhatItWasGiven()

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

	/**
	 * An instance of a collaborator the bundle only holds: a mock where the class allows one, else an
	 * instance built without its constructor (a final class), since the bundle never calls it.
	 *
	 * @param class-string $class The class.
	 */
	private function instance(string $class): object {
		$reflection = new \ReflectionClass($class);
		if ($reflection->isFinal() === false) {
			return $this->createMock($class);
		}

		return $reflection->newInstanceWithoutConstructor();
	}//end instance()
}//end class
