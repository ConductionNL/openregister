<?php

/**
 * OpenRegister - the archive and freeze write guard.
 *
 * Pins the refusal an archived or frozen object answers a write with, at the
 * place the refusal actually lives: `SaveObject::saveObject()`. Asserting only
 * that `ObjectStateWriteException::archived()` builds a nice sentence would
 * prove the sentence and nothing about whether anything ever says it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\FreezeTerms;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\FilePropertyHandler;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\SettingsService;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

/**
 * The write guard for the archived and frozen states.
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
 * @covers \OCA\OpenRegister\Exception\ObjectStateWriteException
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Db\Register
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Service\OrganisationContext
 * @uses \OCA\OpenRegister\Service\Object\DraftStatusPolicy
 * @uses \OCA\OpenRegister\Service\Object\ObjectVersionHandler
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugBatch
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugClientValue
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugLog
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugSource
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugStore
 * @uses \OCA\OpenRegister\Service\OrganisationContext
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ReferenceAdminBypass
 * @uses \OCA\OpenRegister\Service\Rbac\AdminGate
 * @uses   \OCA\OpenRegister\Db\FreezeTerms
 * @uses   \OCA\OpenRegister\Db\SchemaCatalog
 * @uses   \OCA\OpenRegister\Db\Schema\ObjectSourceDeclaration
 * @uses   \OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization
 * @uses   \OCA\OpenRegister\Exception\ObjectStateMarker
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\SaveActor
 * @uses   \OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy
 * @uses   \OCA\OpenRegister\Service\AnonymousEvaluationContext
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\NestedSaveTransaction
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\ObjectWriteTarget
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
 * @uses   \OCA\OpenRegister\Service\Object\TranslationScope
 * @uses   \OCA\OpenRegister\Service\SystemOperationContext
 * @uses   \OCA\OpenRegister\Db\LockTerms
 * @uses   \OCA\OpenRegister\Db\MagicMapper\StatisticsScope
 * @uses   \OCA\OpenRegister\Db\Schema\SchemaPropertyDocument
 * @uses   \OCA\OpenRegister\Db\SoftDeletion
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ListQuery
 * @uses   \OCA\OpenRegister\Service\Object\ObjectUpdateOptions
 * @uses   \OCA\OpenRegister\Service\Object\PermissionCheckOptions
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\CascadeRun
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\DefaultValueContext
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\EmptyValues
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\FolderBind
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\InverseWriteBack
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\WriteBackTargets
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\ObjectPayload
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\PropertyDefaults
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\RelationScanLevel
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\RelationScanner
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\SelfSubmission
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\SlugRequest
 * @uses   \OCA\OpenRegister\Service\Object\SaveObject\UpdatePreparation
 * @uses   \OCA\OpenRegister\Service\Object\StoredObjectUpdate
 * @uses   \OCA\OpenRegister\Service\ProtectedCarryForward
 * @uses \OCA\OpenRegister\Db\FreezeTerms
 * @uses \OCA\OpenRegister\Db\SchemaCatalog
 * @uses \OCA\OpenRegister\Db\Schema\ObjectSourceDeclaration
 * @uses \OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization
 * @uses \OCA\OpenRegister\Exception\ObjectStateMarker
 * @uses \OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget
 * @uses \OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions
 * @uses \OCA\OpenRegister\Kernel\Contracts\Value\SaveActor
 * @uses \OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectWriteTarget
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
 * @uses \OCA\OpenRegister\Service\Object\TranslationScope
 * @uses \OCA\OpenRegister\Db\Schema\SchemaPropertyDocument
 * @uses \OCA\OpenRegister\Service\Object\ObjectUpdateOptions
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\CascadeRun
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\DefaultValueContext
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\EmptyValues
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\FolderBind
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\InverseWriteBack
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectPayload
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\PropertyDefaults
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\RelationScanLevel
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\RelationScanner
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\SelfSubmission
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\SlugRequest
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\UpdatePreparation
 * @uses \OCA\OpenRegister\Service\Object\StoredObjectUpdate
 * @uses \OCA\OpenRegister\Service\ProtectedCarryForward
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationEntryRules
 * @uses \OCA\OpenRegister\Db\Schema\ConfigurationValidator
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ClassificationFloorGuard
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ImageObjectForm
 * @uses \OCA\OpenRegister\Service\Organisation\OrganisationAnnotation
 * @uses \OCA\OpenRegister\Service\Organisation\OrganisationFromProperty
 * @uses \OCA\OpenRegister\Service\Retention\ExpiryDeclaration
 * @uses \OCA\OpenRegister\Db\Schema\InlineComposition
 * @uses \OCA\OpenRegister\Contract\ObjectFindTarget
 * @uses \OCA\OpenRegister\Contract\ObjectSaveOptions
 * @uses \OCA\OpenRegister\Contract\SaveActor
 * @uses \OCA\OpenRegister\Contract\SavePolicy
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 * @uses \OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards
 */
