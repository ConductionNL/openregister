<?php

/**
 * Unit tests for the helpers split out of ObjectService for unit size (openregister#23649).
 *
 * Each test drives one of the split private paths through the method it came
 * out of, so a helper that drifts from the original behaviour fails here:
 * the register-scoped schema lookup, the append-only existence check, the
 * serialised schema list of a register and the content snippet finder.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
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
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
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
use ReflectionMethod;
use RuntimeException;
use stdClass;

class ObjectServiceUnitSizeSplitTest extends TestCase {

	private MagicMapper&MockObject $magicMapper;

	private SchemaMapper&MockObject $schemaMapper;

	private LoggerInterface&MockObject $logger;

	private IAppContainer&MockObject $container;

	private ObjectService $service;

	protected function setUp(): void {
		parent::setUp();

		$this->magicMapper = $this->createMock(MagicMapper::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->container = $this->createMock(IAppContainer::class);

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
			$this->schemaMapper,
			$this->createMock(ViewMapper::class),
			$this->magicMapper,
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
			$this->container,
			$this->createMock(ObjectSourceRegistry::class)
		));
	}

	/**
	 * Call a private method of the service.
	 */
	private function call(string $method, mixed ...$args): mixed {
		$reflection = new ReflectionMethod(ObjectService::class, $method);
		$reflection->setAccessible(true);

		return $reflection->invoke($this->service, ...$args);
	}

	private function register(array $schemaIds): Register {
		$register = new Register();
		$register->setId(1);
		$register->setSlug('zaken');
		$register->setSchemas($schemaIds);

		return $register;
	}

	private function schema(int $id, string $slug): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);

		return $schema;
	}

	public function testASlugTheRegisterCarriesResolvesWithoutTheIdLookup(): void {
		$schema = $this->schema(2, 'zaak');
		$this->schemaMapper->expects($this->once())->method('findBySlugInIds')
			->with('zaak', [2, 3])->willReturn($schema);
		$this->schemaMapper->expects($this->never())->method('findInIds');

		self::assertSame($schema, $this->call('schemaWithinRegister', 'zaak', $this->register([2, 3])));
	}

	public function testANumericIdTheRegisterCarriesResolvesInsideTheRegister(): void {
		$schema = $this->schema(3, 'besluit');
		$this->schemaMapper->method('findBySlugInIds')->willReturn(null);
		$this->schemaMapper->expects($this->once())->method('findInIds')
			->with('3', [2, 3])->willReturn($schema);

		self::assertSame($schema, $this->call('schemaWithinRegister', '3', $this->register([2, 3])));
	}

	public function testAnUnknownSlugIsRefusedWithoutTheIdLookup(): void {
		$this->schemaMapper->method('findBySlugInIds')->willReturn(null);
		$this->schemaMapper->expects($this->never())->method('findInIds');
		$this->schemaMapper->method('countBySlug')->willReturn(4);

		$this->expectException(SchemaNotInRegisterException::class);
		$this->call('schemaWithinRegister', 'anonymizationLink', $this->register([2, 3]));
	}

	public function testAnIdTheRegisterDoesNotCarryIsRefused(): void {
		$this->schemaMapper->method('findBySlugInIds')->willReturn(null);
		$this->schemaMapper->expects($this->once())->method('findInIds')->willReturn(null);

		$this->expectException(SchemaNotInRegisterException::class);
		$this->call('schemaWithinRegister', '99', $this->register([2, 3]));
	}

	public function testAnAppendOnlyTargetExistsWhenTheLookupFindsIt(): void {
		$this->magicMapper->expects($this->once())->method('find')
			->with(
				identifier: 'a-uuid',
				register: null,
				schema: null,
				includeDeleted: true,
				_rbac: false,
				_multitenancy: false
			)
			->willReturn(new ObjectEntity());

		self::assertTrue($this->call('appendOnlyTargetExists', 'a-uuid'));
	}

	public function testAnAppendOnlyTargetDoesNotExistWhenTheLookupMisses(): void {
		$this->magicMapper->method('find')->willThrowException(new DoesNotExistException('none'));

		self::assertFalse($this->call('appendOnlyTargetExists', 'a-uuid'));
	}

	public function testARegisterSchemaThatCannotBeLoadedIsSkippedAndLogged(): void {
		$schema = $this->schema(2, 'zaak');
		$this->schemaMapper->method('find')->willReturnCallback(
			function (int $id) use ($schema): Schema {
				if ($id === 2) {
					return $schema;
				}

				throw new DoesNotExistException('gone');
			}
		);
		$this->logger->expects($this->once())->method('debug')->with(
			'[ObjectService] Skipping a register schema that cannot be loaded',
			['schemaId' => 3, 'exception' => 'gone']
		);

		$serialized = $this->call('serializedSchemasOf', $this->register([2, 3]));

		self::assertSame([$schema->jsonSerialize()], $serialized);
	}

	public function testNoContentSnippetFinderWhenTheContainerCannotBuildOne(): void {
		$this->container->method('get')->willThrowException(new RuntimeException('no finder'));
		$this->logger->expects($this->once())->method('debug')->with(
			'[ObjectService] Content snippets unavailable',
			$this->callback(static fn (array $context): bool => $context['error'] === 'no finder')
		);

		self::assertNull($this->call('contentSnippetFinder'));
	}

	public function testNoContentSnippetFinderWhenTheContainerReturnsSomethingElse(): void {
		$this->container->method('get')->willReturn(new stdClass());
		$this->logger->expects($this->never())->method('debug');

		self::assertNull($this->call('contentSnippetFinder'));
	}
}
