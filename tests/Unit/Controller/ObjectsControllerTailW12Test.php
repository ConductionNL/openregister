<?php

/**
 * The tails of ObjectsController: the refusals, misses and negotiated answers its other tests leave unread.
 *
 * Public routes (index, lock, copy) are called as a request would call them;
 * private helpers are invoked directly with the collaborators they read mocked.
 * Each case asserts what the controller answers and what it asked of the mocks.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable Squiz.Commenting.VariableComment.Missing -- typed mock fixtures; the declaration IS the description.

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Controller\Support\ObjectDeleteRoute;
use OCA\OpenRegister\Controller\Support\ObjectReadOptions;
use OCA\OpenRegister\Controller\Support\ObjectShow;
use OCA\OpenRegister\Controller\Support\ShowServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\SearchTermSyntaxException;
use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectImporterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Audit\PurposeGuard;
use OCA\OpenRegister\Service\Audit\PurposeRefusedException;
use OCA\OpenRegister\Service\JsonLd\JsonLdSerializer;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\FacetResponseCache;
use OCA\OpenRegister\Service\Object\ListFacetCache;
use OCA\OpenRegister\Service\Object\MovedObjectLookupInterface;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\ObjectHandlerAccessInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Rbac\PartyRelationshipGrantResolver;
use OCA\OpenRegister\Service\WriteCause;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectStore::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectGovernanceServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectRequestParams::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\EmptyValueStripper::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GeoServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LinkedDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectDeleteRoute::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectReadOptions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectShow::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ShowServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DraftKeysOnList::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FormerSlugSignal::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ListingSyncParams::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SyncWatermark::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\MagicMappedTable::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsRouteScope::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsTableRead::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\MagicMappingConfig::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ObjectSourceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Exception\SearchTermSyntaxException::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RegisterNotFoundException::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\LockRequest::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\PurposeRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\CopyObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ListFacetCache::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhase::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\Support\FilterParams::class)]
#[UsesClass(\OCA\OpenRegister\Support\UnknownFilterKeys::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LazyObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\CrossTableTargets::class)]
#[UsesClass(\OCA\OpenRegister\Contract\LockRequest::class)]
#[UsesClass(\OCA\OpenRegister\Contract\LockRunStep::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
class ObjectsControllerTailW12Test extends TestCase {
	private IRequest&MockObject $request;
	private ContainerInterface&MockObject $container;
	private ObjectService&MockObject $objectService;
	private IUserSession&MockObject $userSession;
	private IGroupManager&MockObject $groupManager;

	/** @var array<string, mixed> */
	private array $params = [];

	/** @var array<string, mixed> */
	private array $services = [];

	private bool $mockUnknownServices = false;

	/** @var array{0: RegisterMapper, 1: SchemaMapper}|array{} */
	private array $listingMappers = [];

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParams')->willReturnCallback(fn () => $this->params);
		$this->request->method('getParam')->willReturnCallback(fn (string $key, $default = null) => ($this->params[$key] ?? $default));
		$this->container = $this->createMock(ContainerInterface::class);
		$this->container->method('get')->willReturnCallback(
			function (string $id) {
				if (array_key_exists($id, $this->services) === true) {
					return $this->services[$id];
				}

				if ($this->mockUnknownServices === true) {
					return $this->createMock($id);
				}

				throw new RuntimeException('no ' . $id);
			}
		);
		$this->objectService = $this->createMock(ObjectService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
	}

	protected function tearDown(): void {
		(new WriteCause())->reset();
	}

	private function controller(?JsonLdSerializer $serializer = null, ?PurposeGuard $guard = null): ObjectsController {
		return ObjectsControllerFactory::create(
			appName: 'openregister',
			request: $this->request,
			config: $this->createMock(IAppConfig::class),
			appManager: $this->createMock(IAppManager::class),
			container: $this->container,
			registerMapper: $this->createMock(RegisterMapper::class),
			schemaMapper: $this->createMock(SchemaMapper::class),
			auditTrailMapper: $this->createMock(AuditTrailMapper::class),
			objectService: $this->objectService,
			userSession: $this->userSession,
			groupManager: $this->groupManager,
			exportService: $this->createMock(ObjectExporterInterface::class),
			importService: $this->createMock(ObjectImporterInterface::class),
			logger: $this->createMock(LoggerInterface::class),
			jsonLdSerializer: $serializer,
			purposeGuard: $guard
		);
	}

	private function call(ObjectsController $controller, string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(ObjectsController::class, $method))->invoke($controller, ...$args);
	}

	private function signedIn(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('getUserGroupIds')->willReturn(['users']);
	}

	/**
	 * GET /objects/zaken/persoon resolving to register 7 and schema 4, magic-mapped or not.
	 */
	private function listingFixture(bool $magic): MagicMapper&MockObject {
		$this->signedIn();

		$register = new Register();
		$register->setId(7);
		$register->setSlug('zaken');
		$register->setConfiguration(
			[
				'schemas'             => ['persoon' => ['magicMapping' => $magic], 'besluit' => ['magicMapping' => $magic]],
				'enableMagicMapping'  => $magic,
				'magicMappingSchemas' => ['4'],
			]
		);
		$schema = new Schema();
		$schema->setId(4);
		$schema->setSlug('persoon');

		$this->objectService->method('getRegister')->willReturn(7);
		$this->objectService->method('getSchema')->willReturn(4);
		$this->objectService->method('getCurrentRegisterEntity')->willReturn($register);
		$this->objectService->method('getCurrentSchemaEntity')->willReturn($schema);

		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('find')->willReturn($register);
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturnCallback(
			function ($id) {
				$found = new Schema();
				$found->setId($id === 'besluit' ? 5 : 4);
				$found->setSlug((string) $id);
				return $found;
			}
		);

		$magicMapper = $this->createMock(MagicMapper::class);
		$this->services[MagicMapperInterface::class] = $magicMapper;
		$this->mockUnknownServices = true;
		$this->listingMappers = [$registerMapper, $schemaMapper];

		return $magicMapper;
	}

	private function listingController(): ObjectsController {
		return ObjectsControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$this->container,
			$this->listingMappers[0],
			$this->listingMappers[1],
			$this->createMock(AuditTrailMapper::class),
			$this->objectService,
			$this->userSession,
			$this->groupManager,
			$this->createMock(ObjectExporterInterface::class),
			$this->createMock(ObjectImporterInterface::class)
		);
	}

	public function testACrossTableListReportsTheRecentLensItWasAskedFor(): void {
		$magicMapper = $this->listingFixture(magic: true);
		$this->params = ['register' => 'zaken', 'schema' => 'persoon', 'schemas' => 'persoon,besluit'];
		$this->objectService->method('buildSearchQuery')->willReturnCallback(
			fn (array $requestParams = []) => $requestParams + ['_recentLens' => ['window' => '7d', 'ids' => 3]]
		);
		$magicMapper->expects($this->once())->method('searchAcrossMultipleTables')
			->with($this->callback(fn (array $query): bool => $query['_recentLens'] === ['window' => '7d', 'ids' => 3]))
			->willReturn([]);
		$magicMapper->method('countAcrossMultipleTables')->willReturn(0);

		$response = $this->listingController()->index(register: 'zaken', schema: 'persoon', objectService: $this->objectService);

		$this->assertSame(200, $response->getStatus());
		$data = $response->getData();
		$this->assertSame('cross_table_magic_mapper', $data['@self']['source']);
		$this->assertSame(['window' => '7d', 'ids' => 3], $data['@self']['lenses']['recent']);
	}

	public function testACrossTableListWithoutTheLensReportsNoLens(): void {
		$magicMapper = $this->listingFixture(magic: true);
		$this->params = ['register' => 'zaken', 'schema' => 'persoon', 'schemas' => 'persoon,besluit'];
		$this->objectService->method('buildSearchQuery')->willReturnCallback(fn (array $requestParams = []) => $requestParams);
		$magicMapper->method('searchAcrossMultipleTables')->willReturn([]);

		$data = $this->listingController()->index(register: 'zaken', schema: 'persoon', objectService: $this->objectService)->getData();

		$this->assertArrayNotHasKey('lenses', $data['@self']);
	}

	public function testAListWhoseSearchTermCannotBeReadIsRefusedWith400(): void {
		$this->listingFixture(magic: false);
		$this->params = ['register' => 'zaken', 'schema' => 'persoon'];
		$this->objectService->method('buildSearchQuery')->willReturnCallback(fn (array $requestParams = []) => $requestParams);
		$this->objectService->expects($this->once())->method('searchObjectsPaginated')
			->willThrowException(new SearchTermSyntaxException(reason: 'Ambiguous field naam', position: 4, term: 'naam:x'));

		$response = $this->listingController()->index(register: 'zaken', schema: 'persoon', objectService: $this->objectService);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(
			['error' => 'Ambiguous field naam at position 4.', 'position' => 4, 'term' => 'naam:x'],
			$response->getData()
		);
	}

	public function testAMagicListingNegotiatedAsJsonLdIsAGraph(): void {
		$serializer = $this->createMock(JsonLdSerializer::class);
		$serializer->expects($this->once())->method('wantsJsonLd')->with($this->request)->willReturn(true);
		$serializer->expects($this->once())->method('serializeCollectionIn')
			->with(['results' => [['naam' => 'A']], 'total' => 1], $this->anything())
			->willReturn(['@context' => [], '@graph' => [['@id' => 'u-1']]]);
		$register = new Register();
		$schema = new Schema();

		$response = $this->call(
			$this->controller(serializer: $serializer),
			'magicListingResponse',
			['results' => [['naam' => 'A']], 'total' => 1],
			['query' => ['_empty' => true], 'params' => [], 'resolved' => ['registerEntity' => $register, 'schemaEntity' => $schema]]
		);

		$this->assertSame(['@context' => [], '@graph' => [['@id' => 'u-1']]], $response->getData());
		$this->assertSame('application/ld+json', $response->getHeaders()['Content-Type']);
		$this->assertSame('Accept', $response->getHeaders()['Vary']);
	}

	public function testMagicFacetsAreComputedThroughTheListFacetCacheAndKept(): void {
		$responses = $this->createMock(FacetResponseCache::class);
		$responses->method('get')->willReturn(null);
		$responses->expects($this->once())->method('put')
			->with($this->isType('string'), $this->callback(fn (array $kept): bool => in_array(['status' => ['open' => 2]], $kept, true)));
		$this->services[ListFacetCache::class] = new ListFacetCache($responses, $this->userSession, $this->groupManager);

		$magicMapper = $this->createMock(MagicMapper::class);
		$magicMapper->expects($this->once())->method('getSimpleFacetsFromRegisterSchemaTable')->willReturn(['status' => ['open' => 2]]);

		$facets = $this->call(
			$this->controller(),
			'magicFacets',
			['magicMapper' => $magicMapper, 'query' => ['_facets' => ['status']], 'resolved' => ['registerEntity' => new Register(), 'schemaEntity' => new Schema()]]
		);

		$this->assertSame(['status' => ['open' => 2]], $facets);
	}

	public function testMagicFacetsComeFromTheCacheWithoutComputing(): void {
		$responses = $this->createMock(FacetResponseCache::class);
		$responses->method('get')->willReturn(['listFacets' => ['status' => ['dicht' => 1]]]);
		$this->services[ListFacetCache::class] = new ListFacetCache($responses, $this->userSession, $this->groupManager);
		$magicMapper = $this->createMock(MagicMapper::class);
		$magicMapper->expects($this->never())->method('getSimpleFacetsFromRegisterSchemaTable');

		$facets = $this->call(
			$this->controller(),
			'magicFacets',
			['magicMapper' => $magicMapper, 'query' => [], 'resolved' => ['registerEntity' => new Register(), 'schemaEntity' => new Schema()]]
		);

		$this->assertSame(['status' => ['dicht' => 1]], $facets);
	}

	private function show(ShowServices $services): ObjectShow {
		$schema = new Schema();
		$schema->setId(4);
		return new ObjectShow(
			id: 'u-1',
			path: ['zaken', 'persoon'],
			resolved: ['register' => 7, 'schema' => 4, 'registerEntity' => new Register(), 'schemaEntity' => $schema],
			services: $services
		);
	}

	private function showServices(?ObjectOperationsInterface $objects = null): ShowServices {
		return new ShowServices(
			objects: $objects ?? $this->createMock(ObjectOperationsInterface::class),
			permissions: $this->createMock(PermissionHandlerInterface::class),
			names: $this->createMock(CacheHandlerInterface::class)
		);
	}

	private function relationshipGrantsDeclared(): void {
		$resolver = $this->createMock(PartyRelationshipGrantResolver::class);
		$resolver->method('declaresAny')->willReturn(true);
		$this->services[PartyRelationshipGrantResolver::class] = $resolver;
	}

	public function testNoGrantReadsARecordThatDoesNotExist(): void {
		$this->relationshipGrantsDeclared();
		$this->objectService->expects($this->once())->method('find')
			->with('u-1', $this->anything(), false, true)
			->willThrowException(new DoesNotExistException('gone'));

		$this->assertNull(
			$this->call($this->controller(), 'grantedOnThisRecord', $this->show($this->showServices()), new ObjectReadOptions(params: [], admin: false))
		);
	}

	public function testNoGrantReadsARecordTheUnscopedFindDoesNotAnswer(): void {
		$this->relationshipGrantsDeclared();
		$this->objectService->expects($this->once())->method('find')->with('u-1', $this->anything(), false, true)->willReturn(null);

		$this->assertNull(
			$this->call($this->controller(), 'grantedOnThisRecord', $this->show($this->showServices()), new ObjectReadOptions(params: [], admin: false))
		);
	}

	public function testAMovedObjectWhoseNewAddressAsksForAPurposeIsRefusedThere(): void {
		$lookup = $this->createMock(MovedObjectLookupInterface::class);
		$lookup->expects($this->once())->method('movedFrom')->with('u-1', '7', '4', true)
			->willReturn(['register' => 'archief', 'schema' => 'persoon', 'uuid' => 'u-1']);
		$this->services[MovedObjectLookupInterface::class] = $lookup;

		$archive = new Register();
		$archive->setSlug('archief');
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('setRegister')->with('archief');
		$objects->method('getCurrentRegisterEntity')->willReturn($archive);
		$objects->method('getCurrentSchemaEntity')->willReturn(new Schema());

		$guard = $this->createMock(PurposeGuard::class);
		$guard->expects($this->once())->method('enforce')->with($archive)
			->willThrowException(new PurposeRefusedException(rule: 'purpose_required', reason: 'A purpose is required.'));
		$this->objectService->expects($this->never())->method('find');

		$response = $this->call(
			$this->controller(guard: $guard),
			'movedShow',
			$this->show($this->showServices($objects)),
			new ObjectReadOptions(params: [], admin: false)
		);

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(403, $response->getStatus());
		$this->assertSame('PURPOSE_REFUSED', $response->getData()['error']);
		$this->assertSame('purpose_required', $response->getData()['rule']);
	}

	public function testTheDeletionAnalysisOfAnUnreadableObjectIs404(): void {
		$objects = $this->createMock(ObjectHandlerAccessInterface::class);
		$objects->expects($this->once())->method('find')->with('u-1', $this->anything(), true, true)->willReturn(null);
		$objects->expects($this->never())->method('getDeleteHandler');

		$response = $this->call(
			$this->controller(),
			'deletionAnalysisResponse',
			new ObjectDeleteRoute(id: 'u-1', register: 'zaken', schema: 'persoon', objectService: $objects)
		);

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Object not found'], $response->getData());
	}

	public function testALockTheCallerMayNotTakeIs403WithTheReason(): void {
		$this->objectService->expects($this->once())->method('lockObject')
			->willThrowException(new NotAuthorizedException('You may not lock this object'));

		$response = $this->controller()->lock(register: 'zaken', schema: 'persoon', id: 'u-1');

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['error' => 'You may not lock this object'], $response->getData());
	}

	public function testACopyIntoARegisterThatDoesNotResolveIs404(): void {
		$this->signedIn();
		$this->objectService->method('find')->willReturn(new ObjectEntity());
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('setRegister')->with('ghost')->willThrowException(new DoesNotExistException('none'));
		$objects->method('getCurrentRegisterEntity')->willReturn(null);
		$objects->expects($this->never())->method('saveObject');

		$response = $this->controller()->copy(register: 'ghost', schema: 'persoon', id: 'u-1', objectService: $objects);

		$this->assertSame(404, $response->getStatus());
		$this->assertStringContainsString('ghost', $response->getData()['message']);
	}

	public function testAnObjectTheFindFailsOnIsNotFoundWithTheReason(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('find')->with('u-1', $this->anything(), false, false)
			->willThrowException(new RuntimeException('table missing'));

		$response = $this->call(
			$this->controller(),
			'readableObject',
			new ObjectRef(register: 'zaken', schema: 'persoon', id: 'u-1'),
			$objects,
			false
		);

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'table missing'], $response->getData());
	}
}
