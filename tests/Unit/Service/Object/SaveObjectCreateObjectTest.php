<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler;
use OCA\OpenRegister\Service\Object\SaveObject\FilePropertyHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectFileWrite;
use OCA\OpenRegister\Service\Object\SaveObject\LinkedEntityPropertyHandler;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RecordRetentionStampsInterface;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Service\TmloService;
use OCA\OpenRegister\Service\TranslationProjectionService;
use OCA\OpenRegister\Service\TranslationStatusService;
use OCA\OpenRegister\Tests\Support\AuditChangeCalls;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IURLGenerator;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;
use Stringable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards;

/**
 * What a create through SaveObject::saveObject() does around the insert: the
 * entity it prepares, the retention calls, the insert flags, the name cache,
 * the audit trail, the inverse relations and the outcome it reports.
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
#[UsesClass(\OCA\OpenRegister\Formats\UuidFormat::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectHandling::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectVersionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugBatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugClientValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugLog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceAdminBypass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AdminGate::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValueRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ObjectSourceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\SchemaPropertyDocument::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\CascadeRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\CascadeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\DefaultValueContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\EmptyValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\FolderBind::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\InverseRelationWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\InverseRelations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\InverseWriteBack::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\WriteBackTargets::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\NestedSaveTransaction::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectFileProperties::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectImage::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectPayload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectWriteTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\PropertyDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\RelationScanLevel::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\RelationScanner::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\LockTerms::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\SoftDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ClassificationFloorGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ImageObjectForm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Organisation\OrganisationAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Organisation\OrganisationFromProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\Retention\ExpiryDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChange::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\InlineComposition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitRevealRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RouteUrlTemplate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectCreation::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaDocumentMemo::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\OwnIdProperty::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveObjectWriting::class)]
final class SaveObjectCreateObjectTest extends TestCase {

	private const UUID = '44444444-4444-4444-4444-444444444444';

	/** @var list<mixed> */
	private array $trace = [];

	/**
	 * The cases.
	 *
	 * @return array<string, array>
	 */
	private static function cases(): array {
		return [
			'create' => ['args' => ['failIfExists' => true, '_owner' => 'alice']],
			'mapper took its update branch' => ['action' => 'update', 'session' => true, 'args' => ['_unowned' => true]],
			'session user owns the create' => ['session' => true, 'args' => []],
			'silent' => ['args' => ['silent' => true]],
			'audit off' => ['audit' => false, 'args' => []],
			'not persisted' => ['args' => ['persist' => false]],
			'file property stored' => ['data' => ['doc' => 'raw'], 'image' => 'file', 'args' => []],
			'file property, image not a file' => ['data' => ['doc' => 'raw'], 'image' => 'string', 'args' => []],
			'file write fails' => ['data' => ['doc' => 'raw'], 'fileFails' => true, 'args' => []],
		];
	}

	public function testEveryCaseMatchesTheGoldenRecordedOnTheOldCode(): void {
		$fixture = __DIR__ . '/fixtures/save-object-create-object-golden.json';
		$actual = [];
		foreach (self::cases() as $name => $case) {
			$actual[$name] = json_decode(json_encode($this->runCreate($case)), true);
		}

		if (getenv('UPDATE_GOLDEN') === '1') {
			file_put_contents($fixture, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
		}

		$expected = json_decode((string)file_get_contents($fixture), true);
		$this->assertSame(array_keys($expected), array_keys($actual));
		foreach ($expected as $name => $outcome) {
			$this->assertSame($outcome, $actual[$name], $name);
		}
	}

	/**
	 * Run one create and return what happened.
	 */
	private function runCreate(array $case): array {
		$this->trace = [];
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('things');
		$schema->setProperties(['title' => ['type' => 'string'], 'doc' => ['type' => ($case['image'] ?? 'file')]]);
		$schema->setConfiguration(['objectImageField' => 'doc']);

		$logger = new class extends AbstractLogger {
			/** @var list<string> */
			public array $lines = [];

			public function log($level, string|Stringable $message, array $context = []): void {
				$this->lines[] = $level . ': ' . $message;
			}
		};

		$handler = $this->handler(case: $case, logger: $logger);
		$args = $case['args'];
		try {
			$saved = $handler->saveObject(
			data: array_merge(['title' => 'new'], ($case['data'] ?? [])),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: self::UUID, policy: new SavePolicy(silent: ($args['silent'] ?? false), failIfExists: ($args['failIfExists'] ?? false)), actor: new SaveActor(owner: ($args['_owner'] ?? null), unowned: ($args['_unowned'] ?? false))),
			guards: new ObjectSaveGuards(rbac: false, persist: ($args['persist'] ?? true))
		);
		} catch (\RuntimeException $e) {
			return ['trace' => $this->trace, 'thrown' => $e->getMessage()];
		}

		$outcome = (new \ReflectionClass(SaveObject::class))->getProperty('verdict')->getValue($handler)?->outcome;
		return [
			'trace' => $this->trace,
			'entity' => [
				'uuid' => $saved->getUuid(), 'register' => $saved->getRegister(), 'schema' => $saved->getSchema(),
				'folder' => $saved->getFolder(), 'owner' => $saved->getOwner(), 'organisation' => $saved->getOrganisation(),
				'createdSet' => $saved->getCreated() !== null, 'lastLog' => $saved->getLastLog(), 'description' => $saved->getDescription(),
			],
			'outcome' => $outcome,
			'log' => array_values(array_filter($logger->lines, static fn (string $l): bool => str_contains($l, 'updateInverseRelations'))),
		];
	}

	/**
	 * The handler with tracing doubles.
	 */
	private function handler(array $case, AbstractLogger $logger): SaveObject {
		$mapper = $this->createMock(MagicMapper::class);
		$mapper->method('find')->willThrowException(new DoesNotExistException('none'));
		$mapper->method('update')->willReturnCallback(function (ObjectEntity $entity): ObjectEntity {
			$this->trace[] = ['store', $entity->getObject(), $entity->getImage()];
			$stored = clone $entity;
			$stored->setDescription('stored again');
			return $stored;
		});
		$mapper->method('delete')->willReturnCallback(function (ObjectEntity $entity): ObjectEntity {
			$this->trace[] = ['delete', $entity->getUuid()];
			return $entity;
		});
		$files = $this->createMock(FilePropertyHandler::class);
		$files->method('isFileInSchema')->willReturnCallback(static fn ($schema, $propertyName): bool => $propertyName === 'doc');
		$files->method('handleFileProperty')->willReturnCallback(function (ObjectFileWrite $write, string $propertyName) use ($case): void {
			$this->trace[] = ['file', $propertyName, $write->data[$propertyName]];
			if (($case['fileFails'] ?? false) === true) {
				throw new \RuntimeException('disk full');
			}

			$write->data[$propertyName] = 42;
		});
		$unified = $this->createMock(MagicMapper::class);
		$unified->method('find')->willThrowException(new DoesNotExistException('none'));
		$unified->method('deferNextInsertAnnouncement')->willReturnCallback(function (): void {
			$this->trace[] = ['defer'];
		});
		$unified->method('insert')->willReturnCallback(function (ObjectEntity $entity, $register = null, $schema = null, bool $failIfExists = false): ObjectEntity {
			$this->trace[] = ['insert', $entity->getRegister(), $entity->getSchema(), $entity->getFolder(), $entity->getOwner(), $failIfExists];
			$entity->setName('Saved name');
			$entity->setOrganisation('org-9');
			$entity->setImage('img.png');
			return $entity;
		});
		// The created event is announced from here, so the trace shows whether the
		// create's audit row is written before any listener can save this object.
		$unified->method('announceDeferredInsert')->willReturnCallback(function (ObjectEntity $inserted): void {
			$this->trace[] = ['announce', $inserted->getUuid()];
		});
		$unified->method('getLastWriteAction')->willReturn($case['action'] ?? 'insert');
		$cache = $this->createMock(CacheHandler::class);
		$cache->method('setObjectName')->willReturnCallback(function (string $identifier, string $name, ?string $organisation = null): void {
			$this->trace[] = ['cacheName', $identifier, $name, $organisation];
		});
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRetentionSettingsOnly')->willReturn(['auditTrailsEnabled' => ($case['audit'] ?? true)]);
		$audit = $this->createMock(AuditTrailMapper::class);
		$audit->method('recordChange')->willReturnCallback(AuditChangeCalls::positional(function (?ObjectEntity $old = null, ?ObjectEntity $new = null, ?string $action = null): AuditTrail {
			$this->trace[] = ['audit', $old?->getUuid(), $new?->getUuid(), $action];
			return new class(['log' => 1]) extends AuditTrail {
				/**
				 * @param array<string, mixed> $serializedForm The serialized form.
				 */
				public function __construct(private readonly array $serializedForm) {
					parent::__construct();
				}

				/**
				 * The serialized form this double stands for.
				 *
				 * @return array
				 */
				public function jsonSerialize(): array {
					return $this->serializedForm;
				}
			};
		}));
		$retention = $this->createMock(RetentionServiceInterface::class);
		$retention->method('guardClassificationOverride')->willReturnCallback(function (Schema $schema, array $data): void {
			$this->trace[] = ['retentionGuard', $schema->getId(), array_key_exists('title', $data)];
		});
		$retention->method('applyArchivalMetadata')->willReturnCallback(function (ObjectEntity $object): ObjectEntity {
			$this->trace[] = ['archival'];
			$object->setDescription('archived');
			return $object;
		});
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => ($id === RecordRetentionStampsInterface::class) ? $retention : throw new \RuntimeException('no ' . $id));
		$folders = $this->createMock(FolderManagementHandler::class);
		$translations = $this->createMock(TranslationHandler::class);
		$translations->method('normalizeTranslationsForSave')->willReturnCallback(static fn (array $objectData): array => $objectData);
		$session = $this->createMock(IUserSession::class);
		if (($case['session'] ?? false) === true) {
			$bob = $this->createMock(\OCP\IUser::class);
			$bob->method('getUID')->willReturn('bob');
			$session->method('getUser')->willReturn($bob);
		}
		$organisations = $this->createMock(OrganisationService::class);
		$organisations->method('getOrganisationForNewEntity')->willReturn('org-1');

		return new SaveObject(
			services: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectServices(
				persistence: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPersistence(
					mappers: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectMappers(
						catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->createMock(SchemaMapper::class), tables: $mapper),
						unifiedObjectMapper: $unified
					),
					records: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRecords(
						auditTrailMapper: $audit,
						settingsService: $settings,
						tmloService: $this->createMock(TmloService::class)
					),
					runtime: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRuntime(
						cacheHandler: $cache,
						container: $container
					)
				),
				handlers: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectHandlers(
					properties: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPropertyHandlers(
						metaHydrationHandler: $this->createMock(MetadataHydrationHandler::class),
						filePropertyHandler: $files,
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
					userSession: $session,
					urlGenerator: $this->createMock(IURLGenerator::class),
					logger: $logger
				),
				tenancy: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectTenancy(
					organisationService: $organisations
				)
			),
			propertyRbacHandler: $this->createMock(PropertyRbacHandler::class),
			permissionHandler: $this->createMock(PermissionHandler::class),
			folderManagementHandler: $folders
		);
	}

	/**
	 * The create's audit row is written BEFORE the created event is announced.
	 *
	 * A listener on that event may save the same object (an on-create flow step).
	 * Announced first, its update row took a lower id than the create row and the
	 * object's history opened with that update (buildiq REQ-BQRR-003). The
	 * announcement also has to happen when the create fails on its way there.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function testTheAuditRowIsWrittenBeforeTheCreatedEventIsAnnounced(): void {
		foreach (self::cases() as $name => $case) {
			$trace     = array_map(static fn (array $entry): string => (string) $entry[0], $this->runCreate($case)['trace']);
			$announced = array_search('announce', $trace, true);
			$inserted  = array_search('insert', $trace, true);
			if ($announced === false) {
				$this->assertFalse($inserted, $name . ': an insert must be announced');
				continue;
			}

			$audited = array_search('audit', $trace, true);
			if ($audited !== false) {
				$this->assertLessThan($announced, $audited, $name . ': the audit row must precede the announcement');
			}

			$this->assertNotFalse($inserted, $name . ': only an insert is announced');
			$this->assertLessThan($announced, $inserted, $name . ': the insert deferred its announcement');
			$this->assertSame($inserted - 1, array_search('defer', $trace, true), $name . ': the deferral is asked right before the insert');
		}
	}

	public function testTheFileStepWritesTheFileIdsBackIntoTheCallersData(): void {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(7);
		$schema->setProperties(['doc' => ['type' => 'file']]);
		$saved = new ObjectEntity();
		$saved->setUuid(self::UUID);
		$data = ['title' => 'new', 'doc' => 'raw'];

		FilePropertyCalls::processFilePropertiesWithRollback($this->handler(case: [], logger: new \Psr\Log\NullLogger()), [$saved, &$data, $register, $schema]);

		$this->assertSame(['title' => 'new', 'doc' => 42], $data);
	}
}

