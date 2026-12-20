<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\RecordUpdate;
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
use OCA\OpenRegister\Service\Object\ObjectUpdateOptions;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\StoredObjectUpdate;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler;
use OCA\OpenRegister\Service\Object\SaveObject\FilePropertyHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectFileWrite;
use OCA\OpenRegister\Service\Object\SaveObject\LinkedEntityPropertyHandler;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\RetentionService;
use OCA\OpenRegister\Kernel\Contracts\Core\RecordRetentionStampsInterface;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Service\TmloService;
use OCA\OpenRegister\Service\TranslationProjectionService;
use OCA\OpenRegister\Service\TranslationStatusService;
use OCP\IURLGenerator;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * What SaveObject::updateObject() does around the write: the old object it
 * hands on, the retention recalculation, the audit trail, the file properties
 * it stores again, the image it clears and the inverse relations it starts.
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
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ReferenceAdminBypass
 * @uses \OCA\OpenRegister\Service\Rbac\AdminGate
 * @uses   \OCA\OpenRegister\Db\SchemaCatalog
 * @uses   \OCA\OpenRegister\Db\Schema\ConfigurationEntryRules
 * @uses   \OCA\OpenRegister\Db\Schema\ConfigurationValidator
 * @uses   \OCA\OpenRegister\Db\Schema\ConfigurationValueRules
 * @uses   \OCA\OpenRegister\Db\Schema\SchemaPropertyDocument
 * @uses   \OCA\OpenRegister\Service\AnonymousEvaluationContext
 * @uses   \OCA\OpenRegister\Service\Object\ObjectUpdateOptions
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
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\OutdatedTranslations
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
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\UpdatePreparation
 * @uses   \OCA\OpenRegister\Service\Object\StoredObjectUpdate
 * @uses   \OCA\OpenRegister\Service\ProtectedCarryForward
 * @uses   \OCA\OpenRegister\Service\RecordUpdate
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
 * @uses \OCA\OpenRegister\Db\Schema\SchemaPropertyDocument
 * @uses \OCA\OpenRegister\Service\Object\ObjectUpdateOptions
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
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\OutdatedTranslations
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
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\UpdatePreparation
 * @uses \OCA\OpenRegister\Service\Object\StoredObjectUpdate
 * @uses \OCA\OpenRegister\Service\ProtectedCarryForward
 * @uses \OCA\OpenRegister\Service\RecordUpdate
 * @uses \OCA\OpenRegister\Db\AuditTrail\AuditedChange
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ImageObjectForm
 * @uses \OCA\OpenRegister\Service\Rbac\ExplicitReveal
 * @uses \OCA\OpenRegister\Service\Organisation\OrganisationAnnotation
 * @uses \OCA\OpenRegister\Service\Organisation\OrganisationFromProperty
 * @uses \OCA\OpenRegister\Service\Retention\ExpiryDeclaration
 * @uses \OCA\OpenRegister\Db\AuditTrail
 * @uses \OCA\OpenRegister\Db\Schema\InlineComposition
 * @uses \OCA\OpenRegister\Service\Rbac\ExplicitRevealRules
 * @uses   \OCA\OpenRegister\Db\AuditTrail\AuditedChangeDetails
 */
final class SaveObjectUpdateObjectTest extends TestCase {

	/** @var list<mixed> */
	private array $trace = [];

