<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use ErrorException;
use Exception;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\CreateCandidate;
use OCA\OpenRegister\Kernel\Contracts\CreateGuardInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\SaveVerdict;
use OCA\OpenRegister\Service\Object\SaveObject\CascadeRun;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler;
use OCA\OpenRegister\Service\Object\SaveObject\FilePropertyHandler;
use OCA\OpenRegister\Service\Object\SaveObject\LinkedEntityPropertyHandler;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Service\TmloService;
use OCA\OpenRegister\Service\TranslationProjectionService;
use OCA\OpenRegister\Service\TranslationStatusService;
use OCP\IURLGenerator;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards;

/**
 * The tails of SaveObject a plain save does not reach: the recorded duplicate
 * override, the verdict a dry run publishes for a create and an update, and
 * the relation-scan and sanitization failures that are rethrown with a hint.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\UpdatePreparation::class)]
#[UsesClass(\OCA\OpenRegister\Service\ProtectedCarryForward::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Db\AfterCommitQueue::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\NamedActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\Audit\SharedMasterDataRefusal::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\Audit\SharedMasterDataRefusalOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\LockTerms::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectHandling::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\InlineComposition::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ObjectSourceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\SchemaPropertyDocument::class)]
#[UsesClass(\OCA\OpenRegister\Db\SoftDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ObjectExistsException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\PropertyWriteNotAuthorizedException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\SharedMasterDataWriteException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Formats\UuidFormat::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\CreateCandidate::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectVersionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\CascadeItem::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\CascadeRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\CascadeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ClassificationFloorGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ComputedPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\DefaultValueContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\EmptyValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\FolderBind::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ImageObjectForm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\InverseRelationWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\InverseRelations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\InverseWriteBack::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\WriteBackTargets::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\NestedSaveTransaction::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectFileProperties::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectImage::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectPayload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugBatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugClientValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugLog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectWriteTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\PropertyDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceAdminBypass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceEvents::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceExistence::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceFilterGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferencePropertyRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceStrictness::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceText::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\RegisterReferenceLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\RelationScanLevel::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\RelationScanner::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveCallFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveCallStack::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveLookups::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SelfSubmission::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SharedWriteAttempt::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SlugRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\TranslationScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Organisation\OrganisationAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Organisation\OrganisationFromProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyAccessRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\PropertyWriteCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\UniqueHintCandidate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Quality\UniqueHintScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AdminGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationLimits::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationScale::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationClearances::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Retention\ExpiryDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\TenantLogRedactor::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RouteUrlTemplate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectCreation::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveVerdict::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\EnabledAnnotation::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaDocumentMemo::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\OwnIdProperty::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveObjectWriting::class)]
final class SaveObjectTailW12Test extends TestCase {

	private const UUID = 'dec9ac6e-a4fd-40fc-be5f-e7ef6e5defb4';

	/** @var MagicMapper&MockObject */
	private $objectEntityMapper;

	/** @var MagicMapper&MockObject */
	private $unifiedObjectMapper;

	/** @var array<string, object> */
	private array $services = [];

	private Register $register;

	private Schema $schema;

	protected function setUp(): void {
		parent::setUp();
		$this->objectEntityMapper = $this->createMock(MagicMapper::class);
		$this->unifiedObjectMapper = $this->createMock(MagicMapper::class);
		$this->unifiedObjectMapper->method('insert')->willReturnCallback(static function (ObjectEntity $entity): ObjectEntity {
			$entity->setId(11);
			return $entity;
		});
		$this->unifiedObjectMapper->method('getLastWriteAction')->willReturn('create');

		$this->register = new Register();
		$this->register->setId(3);
		$this->schema = new Schema();
		$this->schema->setId(7);
		$this->schema->setSlug('things');
		$this->schema->setProperties(['name' => ['type' => 'string']]);
	}

	/**
	 * The handler; with a relation-scan failure, scanForRelations() throws it.
	 *
	 * @param Exception|null $scanFailure The failure the relation scan throws, or null for the real scan.
	 *
	 * @return SaveObject
	 */
	private function saveObject(?Exception $scanFailure = null): SaveObject {
		$translations = $this->createMock(TranslationHandler::class);
		$translations->method('normalizeTranslationsForSave')->willReturnCallback(
			static fn (array $objectData): array => $objectData
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(function (string $id): object {
			if (isset($this->services[$id]) === false) {
				throw new RuntimeException('no ' . $id);
			}

			return $this->services[$id];
		});

		$args = [
			'services' => new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectServices(
				persistence: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPersistence(
					mappers: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectMappers(
						catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->createMock(SchemaMapper::class), tables: $this->objectEntityMapper),
						unifiedObjectMapper: $this->unifiedObjectMapper
					),
					records: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRecords(
						auditTrailMapper: $this->createMock(AuditTrailMapper::class),
						settingsService: $this->createMock(SettingsService::class),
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
					logger: $this->createMock(LoggerInterface::class)
				),
				tenancy: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectTenancy(
					organisationService: $this->createMock(OrganisationService::class)
				)
			),
			'propertyRbacHandler' => $this->createMock(PropertyRbacHandler::class),
			'permissionHandler' => $this->createMock(PermissionHandler::class),
			'folderManagementHandler' => $this->createMock(FolderManagementHandler::class),
		];

		if ($scanFailure === null) {
			return new SaveObject(...$args);
		}

		$handler = $this->getMockBuilder(SaveObject::class)
			->setConstructorArgs($args)
			->onlyMethods(['scanForRelations'])
			->getMock();
		$handler->method('scanForRelations')->willThrowException($scanFailure);
		return $handler;
	}

	private function options(?string $uuid = null): ObjectSaveOptions {
		return new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->register, schema: $this->schema), uuid: $uuid);
	}

	private function stored(): ObjectEntity {
		$stored = new ObjectEntity();
		$stored->setId(11);
		$stored->setUuid(self::UUID);
		$stored->setRegister('3');
		$stored->setSchema('7');
		$stored->setObject(['name' => 'Stored']);
		return $stored;
	}

	private static function preview(SaveObject $handler): void {
		$verdict = new SaveVerdict();
		$verdict->previewing = true;
		(new ReflectionProperty(SaveObject::class, 'verdict'))->setValue($handler, $verdict);
	}

	private static function outcome(SaveObject $handler): ?string {
		return (new ReflectionProperty(SaveObject::class, 'verdict'))->getValue($handler)?->outcome;
	}

	public function testAnOverriddenDuplicateIsRecordedAgainstTheCreatedObject(): void {
		$matches = [['uuid' => 'dup-1', 'score' => 1.0]];
		$policy = $this->createMock(CreateGuardInterface::class);
		$policy->expects($this->once())->method('guardCreate')
			->with($this->callback(static fn (CreateCandidate $candidate): bool => $candidate->overrideRequested === false && $candidate->schema === 7))
			->willReturn($matches);
		$recorded = null;
		$policy->expects($this->once())->method('recordOverride')->willReturnCallback(
			static function (ObjectEntity $object, array $seen) use (&$recorded): void {
				$recorded = [$object, $seen];
			}
		);
		$this->services[CreateGuardInterface::class] = $policy;

		$created = $this->saveObject()->saveObject(data: ['name' => 'New'], options: $this->options(), guards: new ObjectSaveGuards(rbac: false));

		$this->assertSame($created, $recorded[0]);
		$this->assertSame(11, $created->getId());
		$this->assertSame($matches, $recorded[1]);
	}

	public function testANonPersistingCreateRecordsNoOverride(): void {
		$policy = $this->createMock(CreateGuardInterface::class);
		$policy->method('guardCreate')->willReturn([['uuid' => 'dup-1']]);
		$policy->expects($this->never())->method('recordOverride');
		$this->services[CreateGuardInterface::class] = $policy;

		$this->saveObject()->saveObject(data: ['name' => 'New'], options: $this->options(), guards: new ObjectSaveGuards(rbac: false, persist: false));
	}

	public function testADryRunCreatePublishesCreatedWithoutWriting(): void {
		$this->unifiedObjectMapper->expects($this->never())->method('insert');
		$handler = $this->saveObject();
		self::preview($handler);

		$prepared = $handler->saveObject(data: ['name' => 'New'], options: $this->options(), guards: new ObjectSaveGuards(rbac: false, persist: false));

		$this->assertSame('created', self::outcome($handler));
		$this->assertSame('New', $prepared->getObject()['name'] ?? null);
	}

	public function testANonPersistingCreateOutsideADryRunPublishesNoCreate(): void {
		$handler = $this->saveObject();

		$handler->saveObject(data: ['name' => 'New'], options: $this->options(), guards: new ObjectSaveGuards(rbac: false, persist: false));

		$this->assertNotSame('created', self::outcome($handler));
	}

	public function testADryRunUpdateThatChangesTheDataPublishesUpdated(): void {
		$this->objectEntityMapper->method('find')->willReturn($this->stored());
		$this->unifiedObjectMapper->method('find')->willReturn($this->stored());
		$this->unifiedObjectMapper->expects($this->never())->method('update');
		$handler = $this->saveObject();
		self::preview($handler);

		$handler->saveObject(data: ['name' => 'Changed'], options: $this->options(uuid: self::UUID), guards: new ObjectSaveGuards(rbac: false, persist: false));

		$this->assertSame('updated', self::outcome($handler));
	}

	public function testANonPersistingUpdateOutsideADryRunIsUnchanged(): void {
		$this->objectEntityMapper->method('find')->willReturn($this->stored());
		$this->unifiedObjectMapper->method('find')->willReturn($this->stored());
		$handler = $this->saveObject();

		$handler->saveObject(data: ['name' => 'Changed'], options: $this->options(uuid: self::UUID), guards: new ObjectSaveGuards(rbac: false, persist: false));

		$this->assertSame('unchanged', self::outcome($handler));
	}

	public function testARelationScanFailureOnCreateIsRethrownWithAHint(): void {
		$cause = new Exception('bad reference');

		try {
			$this->saveObject(scanFailure: $cause)->saveObject(data: ['name' => 'New'], options: $this->options(), guards: new ObjectSaveGuards(rbac: false, persist: false));
			$this->fail('A relation scan failure must be rethrown.');
		} catch (Exception $e) {
			$this->assertSame('Object relations processing failed: bad reference. This indicates invalid relation data or schema configuration problems.', $e->getMessage());
			$this->assertSame($cause, $e->getPrevious());
		}
	}

	public function testARelationScanFailureOnUpdateIsRethrownWithAHint(): void {
		$this->objectEntityMapper->method('find')->willReturn($this->stored());
		$this->unifiedObjectMapper->method('find')->willReturn($this->stored());
		$cause = new Exception('bad reference');

		try {
			$this->saveObject(scanFailure: $cause)->saveObject(data: ['name' => 'Changed'], options: $this->options(uuid: self::UUID), guards: new ObjectSaveGuards(rbac: false, persist: false));
			$this->fail('A relation scan failure must be rethrown.');
		} catch (Exception $e) {
			$this->assertSame('Object relations processing failed: bad reference. This indicates invalid relation data or schema configuration problems.', $e->getMessage());
			$this->assertSame($cause, $e->getPrevious());
		}
	}

	public function testASanitizationFailureIsRethrownWithAHint(): void {
		// A schema object whose properties are not a list: the sanitizer's loop
		// warns, and an error handler that promotes warnings (as a strict
		// runtime does) turns that into the failure the save rethrows.
		$schema = $this->createMock(Schema::class);
		$schema->method('getSchemaObject')->willReturn((object)['properties' => 5]);
		$schema->method('getSchemaArray')->willReturn(['properties' => 5]);
		$run = new CascadeRun();
		$run->parent = new ObjectEntity();
		$run->data = ['name' => 'x'];
		$handler = $this->saveObject();

		set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
			throw new ErrorException($message, 0, $severity, $file, $line);
		});
		try {
			(new ReflectionMethod(SaveObject::class, 'prepareCascadeData'))->invoke($handler, $run, $schema);
			$this->fail('A sanitization failure must be rethrown.');
		} catch (Exception $e) {
			$this->assertSame(
				'Object data sanitization failed: foreach() argument must be of type array|object, int given. This indicates invalid or corrupted object data that cannot be processed safely.',
				$e->getMessage()
			);
			$this->assertInstanceOf(ErrorException::class, $e->getPrevious());
		} finally {
			restore_error_handler();
		}
	}
}//end class
