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
 *
 * @covers \OCA\OpenRegister\Service\Object\SaveObject
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\SaveLookups
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\SaveCallFrame
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\SaveCallStack
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ReferenceStrictness
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\ReferenceEvents
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\ReferenceExistence
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ReferenceRefusals
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\ReferenceFilterGuard
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\ReferenceValidator
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\ReferencePropertyRun
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ReferenceText
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\RegisterReferenceLookup
 * @uses \OCA\OpenRegister\Formats\UuidFormat
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Db\ObjectHandling
 * @uses \OCA\OpenRegister\Db\Register
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Service\Object\DraftStatusPolicy
 * @uses \OCA\OpenRegister\Service\Object\ObjectVersionHandler
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugBatch
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugClientValue
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugLog
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugSource
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugStore
 * @uses \OCA\OpenRegister\Service\OrganisationContext
 * @uses \OCA\OpenRegister\Service\WritePhaseProbe
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ReferenceAdminBypass
 * @uses \OCA\OpenRegister\Service\Rbac\AdminGate
 * @uses   \OCA\OpenRegister\Db\SchemaCatalog
 * @uses   \OCA\OpenRegister\Db\Schema\ConfigurationEntryRules
 * @uses   \OCA\OpenRegister\Db\Schema\ConfigurationValidator
 * @uses   \OCA\OpenRegister\Db\Schema\ConfigurationValueRules
 * @uses   \OCA\OpenRegister\Db\Schema\ObjectSourceDeclaration
 * @uses   \OCA\OpenRegister\Db\Schema\SchemaPropertyDocument
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\SaveActor
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy
 * @uses   \OCA\OpenRegister\Service\AnonymousEvaluationContext
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\CascadeRules
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\CascadeRun
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\DefaultValueContext
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\EmptyValues
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\FolderBind
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\InverseRelationWrite
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\InverseRelations
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\InverseWriteBack
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\WriteBackTargets
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\NestedSaveTransaction
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\ObjectFileProperties
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\ObjectImage
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\ObjectPayload
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\ObjectWriteTarget
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\PropertyDefaults
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\RelationScanLevel
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\RelationScanner
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectHandlers
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectMappers
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPersistence
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPlatform
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPropertyHandlers
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRecords
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRuntime
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectServices
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectTenancy
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectValueHandlers
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\SelfSubmission
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\SlugRequest
 * @uses   \OCA\OpenRegister\Service\Object\TranslationScope
 * @uses   \OCA\OpenRegister\Service\SystemOperationContext
 * @uses   \OCA\OpenRegister\Db\LockTerms
 * @uses   \OCA\OpenRegister\Db\MagicMapper\StatisticsScope
 * @uses   \OCA\OpenRegister\Db\SoftDeletion
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ListQuery
 * @uses   \OCA\OpenRegister\Service\Object\PermissionCheckOptions
 * @uses \OCA\OpenRegister\Db\SchemaCatalog
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationEntryRules
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationValidator
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationValueRules
 * @uses \OCA\OpenRegister\Db\Schema\ObjectSourceDeclaration
 * @uses \OCA\OpenRegister\Db\Schema\SchemaPropertyDocument
 * @uses \OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget
 * @uses \OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions
 * @uses \OCA\OpenRegister\Kernel\Contracts\Value\SaveActor
 * @uses \OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\CascadeRules
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\CascadeRun
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\DefaultValueContext
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\EmptyValues
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\FolderBind
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\InverseRelationWrite
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\InverseRelations
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\InverseWriteBack
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectFileProperties
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectImage
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectPayload
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectWriteTarget
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\PropertyDefaults
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\RelationScanLevel
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\RelationScanner
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectHandlers
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectMappers
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPersistence
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPlatform
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPropertyHandlers
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRecords
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRuntime
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectServices
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectTenancy
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectValueHandlers
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\SelfSubmission
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\SlugRequest
 * @uses \OCA\OpenRegister\Service\Object\TranslationScope
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ClassificationFloorGuard
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ImageObjectForm
 * @uses \OCA\OpenRegister\Service\Rbac\ExplicitReveal
 * @uses \OCA\OpenRegister\Service\Organisation\OrganisationAnnotation
 * @uses \OCA\OpenRegister\Service\Organisation\OrganisationFromProperty
 * @uses \OCA\OpenRegister\Service\Retention\ExpiryDeclaration
 * @uses   \OCA\OpenRegister\Db\AuditTrail\AuditedChange
 * @uses \OCA\OpenRegister\Db\AuditTrail
 * @uses \OCA\OpenRegister\Db\Schema\InlineComposition
 * @uses \OCA\OpenRegister\Service\Rbac\ExplicitRevealRules
 * @uses \OCA\OpenRegister\Service\Object\RouteUrlTemplate
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectCreation
 * @uses   \OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards
 * @uses \OCA\OpenRegister\Contract\ObjectFindTarget
 * @uses \OCA\OpenRegister\Contract\ObjectSaveOptions
 * @uses \OCA\OpenRegister\Contract\SaveActor
 * @uses \OCA\OpenRegister\Contract\SavePolicy
 */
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