	/**
	 * Run one updateObject() call and return what happened, step by step.
	 *
	 * @param array $case The case: data, silent, oldObject, audit, ids, imageType.
	 *
	 * @return array
	 */
	private function runUpdate(array $case): array {
		$this->trace = [];
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('docs');
		$schema->setProperties(['title' => ['type' => 'string'], 'doc' => ['type' => ($case['imageType'] ?? 'file')]]);
		$schema->setConfiguration(['objectImageField' => 'doc']);

		$existing = new ObjectEntity();
		$existing->setId(11);
		$existing->setUuid('11111111-1111-1111-1111-111111111111');
		$existing->setRegister('9');
		$existing->setSchema('7');
		$existing->setImage('img.png');
		$existing->setObject(['title' => 'old', 'kept' => 'yes']);

		$logger = new class extends AbstractLogger {
			/** @var list<string> */
			public array $lines = [];

			public function log($level, string|Stringable $message, array $context = []): void {
				$this->lines[] = $level . ': ' . $message;
			}
		};

		$handler = $this->handler(case: $case, register: $register, schema: $schema, logger: $logger);
		$old = null;
		if (($case['oldObject'] ?? false) === true) {
			$old = new ObjectEntity();
			$old->setUuid('11111111-1111-1111-1111-111111111111');
			$old->setObject(['title' => 'given old']);
		}

		$updated = $handler->updateObject(
			update: new StoredObjectUpdate(
				register: (($case['ids'] ?? false) === true) ? 3 : $register,
				schema: (($case['ids'] ?? false) === true) ? '7' : $schema,
				data: $case['data'],
				existingObject: $existing
			),
			options: new ObjectUpdateOptions(
				silent: ($case['silent'] ?? false),
				oldObject: $old,
				origin: ($case['origin'] ?? null),
				marks: ($case['marks'] ?? [])
			)
		);

		$lines = array_values(array_filter($logger->lines, static fn (string $l): bool => str_contains($l, 'updateInverseRelations') || str_contains($l, 'archive')));
		return [
			'trace' => $this->trace,
			'register' => $updated->getRegister(),
			'version' => $updated->getVersion(),
			'schema' => $updated->getSchema(),
			'updatedSet' => $updated->getUpdated() !== null,
			'image' => $updated->getImage(),
			'lastLog' => $updated->getLastLog(),
			'object' => $updated->getObject(),
			'log' => $lines,
		];
	}

