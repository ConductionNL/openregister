<?php

declare(strict_types=1);

/**
 * An update is not a duplicate of the object it updates (`configuration.unique`).
 *
 * A schema that names a unique field refused every update of an object that
 * kept its value. The check counts the stored objects holding the value, and
 * the object being updated is one of them, so the count was never zero. The
 * save knows which stored object it writes and names it to the check, which
 * leaves that one object out.
 *
 * The validator here is the real one. The mapper keeps rows in memory: its
 * count reads the unique value and the `ne` on `@self.uuid` the way the search
 * handler does, over every register of the schema, and its find is bound to
 * one register, as the real one is. Every allowance has its control: a value
 * another object holds stays refused.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @covers \OCA\OpenRegister\Service\ObjectService
 * @covers \OCA\OpenRegister\Service\Object\ValidateObject
 * @covers \OCA\OpenRegister\Service\Object\UniqueFieldScope
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Search\Db\ViewMapper;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\Object\AuditHandler;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\CascadingHandler;
use OCA\OpenRegister\Service\Object\DataManipulationHandler;
use OCA\OpenRegister\Service\Object\DeleteObject;
use OCA\OpenRegister\Service\Object\FacetHandler;
use OCA\OpenRegister\Service\Object\GetObject;
use OCA\OpenRegister\Service\Object\LockHandler;
use OCA\OpenRegister\Service\Object\MergeHandler;
use OCA\OpenRegister\Service\Object\MetadataHandler;
use OCA\OpenRegister\Service\Object\MigrationHandler;
use OCA\OpenRegister\Service\Object\PerformanceOptimizationHandler;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\QueryHandler;
use OCA\OpenRegister\Service\Object\RelationHandler;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Object\RevertHandler;
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObjects;
use OCA\OpenRegister\Service\Object\SearchQueryHandler;
use OCA\OpenRegister\Service\Object\UtilityHandler;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\Object\ValidationHandler;
use OCA\OpenRegister\Service\Object\ValidationLookups;
use OCA\OpenRegister\Service\Object\ValidationSchemaSource;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\SearchTrailService;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\ObjectServiceFactory;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\IAppContainer;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

class ObjectServiceUniqueFieldOnUpdateTest extends TestCase {

	private const REGISTER = 1;

	private const OTHER_REGISTER = 2;

	private const FIRST = '11111111-1111-4111-8111-111111111111';

	private const SECOND = '22222222-2222-4222-8222-222222222222';

	private MagicMapper&MockObject $objectMapper;

	/**
	 * An update that keeps its unique value passes: the object is not counted against itself.
	 *
	 * @return void
	 */
	public function testAnUpdateThatKeepsItsUniqueValueIsNotRefused(): void {
		$service = $this->service(rows: [self::row(uuid: self::FIRST, code: 'A-1')]);

		// The save already looks the stored object up for its draft check; the unique check adds no second lookup.
		$this->objectMapper->expects($this->once())->method('find');

		$this->validate(service: $service, object: ['code' => 'A-1', 'title' => 'Changed title'], uuid: self::FIRST);
	}//end testAnUpdateThatKeepsItsUniqueValueIsNotRefused()

	/**
	 * An update that names its status skips the draft check's lookup; the object is still not counted against itself.
	 *
	 * @return void
	 */
	public function testAnUpdateThatNamesItsStatusKeepsItsUniqueValue(): void {
		$service = $this->service(rows: [self::row(uuid: self::FIRST, code: 'A-1')]);

		$this->objectMapper->expects($this->once())->method('find');

		$this->validate(service: $service, object: ['@self' => ['status' => ObjectEntity::STATUS_ACTIVE], 'code' => 'A-1'], uuid: self::FIRST);
	}//end testAnUpdateThatNamesItsStatusKeepsItsUniqueValue()

	/**
	 * The control: an update that takes the value of another object is still refused.
	 *
	 * @return void
	 */
	public function testAnUpdateToAValueAnotherObjectHoldsIsRefused(): void {
		$service = $this->service(rows: [self::row(uuid: self::FIRST, code: 'A-1'), self::row(uuid: self::SECOND, code: 'B-2')]);

		$this->expectException(CustomValidationException::class);
		$this->expectExceptionMessage('Fields are not unique: code (values: code=B-2)');

		$this->validate(service: $service, object: ['code' => 'B-2'], uuid: self::FIRST);
	}//end testAnUpdateToAValueAnotherObjectHoldsIsRefused()

	/**
	 * The control: a create with a value a stored object holds is still refused.
	 *
	 * @return void
	 */
	public function testACreateWithATakenValueIsRefused(): void {
		$service = $this->service(rows: [self::row(uuid: self::FIRST, code: 'A-1')]);

		$this->expectException(CustomValidationException::class);
		$this->expectExceptionMessage('Fields are not unique: code (values: code=A-1)');

		$this->validate(service: $service, object: ['code' => 'A-1'], uuid: null);
	}//end testACreateWithATakenValueIsRefused()

	/**
	 * A create under a chosen uuid leaves nothing out, even when that uuid is the holder's in another register.
	 *
	 * The count spans every register of the schema. Naming the uuid of the
	 * object that holds the value elsewhere must not be a way to write a
	 * second holder here.
	 *
	 * @return void
	 */
	public function testAChosenUuidOfAHolderInAnotherRegisterLeavesNothingOut(): void {
		$service = $this->service(rows: [self::row(uuid: self::FIRST, code: 'A-1', register: self::OTHER_REGISTER)]);

		$this->expectException(CustomValidationException::class);
		$this->expectExceptionMessage('Fields are not unique: code (values: code=A-1)');

		$this->validate(service: $service, object: ['code' => 'A-1'], uuid: self::FIRST);
	}//end testAChosenUuidOfAHolderInAnotherRegisterLeavesNothingOut()

	/**
	 * An identifier that finds a stored object without being its uuid leaves nothing out.
	 *
	 * @return void
	 */
	public function testAnIdentifierThatIsNotTheStoredUuidLeavesNothingOut(): void {
		$service = $this->service(rows: [self::row(uuid: self::FIRST, code: 'A-1', slug: 'first')]);

		$this->expectException(CustomValidationException::class);
		$this->expectExceptionMessage('Fields are not unique: code (values: code=A-1)');

		$this->validate(service: $service, object: ['code' => 'A-1'], uuid: 'first');
	}//end testAnIdentifierThatIsNotTheStoredUuidLeavesNothingOut()

	/**
	 * A schema without a unique field costs an update no extra lookup.
	 *
	 * The one find left is the draft check's, which every update without a
	 * status in its payload already made.
	 *
	 * @return void
	 */
	public function testASchemaWithoutAUniqueFieldLooksNothingUp(): void {
		$service = $this->service(rows: [self::row(uuid: self::FIRST, code: 'A-1')], configuration: []);

		$this->objectMapper->expects($this->once())->method('find');
		$this->objectMapper->expects($this->never())->method('countAll');

		$this->validate(service: $service, object: ['code' => 'A-1'], uuid: self::FIRST);
	}//end testASchemaWithoutAUniqueFieldLooksNothingUp()

	/**
	 * Run the validation step of a save, as saveObject() does once it knows which object it writes.
	 *
	 * @param ObjectService        $service The service.
	 * @param array<string, mixed> $object  The object being written.
	 * @param string|null          $uuid    The identifier the write names, null on a create.
	 *
	 * @return void
	 */
	private function validate(ObjectService $service, array $object, ?string $uuid): void {
		(new ReflectionMethod(ObjectService::class, 'validateObjectIfRequired'))->invoke($service, $object, $uuid);
	}//end validate()

	/**
	 * One stored row.
	 *
	 * @param string      $uuid     Its uuid.
	 * @param string      $code     Its value of the unique field.
	 * @param int         $register The register it is stored in.
	 * @param string|null $slug     Its slug, when it has one.
	 *
	 * @return array{uuid: string, code: string, register: int, slug: ?string} The row.
	 */
	private static function row(string $uuid, string $code, int $register = self::REGISTER, ?string $slug = null): array {
		return ['uuid' => $uuid, 'code' => $code, 'register' => $register, 'slug' => $slug];
	}//end row()

	/**
	 * A service over in-memory rows, pointed at REGISTER and a schema that validates hard.
	 *
	 * @param array<int, array{uuid: string, code: string, register: int, slug: ?string}> $rows          The stored rows.
	 * @param array<string, mixed>                                                         $configuration The schema's configuration.
	 *
	 * @return ObjectService The service.
	 */
	private function service(array $rows, array $configuration = ['unique' => 'code']): ObjectService {
		$register = new Register();
		$register->setId(self::REGISTER);

		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('permit');
		$schema->setHardValidation(true);
		$schema->setProperties(['code' => ['type' => 'string'], 'title' => ['type' => 'string']]);
		$schema->setConfiguration($configuration);

		$this->objectMapper = $this->createMock(MagicMapper::class);
		$this->objectMapper->method('find')->willReturnCallback(
			static function (string|int $identifier, ?Register $register = null) use ($rows): ObjectEntity {
				foreach ($rows as $row) {
					if ($row['register'] === $register?->getId() && in_array($identifier, [$row['uuid'], $row['slug']], true) === true) {
						$stored = new ObjectEntity();
						$stored->setUuid($row['uuid']);
						$stored->setObject(['code' => $row['code']]);
						return $stored;
					}
				}

				throw new DoesNotExistException('Object not found');
			}
		);
		$this->objectMapper->method('countAll')->willReturnCallback(
			static fn (?array $_filters = null): int => count(
				array_filter(
					$rows,
					static fn (array $row): bool => $row['code'] === ($_filters['code'] ?? null)
						&& $row['uuid'] !== ($_filters['@self']['uuid']['ne'] ?? null)
				)
			)
		);

		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('getBaseUrl')->willReturn('http://localhost');
		$validator = new ValidateObject(
			schemas: new ValidationSchemaSource(
				config: $this->createMock(IAppConfig::class),
				schemaMapper: $this->createMock(SchemaMapper::class),
				urlGenerator: $urlGenerator
			),
			lookups: new ValidationLookups(objectMapper: $this->objectMapper, userManager: $this->createMock(IUserManager::class)),
			logger: $this->createMock(LoggerInterface::class)
		);

		$service = new ObjectService(...ObjectServiceFactory::args(
			$this->createMock(DataManipulationHandler::class),
			$this->createMock(DeleteObject::class),
			$this->createMock(GetObject::class),
			$this->createMock(PermissionHandler::class),
			$this->createMock(RenderObject::class),
			$this->createMock(SaveObject::class),
			$this->createMock(SaveObjects::class),
			$this->createMock(SearchQueryHandler::class),
			$validator,
			$this->createMock(LockHandler::class),
			$this->createMock(AuditHandler::class),
			$this->createMock(RelationHandler::class),
			$this->createMock(MergeHandler::class),
			$this->createMock(FacetHandler::class),
			$this->createMock(MetadataHandler::class),
			$this->createMock(PerformanceOptimizationHandler::class),
			$this->createMock(QueryHandler::class),
			$this->createMock(RevertHandler::class),
			$this->createMock(UtilityHandler::class),
			$this->createMock(ValidationHandler::class),
			$this->createMock(CascadingHandler::class),
			$this->createMock(MigrationHandler::class),
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(ViewMapper::class),
			$this->objectMapper,
			$this->createMock(FileService::class),
			$this->createMock(IUserSession::class),
			$this->createMock(SearchTrailService::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(IUserManager::class),
			$this->createMock(OrganisationService::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(CacheHandler::class),
			$this->createMock(SettingsService::class),
			$this->createMock(DateTimeNormalizer::class),
			$this->createMock(IAppContainer::class),
			$this->createMock(ObjectSourceRegistry::class)
		));
		$service->setRegister($register);
		$service->setSchema($schema);

		return $service;
	}//end service()
}//end class
