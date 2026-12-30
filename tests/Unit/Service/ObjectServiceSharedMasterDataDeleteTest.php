<?php

declare(strict_types=1);

/**
 * A delete in a schema the caller's organisation only consumes is refused.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 * @license  EUPL-1.2
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Search\Db\ViewMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\SharedMasterDataWriteException;
use OCA\OpenRegister\Service\SharedMasterDataService;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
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
use OCA\OpenRegister\Kernel\Contracts\ObjectMigration;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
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
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use OCA\OpenRegister\Service\OrganisationContext;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\SearchTrailService;
use OCA\OpenRegister\Service\SettingsService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\IAppContainer;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUser;
use OCP\IUserSession;
use Opis\JsonSchema\ValidationResult;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\ObjectServiceFactory;

/**
 * Real ObjectService and SharedMasterDataService; the mapper finds the row, as the read filter
 * does for a consumer of shared master data, and the delete handler records what reaches it.
 */
#[CoversClass(\OCA\OpenRegister\Service\ObjectService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\AccessFlags::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\BulkCacheInvalidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectCacheInvalidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ReferencePreviewInvalidation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SavedObjectScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SavedScopeIds::class)]
#[UsesClass(\OCA\OpenRegister\Service\SharedMasterDataService::class)]
#[UsesClass(\OCA\OpenRegister\Exception\SharedMasterDataWriteException::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Search\Db\View::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectDeleteRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftStatusPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftCallerRule::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ObjectSourceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\DeclaredRow::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectAccessServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectAuthorisationServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectCallerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectHistoryServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectPlatformServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectQueryServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\SearchPeriod::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ReadScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectUpdateOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectReadServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectRemovalServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectRuntimeServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectSaveServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectSearchServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectShapingServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectStorageServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectWriteServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeletionOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeletionRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DraftSubject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeleteRowRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectMigration::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
class ObjectServiceSharedMasterDataDeleteTest extends TestCase {

	/** @var MockObject&DeleteObject */
	private DeleteObject&MockObject $deleteHandler;

	/** @var MockObject&UtilityHandler */
	private UtilityHandler&MockObject $utility;

	/** @var MockObject&MigrationHandler */
	private MigrationHandler&MockObject $migrationHandler;

	/**
	 * The schema each delete right was asked of.
	 *
	 * @var list<int|null>
	 */
	private array $rightsAskedOf = [];

	/**
	 * Whether a row's schema can be found.
	 */
	private bool $schemaResolves = true;

	/**
	 * Whether the caller's organisations can be found.
	 */
	private bool $organisationsResolve = true;

