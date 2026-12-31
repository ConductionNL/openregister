<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Controller\Support\ObjectCountScope;
use OCA\OpenRegister\Controller\Support\RawRequestBody;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectImporterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Object\FacetResponseCache;
use OCA\OpenRegister\Service\Object\ListFacetCache;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\WriteCause;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

/**
 * The private fallbacks of ObjectsController: the branches that answer "nothing" when a collaborator fails or is absent.
 */
#[CoversClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GeoServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LinkedDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectGovernanceServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectStore::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectCountScope::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\RawRequestBody::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ListFacetCache::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\MagicMappingOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LazyObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
class ObjectsControllerPrivateFallbacksTest extends TestCase {
	private ObjectsController $controller;
	private IRequest&MockObject $request;
	private ContainerInterface&MockObject $container;
	private RegisterMapper&MockObject $registerMapper;
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->controller = ObjectsControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$this->container,
			$this->registerMapper,
			$this->createMock(SchemaMapper::class),
			$this->createMock(AuditTrailMapper::class),
			$this->createMock(ObjectService::class),
			$this->createMock(IUserSession::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(ObjectExporterInterface::class),
			$this->createMock(ObjectImporterInterface::class),
			null,
			$this->logger
		);
	}

	protected function tearDown(): void {
		(new WriteCause())->reset();
	}

	private function call(string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(ObjectsController::class, $method))->invoke($this->controller, ...$args);
	}

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('person');
		return $schema;
	}

	private function register(bool $magic): Register&MockObject {
		$register = $this->createMock(Register::class);
		$register->expects($this->once())->method('isMagicMappingEnabledForSchema')->with(7, 'person')->willReturn($magic);
		return $register;
	}

	public function testCrossTablePairIsTrueWhenTheRegisterMapsTheSchema(): void {
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->expects($this->never())->method('existsTableForRegisterSchema');

		$this->assertTrue($this->call('isCrossTablePair', ['register' => $this->register(true), 'schema' => $this->schema()], $mapper));
	}

	public function testCrossTablePairIsFalseWithoutAMapper(): void {
		$this->assertFalse($this->call('isCrossTablePair', ['register' => $this->register(false), 'schema' => $this->schema()], null));
	}

	public function testCrossTablePairAsksTheMapperWhetherTheTableExists(): void {
		$register = $this->register(false);
		$schema = $this->schema();
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->expects($this->once())->method('existsTableForRegisterSchema')->with($register, $schema)->willReturn(true);

		$this->assertTrue($this->call('isCrossTablePair', ['register' => $register, 'schema' => $schema], $mapper));
	}

	public function testCrossTablePairIsFalseWhenTheMapperThrows(): void {
		$mapper = $this->createMock(MagicMapperInterface::class);
		$mapper->method('existsTableForRegisterSchema')->willThrowException(new RuntimeException('db down'));

		$this->assertFalse($this->call('isCrossTablePair', ['register' => $this->register(false), 'schema' => $this->schema()], $mapper));
	}

	public function testNextCursorLeavesAResponseWithoutResultsAlone(): void {
		$response = new JSONResponse(data: ['results' => 'not a list', 'limit' => 5]);

		$answer = $this->call('withNextCursor', $response);

		$this->assertSame($response, $answer);
		$this->assertSame(['results' => 'not a list', 'limit' => 5], $answer->getData());
	}

	public function testListFacetCacheIsReturnedWhenTheContainerHasOne(): void {
		$cache = new ListFacetCache(
			$this->createMock(FacetResponseCache::class),
			$this->createMock(IUserSession::class),
			$this->createMock(IGroupManager::class)
		);
		$this->container->expects($this->once())->method('get')->with(ListFacetCache::class)->willReturn($cache);

		$this->assertSame($cache, $this->call('listFacetCache'));
	}

	public function testListFacetCacheIsNullWhenTheContainerAnswersSomethingElse(): void {
		$this->container->method('get')->willReturn(new \stdClass());

		$this->assertNull($this->call('listFacetCache'));
	}

	public function testPaginatedCountIsWithheldWhenTheReadIsDenied(): void {
		$service = $this->createMock(ObjectOperationsInterface::class);
		$service->expects($this->once())->method('searchObjectsPaginated')
			->with(['colour' => 'red', '_limit' => 1], true, false)
			->willThrowException(new NotAuthorizedException('no'));

		$answer = $this->call('paginatedCount', ['colour' => 'red', '_offset' => 40, '_page' => 3], new ObjectCountScope(rbac: true, multi: false, objectService: $service));

		$this->assertNull($answer);
	}

	public function testPaginatedCountIsNullWithoutATotal(): void {
		$service = $this->createMock(ObjectOperationsInterface::class);
		$service->method('searchObjectsPaginated')->willReturn(['results' => []]);

		$this->assertNull($this->call('paginatedCount', [], new ObjectCountScope(rbac: false, multi: true, objectService: $service)));
	}

	public function testPaginatedCountCastsTheTotal(): void {
		$service = $this->createMock(ObjectOperationsInterface::class);
		$service->method('searchObjectsPaginated')->willReturn(['total' => '12']);

		$this->assertSame(12, $this->call('paginatedCount', [], new ObjectCountScope(rbac: false, multi: true, objectService: $service)));
	}

	public function testUnlockFailureIsA500UnlessItIsAPermissionError(): void {
		$denied = $this->call('unlockFailureResponse', 'User does not have permission to unlock this object');
		$broken = $this->call('unlockFailureResponse', 'disk full');

		$this->assertSame(403, $denied->getStatus());
		$this->assertSame(500, $broken->getStatus());
		$this->assertSame(['error' => 'disk full'], $broken->getData());
	}

	public function testRegisterOrNullSwallowsALookupFailure(): void {
		$this->registerMapper->expects($this->once())->method('find')->with('people')->willThrowException(new RuntimeException('gone'));

		$this->assertNull($this->call('registerOrNull', 'people'));
	}

	public function testClientCauseAttemptReplacesANonArraySelf(): void {
		$this->request->method('getParam')->willReturnMap([['cause', null, 'manual']]);
		$this->logger->expects($this->once())->method('warning');

		$answer = $this->call('withClientCauseAttempt', ['name' => 'x', '@self' => 'junk']);

		$this->assertSame(['name' => 'x', '@self' => [WriteCause::CLIENT_ATTEMPT_KEY => true]], $answer);
	}

	public function testClientSuppliedCauseIsNotedForTheObject(): void {
		$this->request->method('getParam')->willReturnMap([['cause', null, 'manual']]);
		$object = new ObjectEntity();
		$object->setUuid('obj-1');

		$this->assertFalse((new WriteCause())->clientAttemptedFor('obj-1'));
		$this->call('noteClientSuppliedCause', $object);

		$this->assertTrue((new WriteCause())->clientAttemptedFor('obj-1'));
	}

	public function testCopyIncludeIgnoresANonArrayParameter(): void {
		$this->request->method('getParam')->with('include', [])->willReturn('files');

		$this->assertSame([], $this->call('copyInclude'));
	}

	public function testRawBodyIsEmptyForAGet(): void {
		$this->request->method('getMethod')->willReturn('GET');
		$this->request->expects($this->never())->method('getHeader');

		$this->assertSame([], $this->call('rawBody'));
	}

	public function testRawBodyIsEmptyWhenTheJsonIsNotAnObject(): void {
		$file = tempnam(sys_get_temp_dir(), 'rawbody');
		file_put_contents($file, '"just a string"');
		$this->request->method('getMethod')->willReturn('POST');
		$this->request->method('getHeader')->with('Content-Type')->willReturn('application/json');
		(new ReflectionProperty(ObjectsController::class, 'rawRequestBody'))->setValue($this->controller, new RawRequestBody($file));

		try {
			$this->assertSame([], $this->call('rawBody'));
		} finally {
			unlink($file);
		}
	}

	public function testRawBodyDecodesAJsonObject(): void {
		$file = tempnam(sys_get_temp_dir(), 'rawbody');
		file_put_contents($file, '{"register":5}');
		$this->request->method('getMethod')->willReturn('patch');
		$this->request->method('getHeader')->willReturn('application/merge-patch+json; charset=utf-8');
		(new ReflectionProperty(ObjectsController::class, 'rawRequestBody'))->setValue($this->controller, new RawRequestBody($file));

		try {
			$this->assertSame(['register' => 5], $this->call('rawBody'));
		} finally {
			unlink($file);
		}
	}

	public function testLockRefusalTreatsAnUnresolvableCallerAsNobody(): void {
		$missing = new class('no user') extends RuntimeException implements NotFoundExceptionInterface {
		};
		$this->container->method('get')->willThrowException($missing);
		$object = new ObjectEntity();

		$this->assertNull($this->call('lockRefusalResponse', $object));
	}
}
