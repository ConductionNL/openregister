<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use InvalidArgumentException;
use LogicException;
use OCA\OpenRegister\Kernel\Contracts\Core\Audit\SharedMasterDataRefusal;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\SharedMasterDataWriteException;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Kernel\Contracts\Core\ExpressionDefaultsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RecordRetentionStampsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\SaveVerdict;
use OCA\OpenRegister\Service\Object\SaveObject\CascadeRun;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectPayload;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveCall;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveFlags;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectWriteTarget;
use OCA\OpenRegister\Service\Object\SaveObject\SharedWriteAttempt;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Service\TenantLogRedactor;
use OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject\SaveLookupsAccess;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IURLGenerator;
use OCP\IUser;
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

/**
 * The defensive branches of SaveObject a full save rarely reaches: the shared
 * master data refusal record, the expression-defaults port, the nested table
 * heal, the preview guard, the translation lookup, the classification floor
 * reader, the archival fallback, computed fields and the hydration and
 * relation failures on create.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SaveObject::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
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
#[UsesClass(\OCA\OpenRegister\Db\Schema\SchemaPropertyDocument::class)]
#[UsesClass(\OCA\OpenRegister\Db\SoftDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Formats\UuidFormat::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectVersionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\CascadeRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\CascadeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ClassificationFloorGuard::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SlugRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\TranslationScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Organisation\OrganisationAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Organisation\OrganisationFromProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AdminGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Retention\ExpiryDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RouteUrlTemplate::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\NamedActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\Audit\SharedMasterDataRefusal::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\Audit\SharedMasterDataRefusalOptions::class)]
#[UsesClass(\OCA\OpenRegister\Exception\SharedMasterDataWriteException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ComputedPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SharedWriteAttempt::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationLimits::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationScale::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationClearances::class)]
#[UsesClass(\OCA\OpenRegister\Service\TenantLogRedactor::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ValidationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\CascadeItem::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\NestedHealTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectCreation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveFlags::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveVerdict::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\EnabledAnnotation::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaDocumentMemo::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveObjectWriting::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\ClassificationClearanceRules::class)]
final class SaveObjectDefensiveBranchesTest extends TestCase {

	private SaveObject $handler;

	/** @var MagicMapper&MockObject */
	private MagicMapper $tables;

	/** @var MagicMapper&MockObject */
	private MagicMapper $unified;

	/** @var SchemaMapper&MockObject */
	private SchemaMapper $schemaMapper;

	/** @var RegisterMapper&MockObject */
	private RegisterMapper $registerMapper;

	/** @var AuditTrailMapper&MockObject */
	private AuditTrailMapper $auditTrailMapper;

	/** @var IUserSession&MockObject */
	private IUserSession $userSession;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/** @var ComputedFieldHandler&MockObject */
	private ComputedFieldHandler $computed;

	/** @var MetadataHydrationHandler&MockObject */
	private MetadataHydrationHandler $hydration;

	/** @var TranslationHandler&MockObject */
	private TranslationHandler $translations;

	/**
	 * Build the handler; the container is optional so the port lookups can be driven.
	 *
	 * @param ContainerInterface|null $container The app container, or null for none.
	 *
	 * @return void
	 */
	private function build(?ContainerInterface $container = null): void {
		$this->tables = $this->createMock(MagicMapper::class);
		$this->unified = $this->createMock(MagicMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->auditTrailMapper = $this->createMock(AuditTrailMapper::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->computed = $this->createMock(ComputedFieldHandler::class);
		$this->hydration = $this->createMock(MetadataHydrationHandler::class);
		$this->translations = $this->createMock(TranslationHandler::class);

		$permissionHandler = $this->createMock(PermissionHandler::class);
		$permissionHandler->method('hasPermission')->willReturn(true);
		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('getAbsoluteURL')->willReturnArgument(0);

		$this->handler = new SaveObject(
			services: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectServices(
				persistence: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPersistence(
					mappers: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectMappers(
						catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->registerMapper, schemas: $this->schemaMapper, tables: $this->tables),
						unifiedObjectMapper: $this->unified
					),
					records: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRecords(
						auditTrailMapper: $this->auditTrailMapper,
						settingsService: $this->createMock(SettingsService::class),
						tmloService: $this->createMock(\OCA\OpenRegister\Service\TmloService::class)
					),
					runtime: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRuntime(
						cacheHandler: $this->createMock(CacheHandler::class),
						objectSourceRegistry: null,
						runContext: new \OCA\OpenRegister\Service\Flow\FlowRunContext(),
						container: $container
					)
				),
				handlers: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectHandlers(
					properties: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPropertyHandlers(
						metaHydrationHandler: $this->hydration,
						filePropertyHandler: $this->createMock(\OCA\OpenRegister\Service\Object\SaveObject\FilePropertyHandler::class),
						linkedEntityHandler: $this->createMock(\OCA\OpenRegister\Service\Object\SaveObject\LinkedEntityPropertyHandler::class),
						computedFieldHandler: $this->computed
					),
					values: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectValueHandlers(
						translationHandler: $this->translations,
						sourceLanguages: $this->createMock(\OCA\OpenRegister\Service\TranslationProjectionService::class),
						translationStatus: $this->createMock(\OCA\OpenRegister\Service\TranslationStatusService::class),
						fieldEncryption: null
					)
				),
				platform: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPlatform(
					userSession: $this->userSession,
					urlGenerator: $urlGenerator,
					logger: $this->logger,
					eventDispatcher: null
				),
				tenancy: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectTenancy(
					organisationService: $this->createMock(OrganisationService::class),
					groupManager: null,
					appConfig: null
				)
			),
			propertyRbacHandler: $this->createMock(PropertyRbacHandler::class),
			permissionHandler: $permissionHandler,
			folderManagementHandler: $this->createMock(\OCA\OpenRegister\Service\File\FolderManagementHandler::class)
		);
	}

	protected function setUp(): void {
		parent::setUp();
		$this->build();
	}

	/**
	 * Call a private method of the handler.
	 *
	 * @param string $name The method.
	 * @param mixed  ...$args The arguments, by name.
	 *
	 * @return mixed The method's return value.
	 */
	private function call(string $name, mixed ...$args): mixed {
		return (new ReflectionMethod(SaveObject::class, $name))->invoke($this->handler, ...$args);
	}

	/**
	 * Mark the handler as running a dry run.
	 *
	 * @return void
	 */
	private function preview(): void {
		$verdict = new SaveVerdict();
		$verdict->previewing = true;
		(new ReflectionProperty(SaveObject::class, 'verdict'))->setValue($this->handler, $verdict);
	}

	/**
	 * A register with an id.
	 *
	 * @param int $id The id.
	 *
	 * @return Register
	 */
	private static function register(int $id): Register {
		$register = new Register();
		$register->setId($id);
		$register->setSlug('reg-' . $id);
		return $register;
	}

	/**
	 * A schema with an id and properties.
	 *
	 * @param int   $id         The id.
	 * @param array $properties The properties.
	 *
	 * @return Schema
	 */
	private static function schema(int $id, array $properties = []): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug('schema-' . $id);
		$schema->setProperties($properties);
		return $schema;
	}

	/**
	 * A save call over a register, a schema and data.
	 *
	 * @param Register|null $register The register.
	 * @param Schema|null   $schema   The schema.
	 * @param array         $data     The data.
	 *
	 * @return ObjectSaveCall
	 */
	private static function saveCall(?Register $register, ?Schema $schema, array $data = []): ObjectSaveCall {
		$call = new ObjectSaveCall();
		$call->register = $register;
		$call->registerId = $register?->getId();
		$call->schema = $schema;
		$call->schemaId = $schema?->getId();
		$call->data = $data;
		$call->flags = new ObjectSaveFlags();
		return $call;
	}

	public function testARefusalRecordNamesTheSessionUserPseudonymously(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);

		$expected = (new TenantLogRedactor())->pseudonym(userId: 'alice');
		$this->auditTrailMapper->expects($this->once())
			->method('recordSharedMasterDataRefusal')
			->with(
				$this->callback(
					static fn (SharedMasterDataRefusal $refusal): bool => $refusal->options->actor->id === 'alice'
						&& $refusal->options->actor->name === $expected
						&& $refusal->holderOrganisation === 'holder-org'
						&& $refusal->sourceOrganisation === 'source-org'
				)
			);

		$this->call(
			'recordSharedMasterDataRefusal',
			new SharedMasterDataWriteException(holderUuid: 'holder-org'),
			new SharedWriteAttempt(target: new ObjectWriteTarget(registerId: 1, schemaId: 2, uuid: 'u-1'), sourceOrganisation: 'source-org')
		);
	}

	public function testAnAnonymousRefusalRecordCarriesTheTargetAndTheRedactedContext(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$this->auditTrailMapper->expects($this->once())
			->method('recordSharedMasterDataRefusal')
			->with(
				$this->callback(
					static fn (SharedMasterDataRefusal $refusal): bool => $refusal->options->actor->id === null
						&& $refusal->options->target->register === 1
						&& $refusal->options->target->schema === 2
						&& $refusal->options->target->objectUuid === 'u-1'
						&& $refusal->holderOrganisation === 'holder-org'
						&& $refusal->sourceOrganisation === ''
						&& $refusal->resourceType === 'schema'
						&& ($refusal->options->context['type'] ?? null) === 'shared_master_data_write_denied'
						&& ($refusal->options->context['resourceType'] ?? null) === 'schema'
				)
			);
		$this->logger->expects($this->atLeastOnce())->method('warning');

		$this->call(
			'recordSharedMasterDataRefusal',
			new SharedMasterDataWriteException(holderUuid: 'holder-org', resourceType: 'schema'),
			new SharedWriteAttempt(target: new ObjectWriteTarget(registerId: 1, schemaId: 2, uuid: 'u-1'), sourceOrganisation: null)
		);
	}

	public function testARefusalRecordTheAuditTrailCannotStoreIsLoggedNotThrown(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->auditTrailMapper->method('recordSharedMasterDataRefusal')->willThrowException(new \RuntimeException('db down'));

		$messages = [];
		$this->logger->method('warning')->willReturnCallback(
			static function (string $message) use (&$messages): void {
				$messages[] = $message;
			}
		);

		$this->call(
			'recordSharedMasterDataRefusal',
			new SharedMasterDataWriteException(holderUuid: 'holder-org'),
			new SharedWriteAttempt(target: new ObjectWriteTarget(registerId: 1, schemaId: 2, uuid: 'u-1'), sourceOrganisation: 'source-org')
		);

		$this->assertContains('[SaveObject] Could not record a shared master data refusal on the audit trail', $messages);
	}

	public function testAnExpressionDefaultsPortBoundToTheWrongClassIsALogicError(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ExpressionDefaultsInterface::class)->willReturn(new \stdClass());
		$this->build(container: $container);

		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('The expression defaults port is bound to stdClass');

		$this->handler->applyExpressionDefaults(schema: self::schema(1), data: ['a' => 1]);
	}

	public function testASaveWithoutASchemaIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('An object save names the schema it validates against');

		$this->handler->saveObject(data: ['a' => 1], options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 1, schema: null)));
	}

	public function testANestedSaveHealsItsOwnTableAndSkipsUnresolvableNestedTargets(): void {
		$this->schemaMapper->method('find')->willThrowException(new DoesNotExistException('none'));
		$this->schemaMapper->method('findAll')->willReturn([]);
		$this->registerMapper->method('find')->willThrowException(new DoesNotExistException('none'));
		$this->registerMapper->method('findAll')->willReturn([]);
		SaveLookupsAccess::set($this->handler, 'schemaReferenceCache', ['#/components/schemas/known' => '7']);

		$register = self::register(1);
		$schema = self::schema(
			2,
			[
				'plain' => 'not-a-definition',
				'title' => ['type' => 'string'],
				// A cascading property whose $ref is not a string: nothing to heal.
				'numbered' => ['type' => 'object', '$ref' => 42, 'inversedBy' => 'parent'],
				// A reference that resolves to no schema.
				'unknown' => ['type' => 'object', '$ref' => '#/components/schemas/unknown', 'inversedBy' => 'parent'],
				// A reference whose register cannot be loaded.
				'known' => ['type' => 'object', '$ref' => '#/components/schemas/known', 'register' => 99, 'inversedBy' => 'parent'],
			]
		);

		$this->tables->expects($this->once())
			->method('ensureTableForRegisterSchema')
			->with($register, $schema);

		$this->call('healWriteTables', self::saveCall($register, $schema, ['known' => ['name' => 'x'], 'title' => 't']));
	}

	public function testANestedTableHealWithoutRegisterHealsNothing(): void {
		$this->tables->expects($this->never())->method('ensureTableForRegisterSchema');

		$this->call('healNestedSaveTables', self::saveCall(null, self::schema(2)));
	}

	public function testANonArrayDefinitionDoesNotCascade(): void {
		$this->assertFalse($this->call('isCascadingDefinition', 'string'));
		$this->assertFalse($this->call('isCascadingDefinition', ['format' => 'uuid']));
		$this->assertTrue($this->call('isCascadingDefinition', ['type' => 'object', '$ref' => 'x', 'inversedBy' => 'p']));
	}

	public function testADryRunCannotPreviewAWriteToAnExternallyServedSchema(): void {
		$schema = $this->createMock(Schema::class);
		$schema->method('getObjectSource')->willReturn(['provider' => 'external']);
		$call = self::saveCall(self::register(1), null);
		$call->schema = $schema;
		$call->flags->persist = false;
		$call->flags->multitenancy = false;
		$this->preview();

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('A dry run cannot preview a write to a schema served from an external source.');

		$this->call('saveResolvedObject', $call);
	}

	public function testATranslationTargetWhoseStoredObjectCannotBeReadHasNoStoredData(): void {
		$this->translations->method('targetLanguage')->willReturn('nl');
		$this->translations->method('getTranslatableProperties')->willReturn(['title']);
		$this->tables->expects($this->once())->method('find')->willThrowException(new RuntimeException('db down'));

		$call = self::saveCall(self::register(1), self::schema(2));
		$call->uuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

		$this->assertSame([], $this->call('storedDataForTranslationTarget', $call));
	}

	public function testATranslationTargetReadsTheStoredObjectsData(): void {
		$uuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
		$this->translations->method('targetLanguage')->willReturn('nl');
		$this->translations->method('getTranslatableProperties')->willReturn(['title']);
		$stored = new ObjectEntity();
		$stored->setUuid($uuid);
		$stored->setObject(['title' => 'Hallo']);
		$this->tables->expects($this->once())->method('find')->willReturn($stored);

		$call = self::saveCall(self::register(1), self::schema(2));
		$call->uuid = $uuid;

		$this->assertSame(['id' => $uuid, 'title' => 'Hallo'], $this->call('storedDataForTranslationTarget', $call));
	}

	/**
	 * The lookup resolves an identifier by uuid, slug or id, so it can answer with
	 * another object; that object's languages are not the stored data of this save.
	 *
	 * @return void
	 */
	public function testAStoredObjectWithAnotherUuidIsNotTheTranslationTarget(): void {
		$this->translations->method('targetLanguage')->willReturn('nl');
		$this->translations->method('getTranslatableProperties')->willReturn(['title']);
		$other = new ObjectEntity();
		$other->setUuid('bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb');
		$other->setObject(['title' => ['nl' => 'Ander', 'en' => 'Other']]);
		$this->tables->expects($this->once())->method('find')->willReturn($other);

		$call = self::saveCall(self::register(1), self::schema(2));
		$call->uuid = 'AAAAAAAA-AAAA-4AAA-8AAA-AAAAAAAAAAAA';

		$this->assertSame([], $this->call('storedDataForTranslationTarget', $call));
	}

	/**
	 * The uuid comparison ignores case: an upper-case uuid on the call still reads the stored object.
	 *
	 * @return void
	 */
	public function testTheStoredObjectsUuidMatchesWhateverItsCase(): void {
		$this->translations->method('targetLanguage')->willReturn('nl');
		$this->translations->method('getTranslatableProperties')->willReturn(['title']);
		$stored = new ObjectEntity();
		$stored->setUuid('aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa');
		$stored->setObject(['title' => 'Hallo']);
		$this->tables->expects($this->once())->method('find')->willReturn($stored);

		$call = self::saveCall(self::register(1), self::schema(2));
		$call->uuid = 'AAAAAAAA-AAAA-4AAA-8AAA-AAAAAAAAAAAA';

		$this->assertSame('Hallo', $this->call('storedDataForTranslationTarget', $call)['title']);
	}

	/**
	 * A save without a target language reads the stored languages too, so a written-back value keeps them.
	 *
	 * @return void
	 */
	public function testASaveWithoutATargetLanguageReadsTheStoredLanguages(): void {
		$uuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
		$this->translations->method('targetLanguage')->willReturn(null);
		$this->translations->method('getTranslatableProperties')->willReturn(['title']);
		$stored = new ObjectEntity();
		$stored->setUuid($uuid);
		$stored->setObject(['title' => ['nl' => 'Ontvangen', 'en' => 'Received']]);
		$this->tables->expects($this->once())->method('find')->willReturn($stored);

		$call = self::saveCall(self::register(1), self::schema(2));
		$call->uuid = $uuid;

		$this->assertSame(['nl' => 'Ontvangen', 'en' => 'Received'], $this->call('storedDataForTranslationTarget', $call)['title']);
	}

	/**
	 * A schema without translatable properties costs no extra read.
	 *
	 * @return void
	 */
	public function testNoTranslatablePropertiesReadsNothing(): void {
		$this->translations->method('getTranslatableProperties')->willReturn([]);
		$this->tables->expects($this->never())->method('find');

		$call = self::saveCall(self::register(1), self::schema(2));
		$call->uuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

		$this->assertSame([], $this->call('storedDataForTranslationTarget', $call));
	}

	/**
	 * A schema whose classification floor sits on the referenced document type.
	 *
	 * @return Schema
	 */
	private static function floorSchema(): Schema {
		$schema = self::schema(3, ['vertrouwelijkheidaanduiding' => ['type' => 'string'], 'documentType' => ['type' => 'string']]);
		$schema->setConfiguration(
			[
				\OCA\OpenRegister\Service\Rbac\ClassificationScale::ANNOTATION => [
					'property' => 'vertrouwelijkheidaanduiding',
					'levels' => ['openbaar', 'intern', 'zaakvertrouwelijk', 'geheim'],
					'floor' => ['property' => 'minimum', 'sourceRelation' => 'documentType'],
				],
			]
		);
		return $schema;
	}

	public function testTheClassificationFloorIsReadFromTheReferencedObject(): void {
		$type = new ObjectEntity();
		$type->setObject(['minimum' => 'geheim']);
		$this->unified->expects($this->once())
			->method('find')
			->with('type-1', null, null, false, false)
			->willReturn($type);

		$this->expectException(ValidationException::class);
		$this->expectExceptionMessage('Classification "intern" is below the floor "geheim" for this object');

		$this->call('guardClassificationFloor', self::saveCall(null, self::floorSchema(), ['vertrouwelijkheidaanduiding' => 'intern', 'documentType' => 'type-1']));
	}

	public function testAnUnreadableReferencedFloorRefusesNothing(): void {
		$this->unified->expects($this->once())->method('find')->willThrowException(new DoesNotExistException('gone'));

		$this->assertNull(
			$this->call('guardClassificationFloor', self::saveCall(null, self::floorSchema(), ['vertrouwelijkheidaanduiding' => 'openbaar', 'documentType' => 'type-1']))
		);
	}

	public function testAFloorThatCannotBeReadForAnotherReasonRefusesTheSave(): void {
		$this->unified->expects($this->once())->method('find')->willThrowException(new RuntimeException('database gone'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('database gone');

		$this->call('guardClassificationFloor', self::saveCall(null, self::floorSchema(), ['vertrouwelijkheidaanduiding' => 'openbaar', 'documentType' => 'type-1']));
	}

	public function testArchivalMetadataThatFailsKeepsTheObjectAndLogs(): void {
		$retention = $this->createMock(RecordRetentionStampsInterface::class);
		$retention->expects($this->once())->method('guardClassificationOverride');
		$retention->method('applyArchivalMetadata')->willThrowException(new RuntimeException('no rules'));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): ?object => ($id === RecordRetentionStampsInterface::class ? $retention : null)
		);
		$this->build(container: $container);
		$this->logger->expects($this->once())->method('debug')->with('[SaveObject] Skipping archival metadata: no rules');

		$object = new ObjectEntity();
		$this->assertSame($object, $this->call('applyArchivalOnCreate', self::schema(2), $object));
	}

	public function testComputedFieldsAreEvaluatedOnSave(): void {
		$schema = self::schema(2, ['title' => ['type' => 'string']]);
		$this->computed->method('hasComputedProperties')->with($schema)->willReturn(true);
		$this->computed->expects($this->once())
			->method('evaluateComputedFields')
			->with(
				$this->callback(static fn (array $data): bool => ($data['title'] ?? null) === 'a'),
				$this->callback(static fn (\OCA\OpenRegister\Service\Object\SaveObject\ComputedPass $pass): bool => $pass->evaluateOn === 'save' && $pass->schema === $schema)
			)
			->willReturn(['title' => 'a', 'upper' => 'A']);
		$this->preview();

		$run = new CascadeRun();
		$run->parent = new ObjectEntity();
		$run->data = ['title' => 'a'];

		$this->assertSame(['title' => 'a', 'upper' => 'A'], $this->call('prepareCascadeData', $run, $schema));
	}

	public function testAHydrationFailureOnCreateNamesTheMismatch(): void {
		$this->hydration->method('hydrateObjectMetadata')->willThrowException(new \Exception('no such field'));
		$this->preview();

		$entity = new ObjectEntity();
		$entity->setRegister('1');
		$entity->setSchema('2');

		try {
			$this->call('prepareObjectForCreation', $entity, new \OCA\OpenRegister\Service\Object\SaveObject\ObjectCreation(schema: self::schema(2, ['title' => ['type' => 'string']]), payload: new ObjectPayload(data: ['title' => 'a']), flags: new ObjectSaveFlags()));
			$this->fail('A hydration failure must be rethrown.');
		} catch (\Exception $e) {
			$this->assertSame('Object metadata hydration failed: no such field. This indicates a mismatch between object data and schema configuration.', $e->getMessage());
			$this->assertSame('no such field', $e->getPrevious()?->getMessage());
		}
	}

	/**
	 * An update that merges translations finds its stored row once: the update reads the row the merge found (openregister#21028).
	 *
	 * @return void
	 */
	public function testATranslationSaveFindsTheStoredRowOnce(): void {
		$uuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
		$this->translations->method('targetLanguage')->willReturn('nl');
		$this->translations->method('getTranslatableProperties')->willReturn(['title']);
		$stored = new ObjectEntity();
		$stored->setUuid($uuid);
		$stored->setObject(['title' => 'Hallo']);
		$this->tables->expects($this->once())->method('find')->willReturn($stored);

		$call = self::saveCall(self::register(1), self::schema(2));
		$call->uuid = $uuid;

		$this->assertSame('Hallo', $this->call('storedDataForTranslationTarget', $call)['title']);
		$this->assertSame($stored, $this->call('findAndValidateExistingObject', $call));
	}

	/**
	 * A uuid that names no stored row is looked up once too: the update reads the miss and creates.
	 *
	 * @return void
	 */
	public function testAMissIsLookedUpOnce(): void {
		$this->translations->method('targetLanguage')->willReturn('nl');
		$this->translations->method('getTranslatableProperties')->willReturn(['title']);
		$this->tables->expects($this->once())->method('find')->willThrowException(new DoesNotExistException('gone'));

		$call = self::saveCall(self::register(1), self::schema(2));
		$call->uuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

		$this->assertSame([], $this->call('storedDataForTranslationTarget', $call));
		$this->assertNull($this->call('findAndValidateExistingObject', $call));
	}

	/**
	 * A lookup that failed for another reason is not kept: the update tries again, and its failure refuses the save.
	 *
	 * @return void
	 */
	public function testAFailedLookupIsTriedAgain(): void {
		$this->translations->method('targetLanguage')->willReturn('nl');
		$this->translations->method('getTranslatableProperties')->willReturn(['title']);
		$this->tables->expects($this->exactly(2))->method('find')->willThrowException(new RuntimeException('db down'));

		$call = self::saveCall(self::register(1), self::schema(2));
		$call->uuid = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';

		$this->assertSame([], $this->call('storedDataForTranslationTarget', $call));
		$this->expectException(RuntimeException::class);
		$this->call('findAndValidateExistingObject', $call);
	}
}