	/**
	 * A service acting for these organisations, with schema 2 or register 10 shared.
	 *
	 * @param list<string> $organisations The caller's active organisations.
	 * @param array        $declarations  The share declarations.
	 *
	 * @return ObjectService
	 */
	private function service(array $organisations, array $declarations): ObjectService {
		$this->deleteHandler = $this->createMock(DeleteObject::class);
		$this->utility = $this->createMock(UtilityHandler::class);
		$this->utility->method('normalizeEntity')->willReturnCallback(
			static fn (mixed $entity, string $type): Register|Schema|null => match (true) {
				$entity === 'gone' => null,
				$type === 'register' => self::register((int)$entity),
				default => self::schema((int)$entity),
			}
		);
		$this->migrationHandler = $this->createMock(MigrationHandler::class);
		$connection = $this->createMock(IDBConnection::class);
		$shares = new SharedMasterDataService($connection);
		// The declarations are memoised per connection; seed this connection's.
		$memo = (new ReflectionClass(SharedMasterDataService::class))->getProperty('declarationMemo');
		$byConnection = ($memo->getValue() ?? new \WeakMap());
		$byConnection[$connection] = $declarations;
		$memo->setValue(null, $byConnection);
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id) => $id === SharedMasterDataService::class ? $shares : null
		);
		$orgs = $organisations;
		$organisations = $this->createMock(OrganisationService::class);
		$organisations->method('getUserActiveOrganisations')->willReturnCallback(
			function () use ($orgs): array {
				if ($this->organisationsResolve === false) {
					throw new \RuntimeException('no session');
				}

				return $orgs;
			}
		);
		$session = $this->createMock(IUserSession::class);
		$permissions = $this->createMock(PermissionHandler::class);
		$this->rightsAskedOf = [];
		$permissions->method('checkPermission')->willReturnCallback(
			function (Schema $schema): void {
				$this->rightsAskedOf[] = $schema->getId();
			}
		);
		$permissions->method('filterUuidsForPermissions')->willReturnArgument(0);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('find')->willReturnCallback(
			function (int|string $id): Schema {
				if ($this->schemaResolves === false) {
					throw new DoesNotExistException('gone');
				}

				return self::schema((int)$id);
			}
		);
		$registers = $this->createMock(RegisterMapper::class);
		$registers->method('find')->willReturnCallback(static fn (int|string $id): Register => self::register((int)$id));
		$mapper = $this->createMock(MagicMapper::class);
		$mapper->method('findStoredAcrossAllMagicTablesIncludingDeleted')->willReturnCallback(
			static fn (array $uuids): array => array_map(self::row(...), $uuids)
		);
		$mapper->method('find')->willReturnCallback(
			static fn (string|int $identifier): ObjectEntity => self::row((string)$identifier)
		);

		return new ObjectService(...ObjectServiceFactory::args(
			$this->createMock(DataManipulationHandler::class),
			$this->deleteHandler,
			$this->createMock(GetObject::class),
			$permissions,
			$this->createMock(RenderObject::class),
			$this->createMock(SaveObject::class),
			$this->createMock(SaveObjects::class),
			$this->createMock(SearchQueryHandler::class),
			$this->createMock(ValidateObject::class),
			$this->createMock(LockHandler::class),
			$this->createMock(AuditHandler::class),
			$this->createMock(RelationHandler::class),
			$this->createMock(MergeHandler::class),
			$this->createMock(FacetHandler::class),
			$this->createMock(MetadataHandler::class),
			$this->createMock(PerformanceOptimizationHandler::class),
			$this->createMock(QueryHandler::class),
			$this->createMock(RevertHandler::class),
			$this->utility,
			$this->createMock(ValidationHandler::class),
			$this->createMock(CascadingHandler::class),
			$this->migrationHandler,
			$registers,
			$schemas,
			$this->createMock(ViewMapper::class),
			$mapper,
			$this->createMock(FileService::class),
			$session,
			$this->createMock(SearchTrailService::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(IUserManager::class),
			$organisations,
			$this->createMock(LoggerInterface::class),
			$this->createMock(CacheHandler::class),
			$this->createMock(SettingsService::class),
			$this->createMock(DateTimeNormalizer::class),
			$container,
			$this->createMock(ObjectSourceRegistry::class)
		));
	}//end service()

	/**
	 * The holder's row, in register 10 and schema 2.
	 *
	 * @param string $uuid The row's uuid.
	 *
	 * @return ObjectEntity
	 */
	private static function row(string $uuid): ObjectEntity {
		$row = new ObjectEntity();
		$row->setUuid($uuid);
		$row->setOrganisation('org-holder');
		$row->setOwner('importer');
		$row->setRegister('10');
		$row->setSchema('2');

		return $row;
	}//end row()

	/**
	 * A register.
	 *
	 * @param int $id The register's id.
	 *
	 * @return Register
	 */
	private static function register(int $id): Register {
		$register = new Register();
		$register->setId($id);

		return $register;
	}//end register()

	/**
	 * A schema.
	 *
	 * @param int $id The schema's id.
	 *
	 * @return Schema
	 */
	private static function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug('schema' . $id);

		return $schema;
	}//end schema()

	/**
	 * Leave another call's register and schema on the service.
	 *
	 * @param ObjectService $service  The service.
	 * @param int           $register The register left behind.
	 * @param int           $schema   The schema left behind.
	 *
	 * @return void
	 */
	private static function leaveScope(ObjectService $service, int $register, int $schema): void {
		$class = new ReflectionClass(ObjectService::class);
		$class->getProperty('currentRegister')->setValue($service, self::register($register));
		$class->getProperty('currentSchema')->setValue($service, self::schema($schema));
	}//end leaveScope()

	/**
	 * Declarations with one shared table.
	 *
	 * @param string $table The shared table.
	 * @param int    $id    The shared row.
	 *
	 * @return array
	 */
	private static function shared(string $table, int $id): array {
		$declarations = [SharedMasterDataService::REGISTERS => [], SharedMasterDataService::SCHEMAS => []];
		$declarations[$table] = [['id' => $id, 'holder' => 'org-holder', 'consumers' => ['org-consumer'], 'title' => 'shared']];

		return $declarations;
	}//end shared()

	/**
	 * Delete a row of register 10, schema 2.
	 *
	 * @param ObjectService $service The service.
	 * @param bool          $flags   The rbac and multitenancy flags.
	 *
	 * @return void
	 */
	private static function delete(ObjectService $service, bool $flags = true): void {
		$register = new Register();
		$register->setId(10);
		$schema = new Schema();
		$schema->setId(2);
		$schema->setSlug('note');
		$service->deleteObject(deletion: new ObjectDeletion(uuid: 'holder-row', target: new ObjectFindTarget(register: $register, schema: $schema)), _rbac: $flags, _multitenancy: $flags);
	}//end delete()

	/**
	 * Move the row `holder-row` from one register and schema to another.
	 *
	 * @param ObjectService $service The service.
	 * @param array{0: int, 1: int} $from The source register and schema.
	 * @param array{0: int, 1: int} $to   The target register and schema.
	 *
	 * @return void
	 */
	private static function move(ObjectService $service, array $from, array $to): void {
		$service->migrate(
			migration: new ObjectMigration(
				source: new RegisterSchemaRef(register: $from[0], schema: $from[1]),
				target: new RegisterSchemaRef(register: $to[0], schema: $to[1]),
				objectIds: ['holder-row'],
				mapping: []
			)
		);
	}//end move()

	public function testAConsumerOfASharedSchemaMayNotMoveRowsOutOfIt(): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::SCHEMAS, 2));
		$this->migrationHandler->expects($this->never())->method('migrateObjects');

		$this->expectException(SharedMasterDataWriteException::class);
		self::move($service, [10, 2], [11, 3]);
	}

	public function testAConsumerOfASharedRegisterMayNotMoveRowsIntoIt(): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::REGISTERS, 10));
		$this->migrationHandler->expects($this->never())->method('migrateObjects');

		$this->expectException(SharedMasterDataWriteException::class);
		self::move($service, [11, 3], [10, 2]);
	}

	public function testAMoveIntoASharedSchemaUnderARegisterThatDoesNotResolveIsStillRefused(): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::SCHEMAS, 3));
		$this->migrationHandler->expects($this->never())->method('migrateObjects');

		$this->expectException(SharedMasterDataWriteException::class);
		$service->migrate(
			migration: new ObjectMigration(
				source: new RegisterSchemaRef(register: 10, schema: 2),
				target: new RegisterSchemaRef(register: 'gone', schema: 3),
				objectIds: ['holder-row'],
				mapping: []
			)
		);
	}

	public function testAMoveUnderATargetRegisterThatDoesNotResolveAsksTheShareOfNoRegister(): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::REGISTERS, 0));
		$this->migrationHandler->expects($this->once())->method('migrateObjects')->willReturn(['success' => true, 'statistics' => [], 'details' => [], 'warnings' => [], 'errors' => []]);

		$service->migrate(
			migration: new ObjectMigration(
				source: new RegisterSchemaRef(register: 10, schema: 2),
				target: new RegisterSchemaRef(register: 'gone', schema: 3),
				objectIds: ['holder-row'],
				mapping: []
			)
		);
	}

	public function testTheHolderMayMoveRows(): void {
		$service = $this->service(['org-holder'], self::shared(SharedMasterDataService::SCHEMAS, 2));
		$this->migrationHandler->expects($this->once())->method('migrateObjects')->willReturn(['success' => true, 'statistics' => [], 'details' => [], 'warnings' => [], 'errors' => []]);

		self::move($service, [10, 2], [11, 3]);
	}

	public function testAConsumerOfASharedSchemaMayNotDelete(): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::SCHEMAS, 2));
		$this->deleteHandler->expects($this->never())->method('deleteObject');

		$this->expectException(SharedMasterDataWriteException::class);
		self::delete($service);
	}

	public function testAConsumerOfASharedRegisterMayNotDelete(): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::REGISTERS, 10));
		$this->deleteHandler->expects($this->never())->method('deleteObject');

		$this->expectException(SharedMasterDataWriteException::class);
		self::delete($service);
	}

	public function testTheHolderMayDelete(): void {
		$service = $this->service(['org-holder'], self::shared(SharedMasterDataService::SCHEMAS, 2));
		$this->deleteHandler->expects($this->once())->method('deleteObject')->willReturn(true);

		self::delete($service);
	}

	public function testAnOrganisationOutsideTheShareIsNotAskedAboutIt(): void {
		$service = $this->service(['org-other'], self::shared(SharedMasterDataService::SCHEMAS, 2));
		$this->deleteHandler->expects($this->once())->method('deleteObject')->willReturn(true);

		self::delete($service);
	}

	public function testAnAdministratorWithTheFlagsOffIsNotKeptFromIt(): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::SCHEMAS, 2));
		$this->deleteHandler->expects($this->once())->method('deleteObject')->willReturn(true);

		self::delete($service, flags: false);
	}

	/**
	 * Calls without a scope, each way a consumer's delete can arrive at the row.
	 *
	 * @return array<string, array{string, int, int|null, int|null}>
	 */
	public static function unscopedConsumerCalls(): array {
		return [
			'no scope, schema shared'            => [SharedMasterDataService::SCHEMAS, 2, null, null],
			'no scope, register shared'          => [SharedMasterDataService::REGISTERS, 10, null, null],
			'another call\'s scope, schema shared'   => [SharedMasterDataService::SCHEMAS, 2, 11, 3],
			'another call\'s scope, register shared' => [SharedMasterDataService::REGISTERS, 10, 11, 3],
		];
	}//end unscopedConsumerCalls()

	#[DataProvider('unscopedConsumerCalls')]
	public function testAConsumerMayNotDeleteWithoutAScope(string $table, int $id, ?int $register, ?int $schema): void {
		$service = $this->service(['org-consumer'], self::shared($table, $id));
		if ($register !== null && $schema !== null) {
			self::leaveScope($service, $register, $schema);
		}

		$this->deleteHandler->expects($this->never())->method('deleteObject');

		$this->expectException(SharedMasterDataWriteException::class);
		$service->deleteObject(deletion: new ObjectDeletion(uuid: 'holder-row'));
	}

	public function testAScopeNamingOnlyARegisterIsAskedOfTheRow(): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::SCHEMAS, 2));
		$this->deleteHandler->expects($this->never())->method('deleteObject');

		$this->expectException(SharedMasterDataWriteException::class);
		$service->deleteObject(deletion: new ObjectDeletion(uuid: 'holder-row', target: new ObjectFindTarget(register: self::register(10), schema: null)));
	}

	public function testTheHolderMayDeleteWithoutAScope(): void {
		$service = $this->service(['org-holder'], self::shared(SharedMasterDataService::SCHEMAS, 2));
		$this->deleteHandler->expects($this->once())->method('deleteObject')->willReturn(true);

		$service->deleteObject(deletion: new ObjectDeletion(uuid: 'holder-row'));
	}

	public function testAScopeLeftBehindDoesNotRefuseARowOutsideTheShare(): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::SCHEMAS, 3));
		self::leaveScope($service, 11, 3);
		$this->deleteHandler->expects($this->once())->method('deleteObject')->willReturn(true);

		$service->deleteObject(deletion: new ObjectDeletion(uuid: 'holder-row'));
	}

	public function testTheRightIsAskedOfTheRowsSchemaNotOfAScopeLeftBehind(): void {
		$service = $this->service(['org-other'], self::shared(SharedMasterDataService::SCHEMAS, 99));
		self::leaveScope($service, 11, 3);
		$this->deleteHandler->method('deleteObject')->willReturn(true);

		$service->deleteObject(deletion: new ObjectDeletion(uuid: 'holder-row'));

		$this->assertSame([2], $this->rightsAskedOf);
	}

	public function testAScopeLeftBehindComesBackAfterTheDelete(): void {
		$service = $this->service(['org-other'], self::shared(SharedMasterDataService::SCHEMAS, 99));
		self::leaveScope($service, 11, 3);
		$this->deleteHandler->method('deleteObject')->willReturn(true);

		$service->deleteObject(deletion: new ObjectDeletion(uuid: 'holder-row'));

		$current = (new ReflectionClass(ObjectService::class))->getProperty('currentSchema')->getValue($service);
		$this->assertSame(3, $current->getId());
	}

	public function testARowWhoseSchemaCannotBeFoundIsNotDeleted(): void {
		$service = $this->service(['org-holder'], self::shared(SharedMasterDataService::SCHEMAS, 99));
		self::leaveScope($service, 11, 3);
		$this->schemaResolves = false;
		$this->deleteHandler->expects($this->never())->method('deleteObject');

		$this->expectException(\RuntimeException::class);
		$service->deleteObject(deletion: new ObjectDeletion(uuid: 'holder-row'));
	}

	public function testAConsumerMayNotDeleteFromASourcedSchemaNamedWithoutARegister(): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::SCHEMAS, 2));
		$schema = self::schema(2);
		$schema->setConfiguration(['x-openregister-object-source' => ['type' => 'external']]);

		$this->expectException(SharedMasterDataWriteException::class);
		$service->deleteObject(deletion: new ObjectDeletion(uuid: 'holder-row', target: new ObjectFindTarget(register: null, schema: $schema)));
	}

	public function testOrganisationsThatCannotBeResolvedConsumeNoShare(): void {
		$this->organisationsResolve = false;
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::SCHEMAS, 2));
		$this->deleteHandler->expects($this->once())->method('deleteObject')->willReturn(true);

		self::delete($service);
	}

	public function testAnAdministratorWithoutAScopeIsNotKeptFromIt(): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::SCHEMAS, 2));
		$this->deleteHandler->expects($this->once())->method('deleteObject')->willReturn(true);

		$service->deleteObject(deletion: new ObjectDeletion(uuid: 'holder-row'), _rbac: false, _multitenancy: false);
	}

	/**
	 * Either flag alone binds a delete to the organisation.
	 *
	 * @return array<string, array{bool, bool}>
	 */
	public static function singleFlags(): array {
		return [
			'multitenancy only' => [false, true],
			'rbac only'         => [true, false],
		];
	}//end singleFlags()

	#[DataProvider('singleFlags')]
	public function testOneFlagIsEnoughToAskOnTheScopedRoute(bool $rbac, bool $multitenancy): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::SCHEMAS, 2));
		$this->deleteHandler->expects($this->never())->method('deleteObject');

		$this->expectException(SharedMasterDataWriteException::class);
		$service->deleteObject(deletion: new ObjectDeletion(uuid: 'holder-row', target: new ObjectFindTarget(register: self::register(10), schema: self::schema(2))), _rbac: $rbac, _multitenancy: $multitenancy);
	}

	#[DataProvider('singleFlags')]
	public function testOneFlagIsEnoughToAskWithoutAScope(bool $rbac, bool $multitenancy): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::SCHEMAS, 2));
		$this->deleteHandler->expects($this->never())->method('deleteObject');

		$this->expectException(SharedMasterDataWriteException::class);
		$service->deleteObject(deletion: new ObjectDeletion(uuid: 'holder-row'), _rbac: $rbac, _multitenancy: $multitenancy);
	}

	public function testAnOrganisationContextAsksOnTheScopedRouteWithTheFlagsOff(): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::SCHEMAS, 2));
		$this->deleteHandler->expects($this->never())->method('deleteObject');

		$this->expectException(SharedMasterDataWriteException::class);
		(new OrganisationContext())->run('org-consumer', static fn () => self::delete($service, flags: false));
	}

	public function testAnOrganisationContextAsksWithoutAScopeWithTheFlagsOff(): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::SCHEMAS, 2));
		$this->deleteHandler->expects($this->never())->method('deleteObject');

		$this->expectException(SharedMasterDataWriteException::class);
		(new OrganisationContext())->run('org-consumer', static fn () => $service->deleteObject(deletion: new ObjectDeletion(uuid: 'holder-row'), _rbac: false, _multitenancy: false));
	}

	public function testABulkDeleteAsksOfTheRowsRegisterNotOfAScopeLeftBehind(): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::REGISTERS, 10));
		self::leaveScope($service, 11, 3);
		$this->deleteHandler->expects($this->never())->method('deleteObject');

		$result = $service->deleteObjects(uuids: ['holder-row']);

		$this->assertSame('OBJECT_NOT_PERMITTED', $result['skipped_reasons']['holder-row']['error'] ?? null);
	}

	public function testABulkDeleteInAnOrganisationContextAsksWithTheFlagsOff(): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::SCHEMAS, 2));
		$this->deleteHandler->expects($this->never())->method('deleteObject');

		$result = (new OrganisationContext())->run(
			'org-consumer',
			static fn () => $service->deleteObjects(uuids: ['holder-row'], _rbac: false, _multitenancy: false)
		);

		$this->assertSame('OBJECT_NOT_PERMITTED', $result['skipped_reasons']['holder-row']['error'] ?? null);
	}

	#[DataProvider('singleFlags')]
	public function testOneFlagIsEnoughToAskOnABulkDelete(bool $rbac, bool $multitenancy): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::SCHEMAS, 2));
		$this->deleteHandler->expects($this->never())->method('deleteObject');

		$result = $service->deleteObjects(uuids: ['holder-row'], _rbac: $rbac, _multitenancy: $multitenancy);

		$this->assertSame('OBJECT_NOT_PERMITTED', $result['skipped_reasons']['holder-row']['error'] ?? null);
	}

	/**
	 * Ask the bulk delete's refusal for a row of register 10, schema 2.
	 *
	 * @param ObjectService $service The service.
	 * @param bool          $flags   The rbac and multitenancy flags.
	 *
	 * @return array|null
	 */
	private static function bulkRefusal(ObjectService $service, bool $flags = true): ?array {
		$register = new Register();
		$register->setId(10);
		$schema = new Schema();
		$schema->setId(2);
		$schema->setSlug('note');
		$scope = ['schemaId' => 2, 'draft' => false, 'register' => $register, 'row' => new ObjectEntity()];
		$run = ['_rbac' => $flags, '_multitenancy' => $flags, 'schemaCache' => [2 => $schema]];
		$refusal = new ReflectionMethod(ObjectService::class, 'bulkDeleteRefusal');
		$args = [$scope, &$run];

		return $refusal->invokeArgs($service, $args);
	}//end bulkRefusal()

	public function testABulkDeleteByAConsumerRefusesTheRow(): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::SCHEMAS, 2));

		$this->assertSame('OBJECT_NOT_PERMITTED', self::bulkRefusal($service)['error'] ?? null);
	}

	public function testABulkDeleteByTheHolderIsLeftAlone(): void {
		$service = $this->service(['org-holder'], self::shared(SharedMasterDataService::SCHEMAS, 2));

		$this->assertNull(self::bulkRefusal($service));
	}

	public function testABulkDeleteWithTheFlagsOffIsLeftAlone(): void {
		$service = $this->service(['org-consumer'], self::shared(SharedMasterDataService::SCHEMAS, 2));

		$this->assertNull(self::bulkRefusal($service, flags: false));
	}
}//end class