class SaveObjectArchiveGuardTest extends TestCase {

	private const UUID = 'obj-99999999-8888-7777-6666-555555555555';

	/**
	 * The mapper the guard reads the existing object from.
	 *
	 * @var MagicMapper|null
	 */
	private ?MagicMapper $mapper = null;

	/**
	 * Build a SaveObject whose `find()` answers with this object.
	 *
	 * @param ObjectEntity $existing The stored object the guard will inspect.
	 *
	 * @return SaveObject The handler under test.
	 */
	private function handler(ObjectEntity $existing): SaveObject {
		$this->mapper = $this->createMock(MagicMapper::class);
		$this->mapper->method('find')->willReturn($existing);

		return new SaveObject(
			services: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectServices(
				persistence: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPersistence(
					mappers: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectMappers(
						catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->createMock(SchemaMapper::class), tables: $this->mapper),
						unifiedObjectMapper: $this->createMock(MagicMapper::class)
					),
					records: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRecords(
						auditTrailMapper: $this->createMock(AuditTrailMapper::class),
						settingsService: $this->createMock(SettingsService::class),
						tmloService: $this->createMock(\OCA\OpenRegister\Service\TmloService::class)
					),
					runtime: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRuntime(
						cacheHandler: $this->createMock(CacheHandler::class)
					)
				),
				handlers: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectHandlers(
					properties: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPropertyHandlers(
						metaHydrationHandler: $this->createMock(MetadataHydrationHandler::class),
						filePropertyHandler: $this->createMock(FilePropertyHandler::class),
						linkedEntityHandler: $this->createMock(\OCA\OpenRegister\Service\Object\SaveObject\LinkedEntityPropertyHandler::class),
						computedFieldHandler: $this->createMock(\OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler::class)
					),
					values: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectValueHandlers(
						translationHandler: $this->createMock(\OCA\OpenRegister\Service\Object\TranslationHandler::class),
						sourceLanguages: $this->createMock(\OCA\OpenRegister\Service\TranslationProjectionService::class),
						translationStatus: $this->createMock(\OCA\OpenRegister\Service\TranslationStatusService::class)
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
			propertyRbacHandler: $this->createMock(PropertyRbacHandler::class),
			permissionHandler: $this->createMock(PermissionHandler::class),
			folderManagementHandler: $this->createMock(\OCA\OpenRegister\Service\File\FolderManagementHandler::class)
		);
	}//end handler()

	/**
	 * A session belonging to a named user.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUserSession The session.
	 */
	private function sessionFor(string $uid): IUserSession {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}//end sessionFor()

	/**
	 * A stored object with a title.
	 *
	 * @return ObjectEntity The object.
	 */
	private function storedObject(): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid(self::UUID);
		$object->setRegister('1');
		$object->setSchema('2');
		$object->setObject(['title' => 'Bouwvergunning']);

		return $object;
	}//end storedObject()

	/**
	 * A schema and register pair the save path can resolve.
	 *
	 * @return array{0: Schema, 1: Register} The pair.
	 */
	private function context(): array {
		$schema = new Schema();
		$schema->setId(2);
		$schema->setSlug('zaak');
		$schema->setTitle('Zaak');

		$register = new Register();
		$register->setId(1);
		$register->setSlug('zaken');

		return [$schema, $register];
	}//end context()

	/**
	 * An edit to an archived object is refused, and the refusal names the
	 * archive, the archiver and the date.
	 *
	 * @return void
	 */
	public function testWriteToAnArchivedObjectIsRefusedAndSaysWhy(): void {
		$object = $this->storedObject();
		$object->archive(userSession: $this->sessionFor(uid: 'anna'), reason: 'afgehandeld');

		[$schema, $register] = $this->context();

		$this->expectException(ObjectStateWriteException::class);
		$this->expectExceptionMessageMatches('/archived by anna/');

		try {
			$this->handler(existing: $object)->saveObject(
				data: ['title' => 'gewijzigd'],
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: self::UUID)
			);
		} finally {
			// The object is unchanged: the guard fires before anything is
			// written, which is what "the object is unchanged" has to mean.
			$this->assertSame('Bouwvergunning', $object->getObject()['title']);
		}
	}//end testWriteToAnArchivedObjectIsRefusedAndSaysWhy()

	/**
	 * The refusal carries the archiver and the time as data, not only inside
	 * the sentence, so a caller can render its own message.
	 *
	 * @return void
	 */
	public function testTheRefusalCarriesTheArchiverAndTheTime(): void {
		$object = $this->storedObject();
		$object->archive(userSession: $this->sessionFor(uid: 'anna'), reason: 'afgehandeld');

		$refusal = ObjectStateWriteException::archived($object);

		$this->assertSame('archived', $refusal->getState());
		$this->assertSame('anna', $refusal->getActor());
		$this->assertNotNull($refusal->getAt());
		$this->assertSame(409, ObjectStateWriteException::HTTP_STATUS);
	}//end testTheRefusalCarriesTheArchiverAndTheTime()