	/**
	 * The handler with tracing doubles.
	 */
	private function handler(array $case, Register $register, Schema $schema, AbstractLogger $logger): SaveObject {
		$unified = $this->createMock(MagicMapper::class);
		$unified->method('update')->willReturnCallback(
			function (ObjectEntity $entity, $register = null, $schema = null, ?ObjectEntity $oldEntity = null): ObjectEntity {
				$this->trace[] = ['update', $entity->getRegister(), $entity->getSchema(), $entity->getObject(), $oldEntity?->getObject()];
				return $entity;
			}
		);
		$mapper = $this->createMock(MagicMapper::class);
		$mapper->method('update')->willReturnCallback(
			function (ObjectEntity $entity): ObjectEntity {
				$this->trace[] = ['store', $entity->getObject(), $entity->getImage()];
				return $entity;
			}
		);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturnCallback(function ($id) use ($register): Register {
			$this->trace[] = ['findRegister', $id];
			return $register;
		});
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturnCallback(function ($id) use ($schema): Schema {
			$this->trace[] = ['findSchema', $id];
			return $schema;
		});
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRetentionSettingsOnly')->willReturn(['auditTrailsEnabled' => ($case['audit'] ?? true)]);
		$audit = $this->createMock(AuditTrailMapper::class);
		$audit->method('recordChange')->willReturnCallback(function (\OCA\OpenRegister\Db\AuditTrail\AuditedChange $change): AuditTrail {
			// A plain edit (no origin, no markers) is the row the former positional call wrote.
			$plain = ($change->action === null && $change->details->marks === []);
			if ($plain === true) {
				$this->trace[] = ['audit', $change->old?->getObject(), $change->new?->getObject()];
			} else {
				$this->trace[] = ['recordChange', $change->action, $change->details->marks, $change->old?->getObject(), $change->new?->getObject()];
			}

			$logId = 2;
			if ($plain === true) {
				$logId = 1;
			}

			return new class(['log' => $logId]) extends AuditTrail {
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
		});
		$files = $this->createMock(FilePropertyHandler::class);
		$files->method('isFileInSchema')->willReturnCallback(static fn ($schema, $propertyName): bool => $propertyName === 'doc');
		$files->method('handleFileProperty')->willReturnCallback(function (ObjectFileWrite $write, string $propertyName): void {
			$this->trace[] = ['file', $propertyName, $write->data[$propertyName]];
			$write->data[$propertyName] = 42;
		});
		$retention = $this->createMock(RetentionService::class);
		$retention->method('recalculateActionDate')->willReturnCallback(function (RecordUpdate $update): ObjectEntity {
			$this->trace[] = ['retention', $update->previousData];
			return $update->object;
		});
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => ($id === RecordRetentionStampsInterface::class) ? $retention : throw new \RuntimeException('no ' . $id));

		return new SaveObject(
			services: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectServices(
				persistence: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPersistence(
					mappers: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectMappers(
						catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $registers, schemas: $schemas, tables: $mapper),
						unifiedObjectMapper: $unified
					),
					records: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRecords(
						auditTrailMapper: $audit,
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
						filePropertyHandler: $files,
						linkedEntityHandler: $this->createMock(LinkedEntityPropertyHandler::class),
						computedFieldHandler: $this->createMock(ComputedFieldHandler::class)
					),
					values: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectValueHandlers(
						translationHandler: $this->createMock(TranslationHandler::class),
						sourceLanguages: $this->createMock(TranslationProjectionService::class),
						translationStatus: $this->createMock(TranslationStatusService::class)
					)
				),
				platform: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPlatform(
					userSession: $this->createMock(IUserSession::class),
					urlGenerator: $this->createMock(IURLGenerator::class),
					logger: $logger
				),
				tenancy: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectTenancy(
					organisationService: $this->createMock(OrganisationService::class)
				)
			),
			propertyRbacHandler: $this->createMock(PropertyRbacHandler::class),
			permissionHandler: $this->createMock(PermissionHandler::class),
			folderManagementHandler: $this->createMock(FolderManagementHandler::class)
		);
	}

	/**
	 * The cases: a file update, a silent update with a given old object, ids with audit off, and an image field that is no file.
	 *
	 * @return array<string, array>
	 */
	private static function cases(): array {
		return [
			'file update' => ['data' => ['@self' => ['name' => 'n', 'version' => '9.0.0'], 'id' => 'zzz', 'title' => 'new', 'doc' => 'raw']],
			'silent with given old' => ['data' => ['title' => 'new'], 'silent' => true, 'oldObject' => true],
			'ids and audit off' => ['data' => ['title' => 'new', 'doc' => 'raw'], 'ids' => true, 'audit' => false],
			'image field not a file' => ['data' => ['title' => 'new', 'doc' => 'raw'], 'imageType' => 'string'],
		];
	}

	/**
	 * An update with origin `revert` writes one audit row under that action,
	 * carrying the point restored to, and no plain update row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/content-versioning/spec.md
	 */
	public function testARevertOriginIsAuditedAsARevertWithItsMarks(): void {
		$outcome = $this->runUpdate(
			case: [
				'data' => ['title' => 'then'],
				'origin' => 'revert',
				'marks' => ['revertedTo' => '1.0.1', 'revertedToVersion' => '1.0.1'],
			]
		);

		$audits = array_values(array_filter($outcome['trace'], static fn (array $step): bool => in_array($step[0], ['audit', 'recordChange'], true)));
		$this->assertSame(
			[['recordChange', 'revert', ['revertedTo' => '1.0.1', 'revertedToVersion' => '1.0.1'], ['id' => '11111111-1111-1111-1111-111111111111', 'title' => 'old', 'kept' => 'yes'], ['id' => '11111111-1111-1111-1111-111111111111', 'title' => 'then', 'doc' => null]]],
			$audits
		);
		$this->assertSame(['log' => 2], $outcome['lastLog']);
	}//end testARevertOriginIsAuditedAsARevertWithItsMarks()

	/**
	 * With audit trails off, an update with an origin writes no audit row either.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/content-versioning/spec.md
	 */
	public function testARevertOriginHonoursAuditTrailsOff(): void {
		$outcome = $this->runUpdate(case: ['data' => ['title' => 'then'], 'origin' => 'revert', 'audit' => false]);

		$audits = array_filter($outcome['trace'], static fn (array $step): bool => in_array($step[0], ['audit', 'recordChange'], true));
		$this->assertSame([], $audits);
	}//end testARevertOriginHonoursAuditTrailsOff()

	public function testEveryCaseMatchesTheGoldenRecordedOnTheOldCode(): void {
		$fixture = __DIR__ . '/fixtures/save-object-update-object-golden.json';
		$actual = [];
		foreach (self::cases() as $name => $case) {
			$actual[$name] = json_decode(json_encode($this->runUpdate($case)), true);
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
}
