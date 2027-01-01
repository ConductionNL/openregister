<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AfterCommitQueue;
use OCA\OpenRegister\Db\AuditTrail;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\ObjectExistsException;
use OCA\OpenRegister\Kernel\Contracts\CreateGuardInterface;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler;
use OCA\OpenRegister\Service\Object\SaveObject\FilePropertyHandler;
use OCA\OpenRegister\Service\Object\SaveObject\LinkedEntityPropertyHandler;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\Quality\UniqueHintChecker;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Service\TmloService;
use OCA\OpenRegister\Service\TranslationProjectionService;
use OCA\OpenRegister\Service\TranslationStatusService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IURLGenerator;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\CreateCandidate;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards;

/**
 * One transaction per object write: a persisting save runs in one
 * beginTransaction()/commit(), a failing later step rolls back the earlier
 * ones, and work queued for after the commit never runs for a rolled-back write.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveCallFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveCallStack::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceStrictness::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceEvents::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceExistence::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceFilterGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferencePropertyRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceText::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\RegisterReferenceLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ObjectExistsException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugBatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugClientValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugLog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ObjectSourceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\CreateCandidate::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\CascadeRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\NestedSaveTransaction::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectWriteTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveObjectHandlers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveObjectMappers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPersistence::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPropertyHandlers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRecords::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveObjectServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveObjectTenancy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveObjectValueHandlers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\TranslationScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyAccessRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyWriteCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\UniqueHintCandidate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\UniqueHintScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ClassificationFloorGuard::class)]
#[UsesClass(\OCA\OpenRegister\Db\AfterCommitQueue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectVersionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\CascadeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\DefaultValueContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\EmptyValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\FolderBind::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ImageObjectForm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\InverseRelationWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\InverseRelations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\InverseWriteBack::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\WriteBackTargets::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectFileProperties::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectPayload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\PropertyDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceAdminBypass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\RelationScanLevel::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\RelationScanner::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SelfSubmission::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SlugRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Organisation\OrganisationAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Organisation\OrganisationFromProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AdminGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Retention\ExpiryDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\SchemaPropertyDocument::class)]
#[UsesClass(\OCA\OpenRegister\Formats\UuidFormat::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\InlineComposition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RouteUrlTemplate::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectCreation::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaDocumentMemo::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\OwnIdProperty::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveObjectWriting::class)]
final class SaveObjectWriteTransactionTest extends TestCase {

	/** @var MagicMapper&MockObject */
	private $objectEntityMapper;

	/** @var MagicMapper&MockObject */
	private $unifiedObjectMapper;

	/** @var AuditTrailMapper&MockObject */
	private $auditTrailMapper;

	/** @var list<string> */
	private array $rows = [];

	/** @var list<list<string>> */
	private array $snapshots = [];

	/** @var list<string> */
	private array $log = [];

	private string $transactionSetting = '';

	private Register $register;

	private Schema $schema;

	protected function setUp(): void {
		parent::setUp();
		(new AfterCommitQueue())->reset();
		$this->objectEntityMapper = $this->createMock(MagicMapper::class);
		$this->unifiedObjectMapper = $this->createMock(MagicMapper::class);
		$this->auditTrailMapper = $this->createMock(AuditTrailMapper::class);

		$this->register = new Register();
		$this->register->setId(3);
		$this->schema = new Schema();
		$this->schema->setId(7);
		$this->schema->setSlug('things');
		$this->schema->setProperties(['name' => ['type' => 'string']]);

		$this->unifiedObjectMapper->method('insert')->willReturnCallback(function (ObjectEntity $entity): ObjectEntity {
			$this->rows[] = 'object';
			$this->log[] = 'insert';
			(new AfterCommitQueue())->defer(function (): void {
				$this->log[] = 'job';
			});
			$entity->setId(11);
			return $entity;
		});
		$this->unifiedObjectMapper->method('getLastWriteAction')->willReturn('create');
	}

	protected function tearDown(): void {
		(new AfterCommitQueue())->reset();
		parent::tearDown();
	}

	/**
	 * A connection whose transactions and savepoints restore the row list on rollback.
	 */
	private function connection(): IDBConnection {
		$db = $this->createMock(IDBConnection::class);
		$db->method('inTransaction')->willReturnCallback(fn (): bool => $this->snapshots !== []);
		$db->method('beginTransaction')->willReturnCallback(function (): void {
			$this->log[] = 'begin';
			$this->snapshots[] = $this->rows;
		});
		$db->method('commit')->willReturnCallback(function (): void {
			$this->log[] = 'commit';
			array_pop($this->snapshots);
		});
		$db->method('rollBack')->willReturnCallback(function (): void {
			$this->log[] = 'rollback';
			$this->rows = array_pop($this->snapshots);
		});

		return $db;
	}

	private function saveObject(bool $auditTrails = false): SaveObject {
		$translations = $this->createMock(TranslationHandler::class);
		$translations->method('normalizeTranslationsForSave')->willReturnCallback(
			static fn (array $objectData): array => $objectData
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('none'));
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRetentionSettingsOnly')->willReturn(['auditTrailsEnabled' => $auditTrails]);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($key === SaveObject::WRITE_TRANSACTION_SETTING ? $this->transactionSetting : $default)
		);

		return new SaveObject(
			services: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectServices(
				persistence: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPersistence(
					mappers: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectMappers(
						catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->createMock(SchemaMapper::class), tables: $this->objectEntityMapper),
						unifiedObjectMapper: $this->unifiedObjectMapper
					),
					records: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRecords(
						auditTrailMapper: $this->auditTrailMapper,
						settingsService: $settings,
						tmloService: $this->createMock(TmloService::class)
					),
					runtime: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRuntime(
						cacheHandler: $this->createMock(CacheHandler::class),
						container: $container
					)
				),
				handlers: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectHandlers(
					properties: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPropertyHandlers(
						metaHydrationHandler: $this->createMock(MetadataHydrationHandler::class),
						filePropertyHandler: $this->createMock(FilePropertyHandler::class),
						linkedEntityHandler: $this->createMock(LinkedEntityPropertyHandler::class),
						computedFieldHandler: $this->createMock(ComputedFieldHandler::class)
					),
					values: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectValueHandlers(
						translationHandler: $translations,
						sourceLanguages: $this->createMock(TranslationProjectionService::class),
						translationStatus: $this->createMock(TranslationStatusService::class)
					)
				),
				platform: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPlatform(
					userSession: $this->createMock(IUserSession::class),
					urlGenerator: $this->createMock(IURLGenerator::class),
					logger: $this->createMock(LoggerInterface::class),
					db: $this->connection()
				),
				tenancy: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectTenancy(
					organisationService: $this->createMock(OrganisationService::class),
					appConfig: $appConfig
				)
			),
			propertyRbacHandler: $this->createMock(PropertyRbacHandler::class),
			permissionHandler: $this->createMock(PermissionHandler::class),
			folderManagementHandler: $this->createMock(FolderManagementHandler::class)
		);
	}

	private function options(): ObjectSaveOptions {
		return new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->register, schema: $this->schema));
	}

	public function testACreateWithoutNestedObjectsCommitsOnceAndQueuesItsJobAfterTheCommit(): void {
		$this->saveObject()->saveObject(data: ['name' => 'New'], options: $this->options(), guards: new ObjectSaveGuards(rbac: false));

		$this->assertSame(['begin', 'insert', 'commit', 'job'], $this->log);
		$this->assertSame(['object'], $this->rows);
		$this->assertFalse((new AfterCommitQueue())->isOpen());
	}

	public function testAFailingLaterStepRollsBackTheInsertAndQueuesNoJob(): void {
		$this->auditTrailMapper->method('recordChange')->willThrowException(new RuntimeException('audit store down'));

		try {
			$this->saveObject(auditTrails: true)->saveObject(data: ['name' => 'New'], options: $this->options(), guards: new ObjectSaveGuards(rbac: false));
			$this->fail('The failing audit write must reach the caller.');
		} catch (RuntimeException $e) {
			$this->assertSame('audit store down', $e->getMessage());
		}

		$this->assertSame(['begin', 'insert', 'rollback'], $this->log);
		$this->assertSame([], $this->rows);
		$this->assertFalse((new AfterCommitQueue())->isOpen());
	}

	public function testANonPersistingSaveOpensNoTransaction(): void {
		$this->saveObject()->saveObject(data: ['name' => 'New'], options: $this->options(), guards: new ObjectSaveGuards(rbac: false, persist: false));

		$this->assertNotContains('begin', $this->log);
	}

	public function testTheSettingTurnsTheWriteTransactionOff(): void {
		$this->transactionSetting = '0';

		$this->saveObject()->saveObject(data: ['name' => 'New'], options: $this->options(), guards: new ObjectSaveGuards(rbac: false));

		$this->assertSame(['insert', 'job'], $this->log);
	}
}//end class
