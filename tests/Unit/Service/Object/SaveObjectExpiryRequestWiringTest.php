<?php

/**
 * SaveObject resolves the retention service through its injected container, never the global server.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler;
use OCA\OpenRegister\Service\Object\SaveObject\FilePropertyHandler;
use OCA\OpenRegister\Service\Object\SaveObject\LinkedEntityPropertyHandler;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectPayload;
use OCA\OpenRegister\Service\Object\SaveObject\UpdatePreparation;
use OCA\OpenRegister\Kernel\Contracts\Core\ExpiryRequestInterface;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Service\TmloService;
use OCA\OpenRegister\Service\TranslationProjectionService;
use OCA\OpenRegister\Service\TranslationStatusService;
use OCP\IURLGenerator;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject\SaveLookupsAccess;

/**
 * SaveObject stamps a requested `@self.expires` through the Kernel port ExpiryRequestInterface,
 * which Compliance implements, on both the create and the update path.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
class SaveObjectExpiryRequestWiringTest extends TestCase {

	/** @var IURLGenerator&MockObject */
	private IURLGenerator $urlGenerator;

	/**
	 * Prepare the shared collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->urlGenerator->method('getAbsoluteURL')->willReturn('http://localhost/test');
		$this->urlGenerator->method('linkToRoute')->willReturn('/test');
	}//end setUp()

	/**
	 * Build a SaveObject with mocked collaborators and the given expiry port.
	 *
	 * @param ExpiryRequestInterface|null $expiry The port under test, or none.
	 *
	 * @return SaveObject
	 */
	private function buildHandler(?ExpiryRequestInterface $expiry): SaveObject {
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
						tmloService: $this->createMock(TmloService::class)
					),
					runtime: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectRuntime(
						cacheHandler: $this->createMock(CacheHandler::class),
						container: null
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
						translationHandler: $this->createMock(TranslationHandler::class),
						sourceLanguages: $this->createMock(TranslationProjectionService::class),
						translationStatus: $this->createMock(TranslationStatusService::class),
						optional: new \OCA\OpenRegister\Service\Object\SaveObject\OptionalValueSteps(expiry: $expiry)
					)
				),
				platform: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectPlatform(
					userSession: $this->createMock(IUserSession::class),
					urlGenerator: $this->urlGenerator,
					logger: $this->createMock(LoggerInterface::class)
				),
				tenancy: new \OCA\OpenRegister\Service\Object\SaveObject\SaveObjectTenancy(
					organisationService: $this->createMock(OrganisationService::class)
				)
			),
			propertyRbacHandler: $this->createMock(PropertyRbacHandler::class),
			permissionHandler: $this->createMock(PermissionHandler::class),
			folderManagementHandler: $this->createMock(FolderManagementHandler::class)
		);
	}//end buildHandler()

	/**
	 * A real schema without properties, as the creation path expects.
	 *
	 * @return Schema
	 */
	private function emptySchema(): Schema {
		$schema = new Schema();
		$schema->setId(1);
		$schema->setSlug('test');
		$schema->setProperties([]);
		return $schema;
	}//end emptySchema()

	/**
	 * Run the creation path for one object carrying the given `@self` block.
	 *
	 * @param SaveObject           $handler  The handler under test.
	 * @param Schema               $schema   The object's schema.
	 * @param array<string, mixed> $selfData The request's `@self` block.
	 *
	 * @return ObjectEntity
	 */
	private function create(SaveObject $handler, Schema $schema, array $selfData): ObjectEntity {
		$register = new Register();
		$register->setId(1);
		$register->setSlug('test');
		SaveLookupsAccess::set($handler, 'schemaCache', ['1' => $schema]);

		$call = new \OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveCall();
		$call->flags = new \OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveFlags();
		$call->registerId = 1;
		$call->schemaId = 1;
		$call->register = $register;
		$call->schema = $schema;
		$call->data = ['name' => 'Test'];
		$call->selfData = $selfData;
		$call->uuid = 'test-uuid-123';
		$call->flags->persist = false;
		$call->flags->silent = true;
		$call->flags->multitenancy = false;

		$method = new ReflectionMethod(SaveObject::class, 'handleObjectCreation');
		$method->setAccessible(true);
		return $method->invokeArgs($handler, [$call]);
	}//end create()

	/**
	 * A create hands the schema, the new object and the request's `@self` block to the port once.
	 *
	 * @return void
	 */
	public function testCreateAsksThePortToStampTheRequestedExpiry(): void {
		$schema = $this->emptySchema();
		$expiry = $this->createMock(ExpiryRequestInterface::class);
		$expiry->expects($this->once())
			->method('stampRequestedExpiry')
			->with(
				$this->identicalTo($schema),
				$this->isInstanceOf(ObjectEntity::class),
				$this->callback(static fn (array $self): bool => ($self['expires'] ?? null) === '2030-01-01T00:00:00+00:00')
			)
			->willReturnCallback(static function (Schema $schema, ObjectEntity $object): void {
				$object->setExpires(new \DateTime('2030-01-01T00:00:00+00:00'));
			});

		$result = $this->create($this->buildHandler($expiry), $schema, ['expires' => '2030-01-01T00:00:00+00:00']);

		$this->assertInstanceOf(ObjectEntity::class, $result);
		$this->assertSame('2030-01-01', $result->getExpires()?->format('Y-m-d'));
	}//end testCreateAsksThePortToStampTheRequestedExpiry()

	/**
	 * Without the port bound, a create still succeeds and stamps no expiry.
	 *
	 * @return void
	 */
	public function testCreateWithoutThePortStampsNoExpiry(): void {
		$result = $this->create($this->buildHandler(null), $this->emptySchema(), ['expires' => '2030-01-01T00:00:00+00:00']);

		$this->assertInstanceOf(ObjectEntity::class, $result);
		$this->assertNull($result->getExpires());
	}//end testCreateWithoutThePortStampsNoExpiry()

	/**
	 * An update hands the stored object and the request's `@self` block to the port once.
	 *
	 * @return void
	 */
	public function testUpdateAsksThePortToStampTheRequestedExpiry(): void {
		$schema = $this->emptySchema();
		$stored = new ObjectEntity();
		$stored->setUuid('test-uuid-123');
		$selfData = ['expires' => '2031-06-30T00:00:00+00:00'];

		$expiry = $this->createMock(ExpiryRequestInterface::class);
		$expiry->expects($this->once())
			->method('stampRequestedExpiry')
			->with($this->identicalTo($schema), $this->identicalTo($stored), $selfData);

		$method = new ReflectionMethod(SaveObject::class, 'stampUpdateSelf');
		$method->setAccessible(true);
		$method->invoke(
			$this->buildHandler($expiry),
			new UpdatePreparation(existingObject: $stored, schema: $schema, payload: new ObjectPayload(data: [], selfData: $selfData))
		);
	}//end testUpdateAsksThePortToStampTheRequestedExpiry()
}//end class