	/**
	 * An edit to a frozen object is refused too, and the refusal names the
	 * lifecycle state that froze it.
	 *
	 * A freeze declared by a state happens without anybody clicking anything,
	 * so a refusal that does not name the state reads as the system being
	 * broken rather than as the phase having closed.
	 *
	 * @return void
	 */
	public function testWriteToAFrozenObjectIsRefusedAndNamesTheState(): void {
		$object = $this->storedObject();
		$object->freezeWith(
			userSession: $this->sessionFor(uid: 'bert'),
			terms: new FreezeTerms(reason: 'fase afgesloten', state: 'in_bezwaar')
		);

		[$schema, $register] = $this->context();

		$this->expectException(ObjectStateWriteException::class);
		$this->expectExceptionMessageMatches('/frozen by bert.*in_bezwaar/');

		$this->handler(existing: $object)->saveObject(
			data: ['title' => 'gewijzigd'],
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: self::UUID)
		);
	}//end testWriteToAFrozenObjectIsRefusedAndNamesTheState()

	/**
	 * An object in neither state is not refused by this guard.
	 *
	 * The control. Without it, a guard that threw on every write would pass
	 * both tests above and be indistinguishable from one that works.
	 *
	 * @return void
	 */
	public function testAnOpenObjectIsNotRefusedByThisGuard(): void {
		$object = $this->storedObject();
		[$schema, $register] = $this->context();

		$refused = false;
		try {
			$this->handler(existing: $object)->saveObject(
				data: ['title' => 'gewijzigd'],
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: self::UUID)
			);
		} catch (ObjectStateWriteException $e) {
			$refused = true;
		} catch (\Throwable $e) {
			// The save path runs on far more collaborators than this test
			// wires, so it is expected to fail somewhere further down. What
			// matters here is only that it did not fail on the state guard.
			$refused = false;
		}

		$this->assertFalse($refused);
	}//end testAnOpenObjectIsNotRefusedByThisGuard()

	/**
	 * A preserved object is refused a content write when its schema offers the
	 * preservation regime, and the refusal names the state (REQ-APS-006).
	 *
	 * @return void
	 */
	public function testWriteToAPreservedObjectIsRefusedWhenTheSchemaOffersTheRegime(): void {
		$object = $this->storedObject();
		$object->setTmlo(['archiefstatus' => 'semi_statisch']);

		[$schema, $register] = $this->context();
		$schema->setConfiguration(['x-openregister-preserve' => ['enabled' => true]]);

		$this->expectException(ObjectStateWriteException::class);
		$this->expectExceptionMessageMatches('/preservation \(statisch\) regime/');

		try {
			$this->handler(existing: $object)->saveObject(
				data: ['title' => 'gewijzigd'],
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: self::UUID)
			);
		} finally {
			$this->assertSame('Bouwvergunning', $object->getObject()['title']);
		}
	}//end testWriteToAPreservedObjectIsRefusedWhenTheSchemaOffersTheRegime()

	/**
	 * A preserved object whose schema does NOT offer the regime is not refused
	 * by this guard: the regime is opt-in, so existing instances are unchanged.
	 *
	 * @return void
	 */
	public function testAPreservedObjectIsNotRefusedWhenTheSchemaDoesNotOfferTheRegime(): void {
		$object = $this->storedObject();
		$object->setTmlo(['archiefstatus' => 'semi_statisch']);

		[$schema, $register] = $this->context();

		$refusedByState = false;
		try {
			$this->handler(existing: $object)->saveObject(
				data: ['title' => 'gewijzigd'],
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: self::UUID)
			);
		} catch (ObjectStateWriteException $e) {
			$refusedByState = true;
		} catch (\Throwable $e) {
			$refusedByState = false;
		}

		$this->assertFalse($refusedByState, 'a schema without the annotation does not enforce preservation');
	}//end testAPreservedObjectIsNotRefusedWhenTheSchemaDoesNotOfferTheRegime()

	/**
	 * An object that is not preserved is not refused even when its schema
	 * offers the regime: only the state refuses, not the annotation.
	 *
	 * @return void
	 */
	public function testAnActiveObjectIsNotRefusedThoughTheSchemaOffersTheRegime(): void {
		$object = $this->storedObject();
		$object->setTmlo(['archiefstatus' => 'actief']);

		[$schema, $register] = $this->context();
		$schema->setConfiguration(['x-openregister-preserve' => ['enabled' => true]]);

		$refusedByState = false;
		try {
			$this->handler(existing: $object)->saveObject(
				data: ['title' => 'gewijzigd'],
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: self::UUID)
			);
		} catch (ObjectStateWriteException $e) {
			$refusedByState = true;
		} catch (\Throwable $e) {
			$refusedByState = false;
		}

		$this->assertFalse($refusedByState);
	}//end testAnActiveObjectIsNotRefusedThoughTheSchemaOffersTheRegime()
}//end class
