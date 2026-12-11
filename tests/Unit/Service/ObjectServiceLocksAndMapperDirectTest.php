<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Value\LockRequest;
use OCA\OpenRegister\Search\Db\ViewMapper;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\ObjectServiceMapperAdapter;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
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
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\SearchTrailService;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\ObjectServiceFactory;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\IAppContainer;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * ObjectService's public methods no test called by name: breakObjectLock and claimObject
 * (delegated to the lock handler) and getMapper (a scoped mapper adapter).
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
class ObjectServiceLocksAndMapperDirectTest extends TestCase {

	private LockHandler&MockObject $lockHandler;

	/**
	 * The register mapper getMapper() resolves a register slug through.
	 *
	 * @var RegisterMapper&MockObject
	 */
	private RegisterMapper&MockObject $registerMapper;

	/**
	 * The schema mapper getMapper() resolves a schema slug through.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper&MockObject $schemaMapper;

	/**
	 * The logger an unresolved slug is reported to.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	private ObjectService $service;

	protected function setUp(): void {
		parent::setUp();
		$this->lockHandler = $this->createMock(LockHandler::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->service = new ObjectService(...ObjectServiceFactory::args(
			$this->createMock(DataManipulationHandler::class),
			$this->createMock(DeleteObject::class),
			$this->createMock(GetObject::class),
			$this->createMock(PermissionHandler::class),
			$this->createMock(RenderObject::class),
			$this->createMock(SaveObject::class),
			$this->createMock(SaveObjects::class),
			$this->createMock(SearchQueryHandler::class),
			$this->createMock(ValidateObject::class),
			$this->lockHandler,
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
			$this->createMock(MagicMapper::class),
			$this->createMock(FileService::class),
			$this->createMock(IUserSession::class),
			$this->createMock(SearchTrailService::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(IUserManager::class),
			$this->createMock(OrganisationService::class),
			$this->logger,
			$this->createMock(CacheHandler::class),
			$this->createMock(SettingsService::class),
			$this->createMock(DateTimeNormalizer::class),
			$this->createMock(IAppContainer::class),
			$this->createMock(ObjectSourceRegistry::class)
		));
	}//end setUp()

	public function testBreakingALockAsksTheLockHandler(): void {
		$this->lockHandler->expects($this->exactly(2))->method('breakLock')
			->willReturnMap([['obj-1', true], ['obj-2', false]]);

		$this->assertTrue($this->service->breakObjectLock('obj-1'));
		$this->assertFalse($this->service->breakObjectLock('obj-2'));
	}//end testBreakingALockAsksTheLockHandler()

	public function testClaimingPassesTheRequestAndOwner(): void {
		$request = new LockRequest('obj-1', 'flow', 60);
		$this->lockHandler->expects($this->once())->method('claim')->with($request, 'flow-runner')->willReturn(false);

		$this->assertFalse($this->service->claimObject($request, 'flow-runner'));
	}//end testClaimingPassesTheRequestAndOwner()

	public function testTheMapperIsScopedToTheRegisterAndSchema(): void {
		$mapper = $this->service->getMapper(3, '7');

		$this->assertInstanceOf(ObjectServiceMapperAdapter::class, $mapper);
		$this->assertSame(3, $mapper->getRegister());
		$this->assertSame(7, $mapper->getSchema());
	}//end testTheMapperIsScopedToTheRegisterAndSchema()

	public function testANumericStringRegisterKeepsTheScope(): void {
		$mapper = $this->service->getMapper('4', 9);

		$this->assertSame(4, $mapper->getRegister());
		$this->assertSame(9, $mapper->getSchema());
	}//end testANumericStringRegisterKeepsTheScope()

	public function testANonNumericRegisterIsATypeHintAndDropsTheScope(): void {
		$this->registerMapper->method('find')->willThrowException(new DoesNotExistException('none'));
		$this->logger->expects($this->once())->method('warning');

		$mapper = $this->service->getMapper('objectEntity', 9);

		$this->assertNull($mapper->getRegister());
		$this->assertNull($mapper->getSchema());
	}//end testANonNumericRegisterIsATypeHintAndDropsTheScope()

	/**
	 * A register and schema named by slug scope the adapter to the ids they name (openregister#2434).
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
	 *
	 * @return void
	 */
	public function testSlugsAreResolvedToAScopedAdapter(): void {
		$register = new Register();
		$register->setId(12);
		$schema = new Schema();
		$schema->setId(34);
		$this->registerMapper->expects($this->once())->method('find')
			->with('my-register', false, false)->willReturn($register);
		$this->schemaMapper->expects($this->once())->method('find')
			->with('my-schema', [], false, false)->willReturn($schema);
		$this->logger->expects($this->never())->method('warning');

		$mapper = $this->service->getMapper('my-register', 'my-schema');

		$this->assertSame(12, $mapper->getRegister());
		$this->assertSame(34, $mapper->getSchema());
	}//end testSlugsAreResolvedToAScopedAdapter()

	/**
	 * A schema slug that names nothing is logged and kept as given, so the read path
	 * answers 'not found' instead of the adapter widening to the whole register.
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
	 *
	 * @return void
	 */
	public function testAnUnknownSchemaSlugIsLoggedAndKept(): void {
		$this->registerMapper->expects($this->never())->method('find');
		$this->schemaMapper->method('find')->willThrowException(new DoesNotExistException('none'));
		$this->logger->expects($this->once())->method('warning');

		$mapper = $this->service->getMapper(3, 'no-such-schema');

		$this->assertSame(3, $mapper->getRegister());
	}//end testAnUnknownSchemaSlugIsLoggedAndKept()

	public function testNoArgumentsIsUnscoped(): void {
		$mapper = $this->service->getMapper();

		$this->assertNull($mapper->getRegister());
		$this->assertNull($mapper->getSchema());
	}//end testNoArgumentsIsUnscoped()
}//end class
