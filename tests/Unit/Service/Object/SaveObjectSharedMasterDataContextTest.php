<?php

/**
 * Inside an organisation context the shared master data write guard runs
 * even when the caller passes `_multitenancy: false`, as the organisation
 * filter does.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\SharedMasterDataWriteException;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\FilePropertyHandler;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\OrganisationContext;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Service\SharedMasterDataService;
use OCP\IURLGenerator;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards;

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
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Exception\SharedMasterDataWriteException::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugBatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugClientValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugLog::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\TenantLogRedactor::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectVersionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ReferenceAdminBypass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AdminGate::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\NamedActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\Audit\SharedMasterDataRefusal::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\Audit\SharedMasterDataRefusalOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ObjectSourceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\DeclaredRow::class)]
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
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SharedWriteAttempt::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\LockTerms::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\SchemaPropertyDocument::class)]
#[UsesClass(\OCA\OpenRegister\Db\SoftDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\CascadeRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\DefaultValueContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\EmptyValues::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\FolderBind::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\InverseWriteBack::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\WriteBackTargets::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectPayload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\PropertyDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\RelationScanLevel::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\RelationScanner::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SelfSubmission::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SlugRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\TranslationScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ClassificationFloorGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ImageObjectForm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Organisation\OrganisationAnnotation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Organisation\OrganisationFromProperty::class)]
#[UsesClass(\OCA\OpenRegister\Service\Retention\ExpiryDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\InlineComposition::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RouteUrlTemplate::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectCreation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectEntityJson::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectSelfOverrides::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity\ObjectTransientFields::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaDocumentMemo::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\OwnIdProperty::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\SaveObjectWriting::class)]
class SaveObjectSharedMasterDataContextTest extends TestCase {

	/**
	 * How often the guard asked whether the resource is writable.
	 *
	 * @var integer
	 */
	private int $asked = 0;

	public function testASaveInsideAContextIsGuardedWithMultitenancyOff(): void {
		$handler = $this->handler();

		$this->expectException(SharedMasterDataWriteException::class);
		(new OrganisationContext())->run(
			'org-consumer',
			fn () => $handler->saveObject(data: ['name' => 'x'], options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->register(), schema: $this->schema())), guards: new ObjectSaveGuards(multitenancy: false))
		);
	}//end testASaveInsideAContextIsGuardedWithMultitenancyOff()

	public function testASaveOutsideAContextWithMultitenancyOffIsNotGuarded(): void {
		try {
			$this->handler()->saveObject(data: ['name' => 'x'], options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->register(), schema: $this->schema())), guards: new ObjectSaveGuards(multitenancy: false));
		} catch (SharedMasterDataWriteException $e) {
			self::fail('the guard must not run when the caller turned multitenancy off outside a context');
		} catch (Throwable $e) {
			// The doubles stop the save further on; only the guard matters here.
		}

		self::assertSame(0, $this->asked);
	}//end testASaveOutsideAContextWithMultitenancyOffIsNotGuarded()

	/**
	 * A SaveObject whose shared master data guard refuses every write.
	 *
	 * @return SaveObject
	 */
	private function handler(): SaveObject {
		$organisations = $this->createMock(OrganisationService::class);
		$organisations->method('getUserActiveOrganisations')->willReturn(['org-consumer']);

		$shares = $this->createMock(SharedMasterDataService::class);
		$shares->method('assertWritable')->willReturnCallback(
			function (): void {
				$this->asked++;
				throw new SharedMasterDataWriteException(holderUuid: 'org-holder');
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => ($id === SharedMasterDataService::class) ? $shares : throw new \RuntimeException('no '.$id)
		);

		return new SaveObject(
			services: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectServices(
				persistence: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPersistence(
					mappers: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectMappers(
						catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->createMock(SchemaMapper::class), tables: $this->createMock(MagicMapper::class)),
						unifiedObjectMapper: $this->createMock(MagicMapper::class)
					),
					records: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRecords(
						auditTrailMapper: $this->createMock(AuditTrailMapper::class),
						settingsService: $this->createMock(SettingsService::class),
						tmloService: $this->createMock(\OCA\OpenRegister\Service\TmloService::class)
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
					organisationService: $organisations
				)
			),
			propertyRbacHandler: $this->createMock(PropertyRbacHandler::class),
			permissionHandler: $this->createMock(\OCA\OpenRegister\Service\Object\PermissionHandler::class),
			folderManagementHandler: $this->createMock(\OCA\OpenRegister\Service\File\FolderManagementHandler::class)
		);
	}//end handler()

	/**
	 * The schema written to.
	 *
	 * @return Schema
	 */
	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(41);
		$schema->setSlug('product');

		return $schema;
	}//end schema()

	/**
	 * The register written to.
	 *
	 * @return Register
	 */
	private function register(): Register {
		$register = new Register();
		$register->setId(4);
		$register->setSlug('catalogue');

		return $register;
	}//end register()
}//end class
