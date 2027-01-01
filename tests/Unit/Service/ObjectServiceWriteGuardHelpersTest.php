<?php

/**
 * ObjectService: the small guards of a write, a delete, a logs lookup and the
 * mapper scope, read through their private steps.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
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

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Service\Object\WriteTarget;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Search\Db\ViewMapper;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\Object\AuditHandler;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\CascadingHandler;
use OCA\OpenRegister\Service\Object\DataManipulationHandler;
use OCA\OpenRegister\Service\Object\DeleteObject;
// BulkOperationsHandler was removed from ObjectService.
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
// PublishHandler was removed from ObjectService.
use OCA\OpenRegister\Service\Object\SaveObject;
use OCA\OpenRegister\Service\Object\SaveObjects;
use OCA\OpenRegister\Service\Object\SearchQueryHandler;
use OCA\OpenRegister\Service\Object\UtilityHandler;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\Object\ValidationHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\SearchTrailService;
use OCA\OpenRegister\Service\SettingsService;
use OCP\AppFramework\IAppContainer;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\ObjectServiceFactory;
use OCA\OpenRegister\Exception\AppendOnlyException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\ReadOnlyTypeException;
use OCA\OpenRegister\Service\Object\SaveAccessRequest;
use OCP\AppFramework\Db\DoesNotExistException;

class ObjectServiceWriteGuardHelpersTest extends TestCase {

	private ObjectService $objectService;

	private MagicMapper&MockObject $objectMapper;

	private RegisterMapper&MockObject $registerMapper;

	private SchemaMapper&MockObject $schemaMapper;

	private PermissionHandler&MockObject $permissionHandler;

	protected function setUp(): void {
		parent::setUp();
		$this->objectMapper = $this->createMock(MagicMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->permissionHandler = $this->createMock(PermissionHandler::class);

		$this->objectService = new ObjectService(...ObjectServiceFactory::args(
			$this->createMock(DataManipulationHandler::class),
			$this->createMock(DeleteObject::class),
			$this->createMock(GetObject::class),
			$this->permissionHandler,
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
			$this->createMock(UtilityHandler::class),
			$this->createMock(ValidationHandler::class),
			$this->createMock(CascadingHandler::class),
			$this->createMock(MigrationHandler::class),
			$this->registerMapper,
			$this->schemaMapper,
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
	}//end setUp()

	/**
	 * Call one private method of the service.
	 */
	private function call(string $name, array $args): mixed {
		$method = (new ReflectionClass(ObjectService::class))->getMethod($name);

		return $method->invokeArgs($this->objectService, $args);
	}//end call()

	/**
	 * Set the register and schema in context.
	 */
	private function context(?Register $register, ?Schema $schema): void {
		$reflection = new ReflectionClass(ObjectService::class);
		$reflection->getProperty('currentRegister')->setValue($this->objectService, $register);
		$reflection->getProperty('currentSchema')->setValue($this->objectService, $schema);
	}//end context()

	/**
	 * A schema with an id and slug.
	 */
	private static function schema(int $id, bool $appendOnly=false, ?array $configuration=null): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug('schema-' . $id);
		$schema->setAppendOnly($appendOnly);
		if ($configuration !== null) {
			$schema->setConfiguration($configuration);
		}

		return $schema;
	}//end schema()

	/**
	 * A register with an id.
	 */
	private static function register(int $id): Register {
		$register = new Register();
		$register->setId($id);

		return $register;
	}//end register()

	public function testACreateOnAnAppendOnlySchemaKeepsTheFlagAndLooksNothingUp(): void {
		$this->context(null, self::schema(1, appendOnly: true));
		$this->objectMapper->expects($this->never())->method('find');

		$this->assertFalse($this->call('guardWriteTarget', [new WriteTarget(uuid: null), false]));
		$this->assertTrue($this->call('guardWriteTarget', [new WriteTarget(uuid: null), true]));
	}//end testACreateOnAnAppendOnlySchemaKeepsTheFlagAndLooksNothingUp()

	public function testAViewBackedSchemaRefusesTheWriteNamingTheOperation(): void {
		$this->context(null, self::schema(1, configuration: ['x-openregister-view' => ['view' => 12]]));

		foreach ([[null, 'create'], ['u-1', 'update']] as [$uuid, $operation]) {
			try {
				$this->call('guardWriteTarget', [new WriteTarget(uuid: $uuid), false]);
				$this->fail('A view-backed schema takes no ' . $operation . '.');
			} catch (ReadOnlyTypeException $refused) {
				$this->assertStringContainsString($operation, $refused->getMessage());
			}
		}
	}//end testAViewBackedSchemaRefusesTheWriteNamingTheOperation()

	public function testAnUpdateOutsideAppendOnlyKeepsTheFlag(): void {
		$this->context(null, self::schema(1));
		$this->objectMapper->method('find')->willThrowException(new DoesNotExistException('new'));

		$this->assertFalse($this->call('guardWriteTarget', [new WriteTarget(uuid: 'u-1'), false]));
		$this->context(null, null);
		$this->assertTrue($this->call('guardWriteTarget', [new WriteTarget(uuid: 'u-1'), true]));
	}//end testAnUpdateOutsideAppendOnlyKeepsTheFlag()

	public function testAnAppendOnlyUpdateOfANewObjectMustNotExist(): void {
		$this->context(null, self::schema(1, appendOnly: true));
		$this->objectMapper->method('find')->willThrowException(new DoesNotExistException('new'));

		$this->assertTrue($this->call('guardWriteTarget', [new WriteTarget(uuid: 'u-1'), false]));
	}//end testAnAppendOnlyUpdateOfANewObjectMustNotExist()

	public function testAnAppendOnlyUpdateOfAStoredObjectIsRefused(): void {
		$this->context(null, self::schema(1, appendOnly: true));
		$this->objectMapper->method('find')->willReturn(new ObjectEntity());

		$this->expectException(AppendOnlyException::class);
		$this->call('guardWriteTarget', [new WriteTarget(uuid: 'u-1'), false]);
	}//end testAnAppendOnlyUpdateOfAStoredObjectIsRefused()

	public function testAnUpdateOfATransferredObjectIsRefused(): void {
		$this->context(null, self::schema(1));
		$transferred = new ObjectEntity();
		$transferred->setRetention(['archiefstatus' => 'overgebracht']);
		$this->objectMapper->method('find')->willReturn($transferred);

		$this->expectException(DoesNotExistException::class);
		$this->expectExceptionMessage('OBJECT_TRANSFERRED:');
		$this->call('guardWriteTarget', [new WriteTarget(uuid: 'u-1'), false]);
	}//end testAnUpdateOfATransferredObjectIsRefused()

	public function testTheTransferCheckReadsTheRowThePermissionCheckFound(): void {
		$this->context(null, self::schema(1));
		$stored = new ObjectEntity();
		$stored->setUuid('u-1');
		$stored->setSchema('1');
		$stored->setRetention(['archiefstatus' => 'overgebracht']);
		$this->objectMapper->expects($this->never())->method('find');

		$this->expectException(DoesNotExistException::class);
		$this->call('rejectIfTransferred', [new WriteTarget(uuid: 'u-1', stored: $stored), new \OCA\OpenRegister\Service\Object\AccessFlags(rbac: true, multitenancy: true)]);
	}//end testTheTransferCheckReadsTheRowThePermissionCheckFound()

	public function testTheTransferCheckRowIsNullForANewObject(): void {
		$this->context(null, self::schema(1));
		$this->objectMapper->method('find')->willThrowException(new DoesNotExistException('new'));

		$this->assertNull($this->call('storedRowInContextOrNull', ['u-1', new \OCA\OpenRegister\Service\Object\AccessFlags(rbac: false, multitenancy: false)]));
	}//end testTheTransferCheckRowIsNullForANewObject()

	public function testTheUuidComesFromTheArgumentTheEntityOrTheData(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('from-entity');
		$entity->setObject(['id' => 'from-data']);

		$this->assertSame([['id' => 'from-data'], 'given'], $this->call('extractUuidAndNormalizeObject', [$entity, 'given']));
		$this->assertSame([['id' => 'from-data'], 'from-entity'], $this->call('extractUuidAndNormalizeObject', [$entity, null]));
		$this->assertSame(
			[['@self' => ['id' => ' self '], 'id' => 'plain'], ' self '],
			$this->call('extractUuidAndNormalizeObject', [['@self' => ['id' => ' self '], 'id' => 'plain'], null])
		);
		$this->assertSame([['id' => '   '], null], $this->call('extractUuidAndNormalizeObject', [['id' => '   '], null]));
		$this->assertSame([[], null], $this->call('extractUuidAndNormalizeObject', [[], null]));
		// A client sends any JSON type as the id: a number reads as its text, an array or object is no id (was a trim() TypeError, HTTP 500).
		$this->assertSame([['id' => 5], '5'], $this->call('extractUuidAndNormalizeObject', [['id' => 5], null]));
		$this->assertSame([['id' => ['a']], null], $this->call('extractUuidAndNormalizeObject', [['id' => ['a']], null]));
		$this->assertSame([['@self' => ['id' => ['o' => 1]]], null], $this->call('extractUuidAndNormalizeObject', [['@self' => ['id' => ['o' => 1]]], null]));
		$this->assertSame([['id' => false], null], $this->call('extractUuidAndNormalizeObject', [['id' => false], null]));
	}//end testTheUuidComesFromTheArgumentTheEntityOrTheData()

	public function testAnObjectIdIsLookedUpInContextOnlyWithBothRegisterAndSchema(): void {
		$register = self::register(2);
		$schema = self::schema(3);
		$found = new ObjectEntity();
		$this->objectMapper->expects($this->exactly(2))->method('find')
			->willReturnCallback(function (...$args) use ($register, $schema, $found) {
				static $call = 0;
				$call++;
				if ($call === 1) {
					$this->assertSame([7, $register, $schema], array_slice($args, 0, 3));
				} else {
					$this->assertSame(['u-1', null, null], array_slice(array_pad($args, 3, null), 0, 3));
				}

				return $found;
			});

		$this->context($register, $schema);
		$this->call('setObject', [7]);
		$this->context($register, null);
		$this->call('setObject', ['u-1']);
		$this->assertSame($found, $this->objectService->getObject());
	}//end testAnObjectIdIsLookedUpInContextOnlyWithBothRegisterAndSchema()

	public function testTheLogsSubjectIsFoundInTheNamedRegisterAndSchema(): void {
		$register = self::register(4);
		$schema = self::schema(5);
		$found = new ObjectEntity();
		$this->registerMapper->expects($this->once())->method('find')->with('4')->willReturn($register);
		$this->schemaMapper->expects($this->once())->method('find')->with('5')->willReturn($schema);
		$this->objectMapper->expects($this->once())->method('find')->with('u-1', $register, $schema)->willReturn($found);

		$this->assertSame($found, $this->call('logsSubject', ['u-1', ['register' => 4, 'schema' => '5']]));
	}//end testTheLogsSubjectIsFoundInTheNamedRegisterAndSchema()

	public function testWithoutAFullContextTheLogsSubjectIsScannedFor(): void {
		$found = new ObjectEntity();
		$this->registerMapper->expects($this->never())->method('find');
		$this->objectMapper->expects($this->once())->method('find')->with('u-1')->willReturn($found);
		$this->context(self::register(1), null);

		$this->assertSame($found, $this->call('logsSubject', ['u-1', ['register' => 4]]));
	}//end testWithoutAFullContextTheLogsSubjectIsScannedFor()

	public function testAMissingNamedRegisterFallsBackToTheScan(): void {
		$found = new ObjectEntity();
		$this->registerMapper->method('find')->willThrowException(new DoesNotExistException('no'));
		$this->objectMapper->expects($this->once())->method('find')->with('u-1')->willReturn($found);

		$this->assertSame($found, $this->call('logsSubject', ['u-1', ['register' => 'r', 'schema' => 's']]));
	}//end testAMissingNamedRegisterFallsBackToTheScan()

	public function testAnUpdateThatCrossesOrganisationsIsRefusedOnlyWithBothChecksOn(): void {
		$stored = new ObjectEntity();
		$stored->setOrganisation('org-a');
		$this->context(null, self::schema(1));
		$this->objectMapper->method('callerOrganisationsHold')->willReturn(false);
		$this->permissionHandler->method('updateCrossesOrganisations')->willReturn(false);

		$this->call('refuseACrossingUpdate', [$stored, new SaveAccessRequest(uuid: 'u', rbac: false, incoming: $stored, multitenancy: true)]);
		$this->call('refuseACrossingUpdate', [$stored, new SaveAccessRequest(uuid: 'u', rbac: true, incoming: $stored, multitenancy: false)]);

		$this->expectException(NotAuthorizedException::class);
		$this->call('refuseACrossingUpdate', [$stored, new SaveAccessRequest(uuid: 'u', rbac: true, incoming: $stored, multitenancy: true)]);
	}//end testAnUpdateThatCrossesOrganisationsIsRefusedOnlyWithBothChecksOn()

	public function testAnUpdateInReachGoesAhead(): void {
		$request = static fn (ObjectEntity $row): SaveAccessRequest => new SaveAccessRequest(uuid: 'u', rbac: true, incoming: $row, multitenancy: true);

		$this->context(null, self::schema(1));
		$withoutOrganisation = new ObjectEntity();
		$this->objectMapper->expects($this->exactly(2))->method('callerOrganisationsHold')->willReturnOnConsecutiveCalls(true, false);
		$this->permissionHandler->expects($this->once())->method('updateCrossesOrganisations')->willReturn(true);
		$this->call('refuseACrossingUpdate', [$withoutOrganisation, $request($withoutOrganisation)]);

		$held = new ObjectEntity();
		$held->setOrganisation('org-a');
		$this->call('refuseACrossingUpdate', [$held, $request($held)]);
		$this->call('refuseACrossingUpdate', [$held, $request($held)]);
		$this->addToAssertionCount(1);
	}//end testAnUpdateInReachGoesAhead()

	public function testTheDraftCheckReadsTheStoredObjectOnlyWithoutAStatusInTheBody(): void {
		$stored = new ObjectEntity();
		$this->objectMapper->expects($this->exactly(2))->method('find')->willReturnOnConsecutiveCalls($stored, $this->throwException(new DoesNotExistException('no')));

		$this->assertNull($this->call('existingForDraftCheck', [[], new WriteTarget(uuid: null)]));
		$this->assertNull($this->call('existingForDraftCheck', [['@self' => ['status' => 'draft']], new WriteTarget(uuid: 'u-1')]));
		$this->assertSame($stored, $this->call('existingForDraftCheck', [[], new WriteTarget(uuid: 'u-1')]));
		$this->assertNull($this->call('existingForDraftCheck', [[], new WriteTarget(uuid: 'u-1')]));
	}//end testTheDraftCheckReadsTheStoredObjectOnlyWithoutAStatusInTheBody()

	public function testMaskedRevealsAreLeftAloneWithoutUuidSchemaOrExplicitRules(): void {
		$this->objectMapper->expects($this->never())->method('find');

		$this->assertSame(['a' => 1], $this->call('restoreMaskedReveals', [['a' => 1], new WriteTarget(uuid: null)]));
		$this->assertSame(['a' => 1], $this->call('restoreMaskedReveals', [['a' => 1], new WriteTarget(uuid: 'u-1')]));
		$this->context(null, self::schema(1));
		$this->assertSame(['a' => 1], $this->call('restoreMaskedReveals', [['a' => 1], new WriteTarget(uuid: 'u-1')]));
	}//end testMaskedRevealsAreLeftAloneWithoutUuidSchemaOrExplicitRules()

	public function testAnUnscopedDeleteOfARowOfTheSameSchemaLoadsNoSchema(): void {
		$schema = self::schema(3);
		$this->context(null, $schema);
		$this->schemaMapper->expects($this->never())->method('find');

		$this->call('switchToRowSchema', ['3']);
		$this->assertSame($schema, (new ReflectionClass(ObjectService::class))->getProperty('currentSchema')->getValue($this->objectService));
	}//end testAnUnscopedDeleteOfARowOfTheSameSchemaLoadsNoSchema()

	public function testNoDraftIsKeptWithoutASchema(): void {
		$this->assertFalse($this->call('draftKeptFrom', [new ObjectEntity(), null]));
	}//end testNoDraftIsKeptWithoutASchema()

	public function testAMapperScopeIdIsAnIdOrTheIdOfTheEntityItNames(): void {
		$this->registerMapper->method('find')->with('reg')->willReturn(self::register(9));
		$this->schemaMapper->method('find')->willThrowException(new DoesNotExistException('no'));

		$this->assertNull($this->call('mapperScopeId', ['register', null]));
		$this->assertSame(5, $this->call('mapperScopeId', ['register', 5]));
		$this->assertSame('6', $this->call('mapperScopeId', ['schema', '6']));
		$this->assertSame(9, $this->call('mapperScopeId', ['register', 'reg']));
		$this->assertNull($this->call('mapperScopeId', ['schema', 'nope']));
	}//end testAMapperScopeIdIsAnIdOrTheIdOfTheEntityItNames()
}//end class
