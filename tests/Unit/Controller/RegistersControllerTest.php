<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use Exception;
use OCA\OpenRegister\Controller\RegistersController;
use OCA\OpenRegister\Db\MagicMapper\StatisticsScope;
use OCA\OpenRegister\Tests\Support\AuditStatisticsCalls;
use OCA\OpenRegister\Tests\Unit\Controller\Support\RegistersControllerFactory;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\DatabaseConstraintException;
use OCA\OpenRegister\Service\Configuration\GitHubHandler;
use OCA\OpenRegister\Service\ConfigurationService;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\MigrationPackService;
use OCA\OpenRegister\Service\OasService;
use OCA\OpenRegister\Service\Registers\RegisterCacheHandler;
use OCA\OpenRegister\Service\RegisterService;
use OCA\OpenRegister\Files\Service\UploadService;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\DB\Exception as DBException;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileWrite;
use OCA\OpenRegister\Kernel\Contracts\Value\ImportRequest;

/**
 * Unit tests for RegistersController
 *
 * @package OCA\OpenRegister\Tests\Unit\Controller
 */

class RegistersControllerTest extends TestCase {
	private RegistersController $controller;
	private IRequest&MockObject $request;
	private RegisterService&MockObject $registerService;
	private MagicMapper&MockObject $objectMapper;
	private UploadService&MockObject $uploadService;
	private LoggerInterface&MockObject $logger;
	private IUserSession&MockObject $userSession;
	private ConfigurationService&MockObject $configurationService;
	private AuditTrailMapper&MockObject $auditTrailMapper;
	private ExportService&MockObject $exportService;
	private ImportService&MockObject $importService;
	private SchemaMapper&MockObject $schemaMapper;
	private RegisterMapper&MockObject $registerMapper;
	private GitHubHandler&MockObject $githubService;
	private IAppManager&MockObject $appManager;
	private OasService&MockObject $oasService;
	private IGroupManager&MockObject $groupManager;
	private \Psr\Container\ContainerInterface&MockObject $container;

	/**
	 * The register model service the container hands out, when a test sets one.
	 *
	 * @var (\OCA\OpenRegister\Service\Schemas\RegisterModelService&MockObject)|null
	 */
	private ?\OCA\OpenRegister\Service\Schemas\RegisterModelService $modelService = null;
	private \OCA\OpenRegister\Kernel\Contracts\Core\AppImportJobOwnersInterface&MockObject $appImportJobRecorder;

	/**
	 * The user the mocked session resolves to. Defaults to an admin so write
	 * and authenticated-read tests pass; tests exercising the @PublicPage
	 * read-visibility guard set this to null to simulate an anonymous caller.
	 */
	private ?\OCP\IUser $currentUser = null;

	/**
	 * Whether the signed-in user of the mocked session is an administrator.
	 */
	private bool $currentUserIsAdmin = true;

	/**
	 * The grant ceiling the container hands out, when a test sets one.
	 */
	private ?\OCA\OpenRegister\Service\Authorization\GrantCeiling $grantCeiling = null;

	/**
	 * The schemas the ceiling's permission check was asked about, by slug and action.
	 *
	 * @var array<int, string>
	 */
	private array $askedAbout = [];

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->registerService = $this->createMock(RegisterService::class);
		$this->objectMapper = $this->createMock(MagicMapper::class);
		$this->uploadService = $this->createMock(UploadService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->configurationService = $this->createMock(ConfigurationService::class);
		$this->auditTrailMapper = $this->createMock(AuditTrailMapper::class);
		$this->exportService = $this->createMock(ExportService::class);
		$this->importService = $this->createMock(ImportService::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->githubService = $this->createMock(GitHubHandler::class);
		$this->appManager = $this->createMock(IAppManager::class);
		$this->oasService = $this->createMock(OasService::class);
		$this->groupManager = $this->createMock(IGroupManager::class);

		// Default to an authenticated admin so write tests and authenticated-read
		// tests behave as before. Anonymous-read tests set $this->currentUser = null.
		$this->currentUser = $this->createMock(\OCP\IUser::class);
		$this->currentUser->method('getUID')->willReturn('admin');
		$this->userSession->method('getUser')->willReturnCallback(fn () => $this->currentUser);
		$this->groupManager->method('isAdmin')->willReturnCallback(fn () => $this->currentUser !== null && $this->currentUserIsAdmin === true);
		$this->groupManager->method('getUserGroupIds')->willReturn(['admin']);

		// checkRegisterManagePermission() resolves IGroupManager via the container
		// on its no-authorization (admin-only) branch — return the stubbed one.
		$this->container = $this->createMock(\Psr\Container\ContainerInterface::class);
		$this->appImportJobRecorder = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\AppImportJobOwnersInterface::class);
		$this->container->method('get')->willReturnCallback(function ($id) {
			if ($id === \OCP\IGroupManager::class) {
				return $this->groupManager;
			}
			if ($id === \OCA\OpenRegister\Kernel\Contracts\Core\AppImportJobOwnersInterface::class) {
				return $this->appImportJobRecorder;
			}
			if ($id === \OCA\OpenRegister\Service\Schemas\RegisterModelService::class) {
				return $this->modelService;
			}
			if ($id === \OCA\OpenRegister\Service\Authorization\GrantCeiling::class) {
				return $this->grantCeiling;
			}
			return null;
		});

		$this->controller = RegistersControllerFactory::create(
			$this->request,
			$this->registerService,
			$this->objectMapper,
			$this->uploadService,
			$this->logger,
			$this->userSession,
			$this->configurationService,
			$this->auditTrailMapper,
			$this->exportService,
			$this->importService,
			$this->schemaMapper,
			$this->registerMapper,
			$this->githubService,
			$this->appManager,
			$this->oasService,
			$this->container,
			$this->groupManager,
			$this->createMock(RegisterCacheHandler::class),
			new \OCA\OpenRegister\Service\Serializer\RegisterSerializer($this->schemaMapper, $this->logger),
			$this->createMock(MigrationPackService::class)
		);
	}

	public function testIndexReturnsRegisters(): void {
		$register = new Register();

		$this->request->method('getParams')->willReturn([]);
		$this->registerService->method('findAll')->willReturn([$register]);

		$result = $this->controller->index();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(200, $result->getStatus());
	}

	public function testIndexWithPagination(): void {
		$this->request->method('getParams')->willReturn([
			'_limit' => '10',
			'_page' => '2',
		]);
		$this->registerService->method('findAll')->willReturn([]);

		$result = $this->controller->index();

		$this->assertSame(200, $result->getStatus());
	}

	public function testShowReturnsRegister(): void {
		$register = new Register();

		// Authenticated caller (setUp default) — the read-visibility guard does not apply.
		$this->request->method('getParam')->willReturn([]);
		$this->registerService->method('find')->willReturn($register);

		$result = $this->controller->show(1);

		$this->assertSame(200, $result->getStatus());
	}

	/**
	 * @return void
	 *
	 * @spec openspec/specs/deprecate-published-metadata/spec.md#scenario-anonymous-registerschema-visibility-uses-rbac-not-columns
	 */
	public function testShowAnonymousUnpublishedRegisterReturns401(): void {
		// Anonymous (no user) + register without public read → 401 (RBAC visibility guard).
		// Use a real Register entity so getAuthorization() (a __call magic) works without mocking.
		$this->currentUser = null;
		$register = $this->createRealRegister(1, 'Private');
		// No authorization set → getAuthorization() returns null → isPublicReadable = false.

		$this->request->method('getParam')->willReturn([]);
		$this->registerService->method('find')->willReturn($register);

		$result = $this->controller->show(1);

		$this->assertSame(401, $result->getStatus());
	}

	/**
	 * @return void
	 *
	 * @spec openspec/specs/deprecate-published-metadata/spec.md#scenario-anonymous-registerschema-visibility-uses-rbac-not-columns
	 */
	public function testShowAnonymousPublishedRegisterReturns200(): void {
		// Anonymous + register with public read authorization → 200.
		// Use a real Register entity so getAuthorization() (a __call magic) works without mocking.
		$this->currentUser = null;
		$register = $this->createRealRegister(1, 'Public');
		$register->setAuthorization(['read' => ['public']]);

		$this->request->method('getParam')->willReturn([]);
		$this->registerService->method('find')->willReturn($register);

		$result = $this->controller->show(1);

		$this->assertSame(200, $result->getStatus());
	}

	public function testShowAnonymousRegisterWithAMarkedPublicRuleReturns200(): void {
		// `{"group": "public"}` without match reads like `"public"`, also when marked.
		$this->currentUser = null;
		$register = $this->createRealRegister(1, 'Public');
		$register->setAuthorization(['read' => [['group' => 'public', 'crossOrganisation' => true]]]);

		$this->request->method('getParam')->willReturn([]);
		$this->registerService->method('find')->willReturn($register);

		$this->assertSame(200, $this->controller->show(1)->getStatus());
	}

	/**
	 * @return void
	 *
	 * @spec openspec/specs/deprecate-published-metadata/spec.md#scenario-anonymous-registerschema-visibility-uses-rbac-not-columns
	 */
	public function testIndexAnonymousFiltersUnpublishedRegisters(): void {
		// Anonymous list returns only registers whose authorization grants public read.
		// Use real Register entities so getAuthorization() (a __call magic) works without mocking.
		$this->currentUser = null;
		$published = $this->createRealRegister(1, 'Published');
		$published->setAuthorization(['read' => ['public']]);

		$unpublished = $this->createRealRegister(2, 'Unpublished');
		// No authorization set → getAuthorization() returns null → isPublicReadable = false.

		$this->request->method('getParams')->willReturn([]);
		$this->registerService->method('findAll')->willReturn([$published, $unpublished]);

		$result = $this->controller->index();
		$data = $result->getData();

		$this->assertSame(200, $result->getStatus());
		$ids = array_map(fn ($r) => $r['id'], $data['results']);
		$this->assertContains(1, $ids);
		$this->assertNotContains(2, $ids);
	}

	private function createRealRegister(int $id = 1, string $title = 'Test'): Register {
		$register = new Register();
		$ref = new \ReflectionClass($register);
		$prop = $ref->getProperty('id');
		$prop->setAccessible(true);
		$prop->setValue($register, $id);
		$register->setTitle($title);
		return $register;
	}

	/**
	 * Set schemas on a Register via reflection (setSchemas uses named args which break Entity::setter)
	 */
	private function setRegisterSchemas(Register $register, array $schemaIds): void {
		$ref = new \ReflectionClass($register);
		$prop = $ref->getProperty('schemas');
		$prop->setAccessible(true);
		$prop->setValue($register, $schemaIds);
	}

	/**
	 * Create a real Schema entity (Entity uses __call magic, so mocking getId/getSlug fails)
	 */
	private function createRealSchema(int $id, string $title = 'Schema'): \OCA\OpenRegister\Db\Schema {
		$schema = new \OCA\OpenRegister\Db\Schema();
		$ref = new \ReflectionClass($schema);
		$prop = $ref->getProperty('id');
		$prop->setAccessible(true);
		$prop->setValue($schema, $id);
		$schema->setTitle($title);
		return $schema;
	}

	/**
	 * Create a real ObjectEntity (Entity uses __call magic, so mocking getId/getUuid fails)
	 */
	private function createRealObjectEntity(int $id, string $uuid = 'uuid-123'): \OCA\OpenRegister\Db\ObjectEntity {
		$obj = new \OCA\OpenRegister\Db\ObjectEntity();
		$ref = new \ReflectionClass($obj);
		$prop = $ref->getProperty('id');
		$prop->setAccessible(true);
		$prop->setValue($obj, $id);
		$obj->setUuid($uuid);
		return $obj;
	}

	public function testCreateReturnsCreatedRegister(): void {
		$register = $this->createRealRegister(1, 'New Register');

		$this->request->method('getParams')->willReturn(['title' => 'New Register']);
		$this->registerService->method('createFromArray')->willReturn($register);

		$result = $this->controller->create();

		$this->assertSame(201, $result->getStatus());
		$this->assertSame('New Register', $this->dataOf($result)['title']);
	}

	/**
	 * The answer's data as an array, whether it is the entity or its serialisation.
	 *
	 * @param \OCP\AppFramework\Http\JSONResponse $result The answer.
	 *
	 * @return array<string, mixed> The data.
	 */
	private function dataOf(\OCP\AppFramework\Http\JSONResponse $result): array {
		$data = $result->getData();
		if ($data instanceof \JsonSerializable) {
			$data = $data->jsonSerialize();
		}

		return (array)$data;
	}

	public function testCreateRemovesInternalParamsAndId(): void {
		$register = $this->createRealRegister(1, 'Test');

		$this->request->method('getParams')->willReturn([
			'_route' => 'test',
			'id' => 5,
			'title' => 'Test',
		]);
		$this->registerService->expects($this->once())
			->method('createFromArray')
			->with($this->callback(function ($data) {
				return !isset($data['_route']) && !isset($data['id']) && isset($data['title']);
			}))
			->willReturn($register);

		$this->controller->create();
	}

	public function testCreateRejectsInvalidLanguageCode(): void {
		$this->request->method('getParams')->willReturn(['title' => 'Test', 'languages' => ['nl', 'invalid!!']]);
		$this->registerService->expects($this->never())->method('createFromArray');

		$result = $this->controller->create();

		$this->assertSame(400, $result->getStatus());
		$this->assertSame('Invalid language code: invalid!!', $result->getData()['error']);
	}

	public function testCreateReturns500OnGenericException(): void {
		$this->request->method('getParams')->willReturn(['title' => 'Test']);
		$this->registerService->method('createFromArray')
			->willThrowException(new Exception('Create failed'));

		$result = $this->controller->create();

		$this->assertSame(500, $result->getStatus());
		$data = $result->getData();
		$this->assertArrayHasKey('error', $data);
	}

	public function testUpdateReturnsUpdatedRegister(): void {
		$register = $this->createRealRegister(1, 'Updated');

		$this->request->method('getParams')->willReturn(['title' => 'Updated']);
		$this->registerService->method('updateFromArray')->willReturn($register);

		$result = $this->controller->update(1);

		$this->assertSame(200, $result->getStatus());
	}

	/**
	 * A register update whose languages hold an invalid code is refused with 400 and stores nothing.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-validate-language-codes
	 * @e2e register-i18n::validate-language-codes
	 *
	 * @return void
	 */
	public function testUpdateRejectsInvalidLanguageCode(): void {
		$this->request->method('getParams')->willReturn(['languages' => ['nl', 'invalid!!']]);
		$this->registerService->expects($this->never())->method('updateFromArray');

		$result = $this->controller->update(1);

		$this->assertSame(400, $result->getStatus());
		$this->assertSame('Invalid language code: invalid!!', $result->getData()['error']);
	}

	public function testUpdateRemovesImmutableFields(): void {
		$register = $this->createRealRegister(1, 'Updated');

		$this->request->method('getParams')->willReturn([
			'id' => 1,
			'organisation' => 'org1',
			'owner' => 'user1',
			'created' => '2024-01-01',
			'title' => 'Updated',
		]);
		$this->registerService->expects($this->once())
			->method('updateFromArray')
			->with(
				$this->equalTo(1),
				$this->callback(function ($data) {
					return !isset($data['id'])
						&& !isset($data['organisation'])
						&& !isset($data['owner'])
						&& !isset($data['created'])
						&& isset($data['title']);
				})
			)
			->willReturn($register);

		$this->controller->update(1);
	}

	public function testPatchDelegatesToUpdate(): void {
		$register = $this->createRealRegister(1, 'Patched');

		$this->request->method('getParams')->willReturn(['title' => 'Patched']);
		$this->registerService->method('updateFromArray')->willReturn($register);

		$result = $this->controller->patch(1);

		$this->assertSame(200, $result->getStatus());
	}

	public function testDestroyReturnsEmptyOnSuccess(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->registerService->method('find')->willReturn($register);
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 0]);

		$result = $this->controller->destroy(1);

		$this->assertSame(200, $result->getStatus());
		$this->assertSame([], $result->getData());
	}

	public function testDestroyReturns404WhenNotFound(): void {
		$this->registerService->method('find')
			->willThrowException(new DoesNotExistException('Not found'));

		$result = $this->controller->destroy(999);

		$this->assertSame(404, $result->getStatus());
	}

	public function testDestroyReturns409OnValidationException(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->registerService->method('find')->willReturn($register);
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 0]);
		$this->registerService->method('delete')
			->willThrowException(new \OCA\OpenRegister\Exception\ValidationException('Objects attached'));

		$result = $this->controller->destroy(1);

		$this->assertSame(409, $result->getStatus());
	}

	public function testDestroyReturns500OnGenericException(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->registerService->method('find')->willReturn($register);
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 0]);
		$this->registerService->method('delete')
			->willThrowException(new Exception('Delete error'));

		$result = $this->controller->destroy(1);

		$this->assertSame(500, $result->getStatus());
	}

	public function testSchemasReturnsSchemasList(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->registerService->method('find')->willReturn($register);

		$schema = new \OCA\OpenRegister\Db\Schema();

		$this->registerMapper->method('getSchemasByRegisterId')->willReturn([$schema]);

		$result = $this->controller->schemas(1);

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertCount(1, $data['results']);
		$this->assertSame(1, $data['total']);
	}

	public function testSchemasReturns404WhenRegisterNotFound(): void {
		$this->registerService->method('find')
			->willThrowException(new DoesNotExistException('Not found'));

		$result = $this->controller->schemas(999);

		$this->assertSame(404, $result->getStatus());
	}

	public function testSchemasReturns500OnGenericException(): void {
		$this->registerService->method('find')
			->willThrowException(new Exception('DB error'));

		$result = $this->controller->schemas(1);

		$this->assertSame(500, $result->getStatus());
	}

	/**
	 * The model of a readable register is the service's nodes and edges.
	 *
	 * @spec openspec/specs/schema-diagram/spec.md
	 */
	public function testModelReturnsTheRegistersNodesAndEdges(): void {
		$register = $this->createRealRegister(1, 'Zaken');
		$this->registerService->expects($this->once())->method('find')->with('zaken')->willReturn($register);
		$this->modelService = $this->createMock(\OCA\OpenRegister\Service\Schemas\RegisterModelService::class);
		$model = ['nodes' => [['id' => '1', 'title' => 'Zaak']], 'edges' => []];
		$this->modelService->expects($this->once())->method('model')->with($register)->willReturn($model);

		$result = $this->controller->model('zaken');

		$this->assertSame(200, $result->getStatus());
		$this->assertSame($model, $result->getData());
	}

	/**
	 * A register the caller cannot read is a 404, and no model is built.
	 *
	 * @spec openspec/specs/schema-diagram/spec.md
	 */
	public function testModelReturns404WhenRegisterNotFound(): void {
		$this->registerService->method('find')->willThrowException(new DoesNotExistException('Not found'));
		$this->modelService = $this->createMock(\OCA\OpenRegister\Service\Schemas\RegisterModelService::class);
		$this->modelService->expects($this->never())->method('model');

		$result = $this->controller->model(999);

		$this->assertSame(404, $result->getStatus());
		$this->assertSame(['error' => 'Register not found'], $result->getData());
	}

	/**
	 * A failure is a 500 that does not repeat the cause.
	 *
	 * @spec openspec/specs/schema-diagram/spec.md
	 */
	public function testModelReturns500WithoutTheCause(): void {
		$this->registerService->method('find')->willReturn($this->createRealRegister(1, 'Zaken'));
		$this->modelService = $this->createMock(\OCA\OpenRegister\Service\Schemas\RegisterModelService::class);
		$this->modelService->method('model')->willThrowException(new Exception('SQLSTATE secret detail'));

		$result = $this->controller->model(1);

		$this->assertSame(500, $result->getStatus());
		$this->assertSame(['error' => 'The register model could not be read'], $result->getData());
	}

	public function testUpdateReturnsErrorOnDBException(): void {
		$this->request->method('getParams')->willReturn(['title' => 'Updated']);
		$this->registerService->method('updateFromArray')
			->willThrowException(new DBException('Constraint violation'));

		$result = $this->controller->update(1);

		// DBException is caught and wrapped with DatabaseConstraintException
		$this->assertInstanceOf(\OCP\AppFramework\Http\JSONResponse::class, $result);
		$data = $result->getData();
		$this->assertArrayHasKey('error', $data);
	}

	public function testShowReturns404WhenNotFound(): void {
		// Regression guard: show() previously had no try/catch, so an
		// unknown id/uuid/slug let DoesNotExistException propagate
		// uncaught, surfacing to callers as Nextcloud's HTML 500 error
		// page instead of a clean JSON 404 (caught live via the
		// openregister-register-resolver Newman collection). show() now
		// mirrors SchemasController::show()'s catch(DoesNotExistException)
		// -> 404 pattern.
		$this->request->method('getParam')->willReturn([]);
		$this->registerService->method('find')
			->willThrowException(new DoesNotExistException('Not found'));

		$result = $this->controller->show(999);

		$this->assertInstanceOf(\OCP\AppFramework\Http\JSONResponse::class, $result);
		$this->assertEquals(404, $result->getStatus());
		$this->assertArrayHasKey('error', $result->getData());
	}

	public function testExportReturns400OnException(): void {
		$this->request->method('getParam')->willReturn('configuration');
		$this->registerService->method('find')
			->willThrowException(new Exception('Export error'));

		$result = $this->controller->export(1);

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(400, $result->getStatus());
	}

	public function testImportReturns400WhenNoFile(): void {
		$this->request->method('getUploadedFile')->willReturn(null);

		$result = $this->controller->import(1);

		$this->assertSame(400, $result->getStatus());
		$this->assertSame('No file uploaded', $result->getData()['error']);
	}

	public function testPublishToGitHubReturns400WhenMissingParams(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->registerMapper->method('find')->willReturn($register);
		$this->request->method('getParams')->willReturn([]);

		$result = $this->controller->publishToGitHub(1);

		$this->assertSame(400, $result->getStatus());
		$this->assertStringContainsString('Owner and repo', $result->getData()['error']);
	}

	public function testPublishToGitHubReturns404WhenRegisterNotFound(): void {
		$this->registerMapper->method('find')
			->willThrowException(new DoesNotExistException('Not found'));

		$result = $this->controller->publishToGitHub(999);

		$this->assertSame(404, $result->getStatus());
	}

	public function testStatsReturnsRegisterStatistics(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->registerService->method('find')->willReturn($register);

		$result = $this->controller->stats(1);

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertArrayHasKey('register', $data);
	}

	public function testStatsReturns404WhenNotFound(): void {
		$this->registerService->method('find')
			->willThrowException(new DoesNotExistException('Not found'));

		$result = $this->controller->stats(999);

		$this->assertSame(404, $result->getStatus());
	}

	public function testStatsReturns500OnGenericException(): void {
		$this->registerService->method('find')
			->willThrowException(new Exception('Error'));

		$result = $this->controller->stats(1);

		$this->assertSame(500, $result->getStatus());
	}

	public function testIndexThrowsOnException(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->registerService->method('findAll')
			->willThrowException(new Exception('DB error'));

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('DB error');
		$this->controller->index();
	}

	public function testUpdateThrowsOnGenericException(): void {
		$this->request->method('getParams')->willReturn(['title' => 'Updated']);
		$this->registerService->method('updateFromArray')
			->willThrowException(new Exception('Update error'));

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Update error');
		$this->controller->update(1);
	}

	public function testCreateReturns409OnDBException(): void {
		$this->request->method('getParams')->willReturn(['title' => 'Dup']);
		$this->registerService->method('createFromArray')
			->willThrowException(new DBException('Duplicate entry'));

		$result = $this->controller->create();

		// DBException is caught and returns error response
		$this->assertInstanceOf(JSONResponse::class, $result);
		$data = $result->getData();
		$this->assertArrayHasKey('error', $data);
	}

	public function testPublishToGitHubReturns500OnException(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->registerMapper->method('find')->willReturn($register);
		$this->request->method('getParams')->willReturn([
			'owner' => 'org',
			'repo' => 'repo',
		]);
		$this->oasService->method('createOas')
			->willThrowException(new Exception('Push failed'));

		$result = $this->controller->publishToGitHub(1);

		$this->assertSame(500, $result->getStatus());
	}

	public function testImportReturns400OnException(): void {
		$this->request->method('getUploadedFile')->willReturn([
			'name' => 'import.csv',
			'tmp_name' => '/tmp/import.csv',
			'size' => 1024,
		]);
		$this->registerService->method('find')
			->willThrowException(new Exception('Import error'));

		$result = $this->controller->import(1);

		$this->assertSame(400, $result->getStatus());
	}

	// NOTE: publish()/depublish() endpoint tests removed — the
	// RegistersController publish/depublish endpoints were retired for
	// security (commit 29b1de3af, H1). publishToGitHub() (tested below)
	// is a separate, still-supported method.

	public function testPatchThrowsWhenNotFound(): void {
		$this->request->method('getParams')->willReturn(['title' => 'Patched']);
		$this->registerService->method('updateFromArray')
			->willThrowException(new DoesNotExistException('Not found'));

		$this->expectException(DoesNotExistException::class);
		$this->controller->patch(999);
	}

	// ── Export format tests ────────────────────────────────────────────

	public function testExportConfigurationFormatSuccess(): void {
		$register = $this->createRealRegister(1, 'Test');
		$register->setSlug('test-register');
		$this->request->method('getParam')->willReturnMap([
			['format', 'configuration', 'configuration'],
			['includeObjects', false, false],
			['schema', null, null],
		]);
		$this->registerService->method('find')->willReturn($register);
		$this->configurationService->method('exportConfig')->willReturn([
			'info' => ['title' => 'Test'],
		]);

		$result = $this->controller->export(1);

		$this->assertInstanceOf(\OCP\AppFramework\Http\DataDownloadResponse::class, $result);
		$this->assertMatchesRegularExpression('/filename=test-register_\d{4}-\d{2}-\d{2}_\d{6}\.json$/', $result->getHeaders()['Content-Disposition']);
		$this->assertSame('application/json', $result->getHeaders()['Content-Type']);
	}

	public function testExportCsvMissingSchemaReturns400(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->request->method('getParam')->willReturnMap([
			['format', 'configuration', 'csv'],
			['includeObjects', false, false],
			['schema', null, null],
		]);
		$this->registerService->method('find')->willReturn($register);

		$result = $this->controller->export(1);

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(400, $result->getStatus());
		$this->assertSame('CSV export requires a specific schema to be selected', $result->getData()['error']);
	}

	// NOTE: publish()/depublish() success tests removed — endpoints retired
	// for security (commit 29b1de3af, H1).

	// ── PublishToGitHub success test ───────────────────────────────────

	public function testPublishToGitHubSuccess(): void {
		$register = $this->createRealRegister(1, 'Test');
		$register->setSlug('test-register');
		$this->registerMapper->method('find')->willReturn($register);
		$this->request->method('getParams')->willReturn([
			'owner' => 'testorg',
			'repo' => 'testrepo',
			'path' => 'api/test.yaml',
			'branch' => 'main',
		]);
		$this->oasService->method('createOas')->willReturn([
			'openapi' => '3.0.0',
			'info' => ['title' => 'Test'],
		]);
		$this->githubService->method('getFileSha')->willReturn('abc123');
		$this->githubService->method('publishConfiguration')->willReturn([
			'commit_sha' => 'sha456',
			'commit_url' => 'https://github.com/testorg/testrepo/commit/sha456',
			'file_url' => 'https://github.com/testorg/testrepo/blob/main/api/test.yaml',
		]);
		$this->githubService->method('getRepositoryInfo')->willReturn([
			'default_branch' => 'main',
		]);

		$result = $this->controller->publishToGitHub(1);

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertTrue($data['success']);
	}

	// ── Stats edge cases ──────────────────────────────────────────────

	public function testStatsContainsExpectedKeys(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->registerService->method('find')->willReturn($register);

		$result = $this->controller->stats(1);

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertArrayHasKey('register', $data);
		$this->assertArrayNotHasKey('message', $data);
		$this->assertSame(['register', 'objectCount', 'objects_count', 'objects', 'logs', 'files', 'schemas'], array_keys($data));
	}

	public function testStatsCountsTheRegistersObjectsAndAuditLogScopedToIt(): void {
		$register = $this->createRealRegister(7, 'Test');
		$this->setRegisterSchemas($register, [10, 11]);
		$this->registerService->method('find')->willReturn($register);
		$this->objectMapper->expects($this->once())->method('getStatistics')
			->with($this->callback(static fn ($scope): bool => $scope->registerId === 7 && $scope->schemaId === null))
			->willReturn(['total' => 12, 'invalid' => 1, 'deleted' => 2, 'locked' => 3, 'size' => 4096]);
		$this->auditTrailMapper->expects($this->once())->method('statisticsTotals')
			->with($this->callback(static fn ($scope): bool => $scope->registerId === 7))
			->willReturn(['total' => 5, 'size' => 900]);

		$data = $this->controller->stats(7)->getData();

		$this->assertSame(12, $data['objectCount']);
		$this->assertSame(12, $data['objects_count']);
		$this->assertSame(['total' => 12, 'invalid' => 1, 'deleted' => 2, 'locked' => 3, 'size' => 4096], $data['objects']);
		$this->assertSame(['total' => 5, 'size' => 900], $data['logs']);
		$this->assertSame(['total' => 0, 'size' => 0], $data['files']);
		$this->assertSame(2, $data['schemas']);
	}

	public function testStatsDefaultsMissingCountsAndHidesTheAuditLogFromANonAdmin(): void {
		$this->registerService->method('find')->willReturn($this->createRealRegister(3, 'Test'));
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 2]);
		$this->currentUserIsAdmin = false;
		$this->auditTrailMapper->expects($this->never())->method('statisticsTotals');

		$data = $this->controller->stats(3)->getData();

		$this->assertSame(['total' => 2, 'invalid' => 0, 'deleted' => 0, 'locked' => 0, 'size' => 0], $data['objects']);
		$this->assertSame(['total' => 0, 'size' => 0], $data['logs']);
		$this->assertSame(0, $data['schemas']);
	}

	public function testStatsDoesNotLeakAnUnexpectedFailure(): void {
		$this->registerService->method('find')->willReturn($this->createRealRegister(3, 'Test'));
		$this->objectMapper->method('getStatistics')->willThrowException(new Exception('table oc_secret gone'));

		$result = $this->controller->stats(3);

		$this->assertSame(500, $result->getStatus());
		$this->assertStringNotContainsString('oc_secret', (string)json_encode($result->getData()));
	}

	// ── Create with all fields ────────────────────────────────────────

	public function testCreateWithFullParams(): void {
		$register = $this->createRealRegister(1, 'Full Register');

		$this->request->method('getParams')->willReturn([
			'title' => 'Full Register',
			'description' => 'A register with all fields',
			'version' => '2.0.0',
		]);
		$this->registerService->method('createFromArray')->willReturn($register);

		$result = $this->controller->create();

		$this->assertSame(201, $result->getStatus());
	}

	// ── Destroy with DatabaseConstraintException ──────────────────────

	/**
	 * A constraint failure on delete is a conflict, answered through the
	 * exception-translation trait (apphost-settings-plane, task 3.2).
	 *
	 * @spec openspec/specs/apphost-settings-plane/spec.md#requirement-exception-to-http-translation-consumable
	 */
	public function testDestroyReturns409OnDatabaseConstraintException(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->registerService->method('find')->willReturn($register);
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 0]);
		$this->registerService->method('delete')
			->willThrowException(new DatabaseConstraintException('Foreign key constraint'));

		$result = $this->controller->destroy(1);

		// A typed conflict keeps its status and its message.
		$this->assertSame(409, $result->getStatus());
		$this->assertSame('Foreign key constraint', $result->getData()['message']);
	}

	/**
	 * An untyped failure on delete answers a generic 500 and leaks no detail.
	 *
	 * @spec openspec/specs/apphost-settings-plane/spec.md#requirement-exception-to-http-translation-consumable
	 */
	public function testDestroyHidesAnUntypedFailure(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->registerService->method('find')->willReturn($register);
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 0]);
		$this->registerService->method('delete')
			->willThrowException(new \RuntimeException('SQLSTATE[HY000] secret table detail'));

		$result = $this->controller->destroy(1);

		$this->assertSame(500, $result->getStatus());
		$this->assertSame(['error' => 'Internal server error'], $result->getData());
	}

	// ── Objects with pagination params ────────────────────────────────

	// ── Update with DoesNotExistException ─────────────────────────────

	public function testUpdateReturnsErrorOnDoesNotExist(): void {
		$this->request->method('getParams')->willReturn(['title' => 'Updated']);
		$this->registerService->method('updateFromArray')
			->willThrowException(new DoesNotExistException('Not found'));

		$this->expectException(DoesNotExistException::class);
		$this->controller->update(999);
	}

	// ── Index extended tests ─────────────────────────────────────────

	public function testIndexWithOffsetParam(): void {
		$this->request->method('getParams')->willReturn([
			'_limit' => '5',
			'_offset' => '10',
		]);
		$this->registerService->expects($this->once())
			->method('findAll')
			->with(
				$this->equalTo(5),
				$this->equalTo(10),
				$this->anything(),
				$this->anything(),
				$this->anything(),
				$this->anything()
			)
			->willReturn([]);

		$result = $this->controller->index();

		$this->assertSame(200, $result->getStatus());
		$this->assertSame([], $result->getData()['results']);
	}

	public function testIndexWithFiltersParam(): void {
		$this->request->method('getParams')->willReturn([
			'filters' => ['title' => 'Test'],
		]);
		$this->registerService->expects($this->once())
			->method('findAll')
			->with(
				$this->isNull(),
				$this->isNull(),
				$this->equalTo(['title' => 'Test']),
				$this->anything(),
				$this->anything(),
				$this->anything()
			)
			->willReturn([]);

		$result = $this->controller->index();

		$this->assertSame(200, $result->getStatus());
	}

	public function testIndexWithExtendAsString(): void {
		$this->request->method('getParams')->willReturn([
			'_extend' => 'schemas',
		]);
		$this->registerService->method('findAll')->willReturn([]);

		$result = $this->controller->index();

		$this->assertSame(200, $result->getStatus());
	}

	public function testIndexWithExtendSchemasExpandsSchemaIds(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->setRegisterSchemas($register, [10, 20]);

		$this->request->method('getParams')->willReturn([
			'_extend' => ['schemas'],
		]);
		$this->registerService->method('findAll')->willReturn([$register]);

		$schema1 = new \OCA\OpenRegister\Db\Schema();
		$schema1->setId(10);
		$schema1->setTitle('Schema A');
		$schema2 = new \OCA\OpenRegister\Db\Schema();
		$schema2->setId(20);
		$schema2->setTitle('Schema B');

		$this->schemaMapper->method('find')
			->willReturnCallback(function ($id) use ($schema1, $schema2) {
				if ($id === 10) {
					return $schema1;
				}
				return $schema2;
			});

		$result = $this->controller->index();

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertCount(2, $data['results'][0]['schemas']);
		$this->assertSame('Schema A', $data['results'][0]['schemas'][0]['title']);
	}

	public function testIndexWithExtendSchemasSkipsMissingSchema(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->setRegisterSchemas($register, [10, 999]);

		$this->request->method('getParams')->willReturn([
			'_extend' => ['schemas'],
		]);
		$this->registerService->method('findAll')->willReturn([$register]);

		$schema1 = new \OCA\OpenRegister\Db\Schema();
		$schema1->setId(10);
		$schema1->setTitle('Schema A');

		$this->schemaMapper->method('find')
			->willReturnCallback(function ($id) use ($schema1) {
				if ($id === 10) {
					return $schema1;
				}
				throw new DoesNotExistException('Not found');
			});

		$result = $this->controller->index();

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		// RegisterSerializer::expandSchemas() now RETAINS an orphan schema ID
		// at its original position when the schema cannot be resolved (rather
		// than dropping it), so typed JSON clients still see the reference.
		// Expect both entries: the expanded object (10) and the orphan ID (999).
		$this->assertCount(2, $data['results'][0]['schemas']);
		$this->assertSame(10, $data['results'][0]['schemas'][0]['id']);
		$this->assertSame('Schema A', $data['results'][0]['schemas'][0]['title']);
		$this->assertSame(999, $data['results'][0]['schemas'][1]);
	}

	public function testIndexWithSelfStatsExtend(): void {
		$register = $this->createRealRegister(1, 'Test');

		$this->request->method('getParams')->willReturn([
			'_extend' => ['@self.stats'],
		]);
		$this->registerService->method('findAll')->willReturn([$register]);
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 5]);
		$this->auditTrailMapper->method('statisticsTotals')->willReturn(['total' => 3]);

		$result = $this->controller->index();

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertArrayHasKey('stats', $data['results'][0]);
		$this->assertArrayHasKey('objects', $data['results'][0]['stats']);
		$this->assertArrayHasKey('logs', $data['results'][0]['stats']);
		$this->assertArrayHasKey('files', $data['results'][0]['stats']);
	}

	/**
	 * A non-admin who lists the registers with stats reads no audit trail and sees zero audit totals.
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md#scenario-a-non-admin-lists-the-registers-with-stats
	 *
	 * @return void
	 */
	public function testIndexWithSelfStatsReadsNoAuditTrailForANonAdmin(): void {
		$register = $this->createRealRegister(1, 'Test');

		$this->request->method('getParams')->willReturn([
			'_extend' => ['@self.stats'],
		]);
		$this->registerService->method('findAll')->willReturn([$register]);
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 5]);
		$this->currentUserIsAdmin = false;
		$this->auditTrailMapper->expects($this->never())->method('statisticsTotals');
		$this->auditTrailMapper->expects($this->never())->method('statisticsTotalsPerPair');

		$data = $this->controller->index()->getData();

		$this->assertSame(0, $data['results'][0]['stats']['logs']['total']);
	}//end testIndexWithSelfStatsReadsNoAuditTrailForANonAdmin()

	public function testIndexWithSchemasAndSelfStatsExtend(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->setRegisterSchemas($register, [10]);

		$this->request->method('getParams')->willReturn([
			'_extend' => ['schemas', '@self.stats'],
		]);
		$this->registerService->method('findAll')->willReturn([$register]);

		$schema = new \OCA\OpenRegister\Db\Schema();
		$schema->setId(10);
		$schema->setTitle('Schema A');

		$this->schemaMapper->method('find')->willReturn($schema);
		$this->registerService->method('getSchemaObjectCounts')->willReturn([
			10 => ['total' => 42],
		]);
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 5]);
		$this->auditTrailMapper->method('statisticsTotals')->willReturn(['total' => 3]);

		$result = $this->controller->index();

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		// Schema should have stats attached
		$this->assertArrayHasKey('stats', $data['results'][0]['schemas'][0]);
		$this->assertSame(['total' => 42], $data['results'][0]['schemas'][0]['stats']['objects']);
	}

	public function testIndexWithSchemasAndStatsNoCountForSchema(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->setRegisterSchemas($register, [10]);

		$this->request->method('getParams')->willReturn([
			'_extend' => ['schemas', '@self.stats'],
		]);
		$this->registerService->method('findAll')->willReturn([$register]);

		$schema = new \OCA\OpenRegister\Db\Schema();

		$this->schemaMapper->method('find')->willReturn($schema);
		// Return empty counts — schema 10 is not in the map
		$this->registerService->method('getSchemaObjectCounts')->willReturn([]);
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 0]);
		$this->auditTrailMapper->method('statisticsTotals')->willReturn(['total' => 0]);

		$result = $this->controller->index();

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		// Should have zero stats
		$this->assertSame(['total' => 0], $data['results'][0]['schemas'][0]['stats']['objects']);
	}

	public function testIndexPageConvertsToOffset(): void {
		$this->request->method('getParams')->willReturn([
			'_limit' => '10',
			'_page' => '3',
		]);
		$this->registerService->expects($this->once())
			->method('findAll')
			->with(
				$this->equalTo(10),
				$this->equalTo(20),  // (3-1) * 10 = 20
				$this->anything(),
				$this->anything(),
				$this->anything(),
				$this->anything()
			)
			->willReturn([]);

		$result = $this->controller->index();

		$this->assertSame(200, $result->getStatus());
	}

	// ── Show extended tests ──────────────────────────────────────────

	public function testShowWithSelfStatsExtend(): void {
		$register = $this->createRealRegister(1, 'Test');

		$this->request->method('getParam')->willReturn('@self.stats');
		$this->registerService->method('find')->willReturn($register);
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 10]);
		$this->auditTrailMapper->method('statisticsTotals')->willReturn(['total' => 5]);

		$result = $this->controller->show(1);

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertArrayHasKey('stats', $data);
		$this->assertSame(['total' => 10], $data['stats']['objects']);
		$this->assertSame(['total' => 5], $data['stats']['logs']);
		$this->assertSame(['total' => 0, 'size' => 0], $data['stats']['files']);
	}

	public function testShowWithExtendAsArray(): void {
		$register = $this->createRealRegister(1, 'Test');

		$this->request->method('getParam')->willReturn(['@self.stats']);
		$this->registerService->method('find')->willReturn($register);
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 10]);
		$this->auditTrailMapper->method('statisticsTotals')->willReturn(['total' => 5]);

		$result = $this->controller->show(1);

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertArrayHasKey('stats', $data);
	}

	public function testShowWithoutStatsExtend(): void {
		$register = $this->createRealRegister(1, 'Test');

		$this->request->method('getParam')->willReturn([]);
		$this->registerService->method('find')->willReturn($register);

		$result = $this->controller->show(1);

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertArrayNotHasKey('stats', $data);
	}

	// ── Create DatabaseConstraintException catch branch ──────────────

	public function testCreateReturns409OnDatabaseConstraintException(): void {
		$this->request->method('getParams')->willReturn(['title' => 'Test']);
		$this->registerService->method('createFromArray')
			->willThrowException(new DatabaseConstraintException('Slug already exists', 409));

		$result = $this->controller->create();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(409, $result->getStatus());
		$data = $result->getData();
		$this->assertStringContainsString('Slug already exists', $data['error']);
	}

	// ── Update DatabaseConstraintException catch branch ──────────────

	public function testUpdateReturns409OnDatabaseConstraintException(): void {
		$this->request->method('getParams')->willReturn(['title' => 'Updated']);
		$this->registerService->method('updateFromArray')
			->willThrowException(new DatabaseConstraintException('Duplicate slug', 409));

		$result = $this->controller->update(1);

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(409, $result->getStatus());
		$data = $result->getData();
		$this->assertStringContainsString('Duplicate slug', $data['error']);
	}

	// ── Export extended tests ────────────────────────────────────────

	public function testExportConfigurationWithIncludeObjects(): void {
		$register = $this->createRealRegister(1, 'Test');
		$register->setSlug('test-register');
		$this->request->method('getParam')->willReturnMap([
			['format', 'configuration', 'configuration'],
			['includeObjects', false, 'true'],
			['schema', null, null],
		]);
		$this->registerService->method('find')->willReturn($register);
		$this->configurationService->expects($this->once())
			->method('exportConfig')
			->with(
				$this->equalTo($register),
				$this->isTrue()
			)
			->willReturn(['info' => ['title' => 'Test']]);

		$result = $this->controller->export(1);

		$this->assertInstanceOf(\OCP\AppFramework\Http\DataDownloadResponse::class, $result);
	}

	public function testExportCsvWithSchemaSuccess(): void {
		$register = $this->createRealRegister(1, 'Test');
		$register->setSlug('test-register');

		$schema = $this->createRealSchema(5, 'Test Schema');
		$schema->setSlug('test-schema');

		$this->request->method('getParam')->willReturnMap([
			['format', 'configuration', 'csv'],
			['includeObjects', false, false],
			['schema', null, '5'],
		]);
		$this->registerService->method('find')->willReturn($register);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->exportService->method('exportToCsv')->willReturn('col1,col2\nval1,val2');
		$this->currentUser = null;

		$result = $this->controller->export(1);

		$this->assertInstanceOf(\OCP\AppFramework\Http\DataDownloadResponse::class, $result);
		$this->assertMatchesRegularExpression('/filename=test-register_test-schema_\d{4}-\d{2}-\d{2}_\d{6}\.csv$/', $result->getHeaders()['Content-Disposition']);
		$this->assertSame('text/csv', $result->getHeaders()['Content-Type']);
	}

	public function testExportExcelSuccess(): void {
		$register = $this->createRealRegister(1, 'Test');
		$register->setSlug('test-register');

		$spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

		$this->request->method('getParam')->willReturnMap([
			['format', 'configuration', 'excel'],
			['includeObjects', false, false],
			['schema', null, null],
		]);
		$this->registerService->method('find')->willReturn($register);
		$this->exportService->method('exportToExcel')->willReturn($spreadsheet);
		$this->currentUser = null;

		$result = $this->controller->export(1);

		$this->assertInstanceOf(\OCP\AppFramework\Http\DataDownloadResponse::class, $result);
		$this->assertMatchesRegularExpression('/filename=test-register_\d{4}-\d{2}-\d{2}_\d{6}\.xlsx$/', $result->getHeaders()['Content-Disposition']);
		$this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $result->getHeaders()['Content-Type']);
	}

	public function testExportPdfWithSchemaSuccess(): void {
		$register = $this->createRealRegister(1, 'Test');
		$register->setSlug('test-register');

		$schema = $this->createRealSchema(5, 'Test Schema');
		$schema->setSlug('test-schema');

		$this->request->method('getParam')->willReturnMap([
			['format', 'configuration', 'pdf'],
			['includeObjects', false, false],
			['schema', null, '5'],
		]);
		$this->registerService->method('find')->willReturn($register);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->exportService->method('exportToPdf')->willReturn("%PDF-1.7\n...fake pdf bytes...");
		$this->currentUser = null;

		$result = $this->controller->export(1);

		$this->assertInstanceOf(\OCP\AppFramework\Http\DataDownloadResponse::class, $result);
		$this->assertSame('application/pdf', $result->getHeaders()['Content-Type'] ?? null);
		$this->assertStringContainsString('.pdf', $result->getHeaders()['Content-Disposition'] ?? '');
	}

	public function testExportPdfMissingSchemaReturns400(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->request->method('getParam')->willReturnMap([
			['format', 'configuration', 'pdf'],
			['includeObjects', false, false],
			['schema', null, null],
		]);
		$this->registerService->method('find')->willReturn($register);

		$result = $this->controller->export(1);

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(400, $result->getStatus());
		$this->assertStringContainsString('schema', $result->getData()['error']);
	}

	public function testExportPdfTooLargeReturns400(): void {
		$register = $this->createRealRegister(1, 'Test');
		$register->setSlug('test-register');

		$schema = $this->createRealSchema(5, 'Test Schema');
		$schema->setSlug('test-schema');

		$this->request->method('getParam')->willReturnMap([
			['format', 'configuration', 'pdf'],
			['includeObjects', false, false],
			['schema', null, '5'],
		]);
		$this->registerService->method('find')->willReturn($register);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->exportService->method('exportToPdf')->willThrowException(
			new \OCA\OpenRegister\Exception\ExportTooLargeException(6000, 5000)
		);
		$this->currentUser = null;

		$result = $this->controller->export(1);

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(400, $result->getStatus());
		$this->assertSame('export_too_large', $result->getData()['error']);
		$this->assertSame(6000, $result->getData()['rowCount']);
		$this->assertSame(5000, $result->getData()['maxRows']);
	}

	// ── Import extended tests ────────────────────────────────────────

	public function testImportExcelSuccess(): void {
		$register = $this->createRealRegister(1, 'Test');

		$this->request->method('getUploadedFile')->willReturn([
			'name' => 'data.xlsx',
			'tmp_name' => '/tmp/data.xlsx',
			'size' => 2048,
		]);
		$this->request->method('getParam')->willReturnMap([
			['type', null, 'excel'],
			['includeObjects', false, false],
			['validation', false, false],
			['events', false, false],
			['publish', false, false],
			['enrich', true, true],
			['rbac', true, true],
			['multi', true, true],
			['schema', null, null],
		]);
		$this->registerService->method('find')->willReturn($register);
		$this->importService->method('importFromExcel')->willReturn([
			'created' => [],
			'updated' => [],
			'errors' => [],
		]);
		// import() is admin-gated (checkRegisterManagePermission); keep the
		// default authenticated admin from setUp() rather than nulling it.

		$result = $this->controller->import(1);

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertSame('Import successful', $data['message']);
	}

	public function testImportCsvMissingSchemaReturns400(): void {
		$this->request->method('getUploadedFile')->willReturn([
			'name' => 'data.csv',
			'tmp_name' => '/tmp/data.csv',
			'size' => 1024,
		]);
		$this->request->method('getParam')->willReturnMap([
			['type', null, 'csv'],
			['includeObjects', false, false],
			['validation', false, false],
			['events', false, false],
			['publish', false, false],
			['enrich', true, true],
			['schema', null, null],
		]);
		$register = $this->createRealRegister(1, 'Test');
		$this->registerService->method('find')->willReturn($register);

		$result = $this->controller->import(1);

		$this->assertSame(400, $result->getStatus());
		$this->assertStringContainsString('Schema parameter is required', $result->getData()['error']);
	}

	public function testImportCsvWithSchemaSuccess(): void {
		$register = $this->createRealRegister(1, 'Test');
		$schema = new \OCA\OpenRegister\Db\Schema();

		$this->request->method('getUploadedFile')->willReturn([
			'name' => 'data.csv',
			'tmp_name' => '/tmp/data.csv',
			'size' => 1024,
		]);
		$this->request->method('getParam')->willReturnMap([
			['type', null, 'csv'],
			['includeObjects', false, false],
			['validation', false, false],
			['events', false, false],
			['publish', false, false],
			['enrich', true, true],
			['rbac', true, true],
			['multi', true, true],
			['schema', null, '5'],
		]);
		$this->registerService->method('find')->willReturn($register);
		$this->schemaMapper->method('find')->willReturn($schema);
		$this->importService->method('importFromCsv')->willReturn([
			'created' => [],
			'updated' => [],
			'errors' => [],
		]);
		// import() is admin-gated (checkRegisterManagePermission); keep the
		// default authenticated admin from setUp() rather than nulling it.

		$result = $this->controller->import(1);

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertSame('Import successful', $data['message']);
	}

	public function testImportAutoDetectsExcelFromExtension(): void {
		$register = $this->createRealRegister(1, 'Test');

		$this->request->method('getUploadedFile')->willReturn([
			'name' => 'data.xlsx',
			'tmp_name' => '/tmp/data.xlsx',
			'size' => 2048,
		]);
		// type param is null — auto-detection should kick in
		$this->request->method('getParam')->willReturnMap([
			['type', null, null],
			['includeObjects', false, false],
			['validation', false, false],
			['events', false, false],
			['publish', false, false],
			['enrich', true, true],
			['rbac', true, true],
			['multi', true, true],
		]);
		$this->registerService->method('find')->willReturn($register);
		$this->importService->expects($this->once())
			->method('importFromExcel')
			->willReturn(['created' => [], 'updated' => [], 'errors' => []]);
		// import() is admin-gated (checkRegisterManagePermission); keep the
		// default authenticated admin from setUp() rather than nulling it.

		$result = $this->controller->import(1);

		$this->assertSame(200, $result->getStatus());
	}

	public function testImportAutoDetectsCsvFromExtension(): void {
		$register = $this->createRealRegister(1, 'Test');

		$this->request->method('getUploadedFile')->willReturn([
			'name' => 'data.csv',
			'tmp_name' => '/tmp/data.csv',
			'size' => 1024,
		]);
		$this->request->method('getParam')->willReturnMap([
			['type', null, null],
			['includeObjects', false, false],
			['validation', false, false],
			['events', false, false],
			['publish', false, false],
			['enrich', true, true],
			['rbac', true, true],
			['multi', true, true],
			['schema', null, null],
		]);
		$this->registerService->method('find')->willReturn($register);

		$result = $this->controller->import(1);

		// CSV without schema returns 400
		$this->assertSame(400, $result->getStatus());
	}

	public function testImportAutoDetectsConfigurationFromJsonExtension(): void {
		$this->request->method('getUploadedFile')->willReturn([
			'name' => 'config.json',
			'tmp_name' => '/tmp/config.json',
			'size' => 512,
		]);
		$this->request->method('getParam')->willReturnMap([
			['type', null, null],
			['includeObjects', false, false],
			['validation', false, false],
			['events', false, false],
			['publish', false, false],
			['enrich', true, true],
			['owner', null, null],
			['appId', null, null],
			['version', null, null],
		]);
		$this->request->method('getParams')->willReturn([]);

		$register = $this->createRealRegister(1, 'Test');
		$this->registerService->method('find')->willReturn($register);
		$this->configurationService->method('getUploadedJson')->willReturn(['info' => []]);
		$this->configurationService->method('importFromJson')->willReturn([
			'registers' => [$register],
			'schemas' => [],
			'objects' => [],
		]);

		$result = $this->controller->import(1);

		$this->assertSame(200, $result->getStatus());
	}

	// ── Import: a bundle is bound to the register it was uploaded to ──

	/**
	 * A register whose manage rule holds the signed-in user, an upload, and the given params.
	 *
	 * @param array<int, array<int, mixed>> $params The request parameter map.
	 *
	 * @return Register
	 */
	private function registerForBundleUpload(array $params = []): Register {
		$register = $this->createRealRegister(1, 'Reg');
		$register->setSlug('reg');
		$register->setApplication('shipping-app');
		$register->setAuthorization(['manage' => ['admin']]);
		$this->setRegisterSchemas($register, [4]);
		$this->registerMapper->method('find')->willReturn($register);
		$this->registerService->method('find')->willReturn($register);

		$own = new Schema();
		$own->setSlug('own');
		$this->schemaMapper->method('findMultiple')->willReturn([$own]);

		$this->request->method('getUploadedFile')->willReturn(['name' => 'config.yaml', 'tmp_name' => '/tmp/config.yaml', 'size' => 1]);
		$this->request->method('getParam')->willReturnMap($params);
		$this->request->method('getParams')->willReturn([]);

		return $register;
	}//end registerForBundleUpload()

	/**
	 * A manager's bundle that names a schema outside the register reaches no importer.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-bundle-uploaded-by-a-register-manager-stays-inside-that-register
	 */
	public function testAManagersBundleWithAForeignSchemaIsRefused(): void {
		$this->currentUserIsAdmin = false;
		$this->registerForBundleUpload();
		$this->configurationService->method('getUploadedJson')->willReturn(['components' => ['schemas' => ['foreign' => ['title' => 'F']]]]);
		$this->configurationService->expects($this->never())->method('importFromJson');

		$this->assertSame(403, $this->controller->import(1)->getStatus());
	}//end testAManagersBundleWithAForeignSchemaIsRefused()

	/**
	 * A manager's bundle with a new marker reaches no importer.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-bundle-uploaded-by-a-register-manager-stays-inside-that-register
	 */
	public function testAManagersBundleWithANewMarkerIsRefused(): void {
		$this->currentUserIsAdmin = false;
		$this->registerForBundleUpload();
		$this->configurationService->method('getUploadedJson')->willReturn(
			['components' => ['schemas' => ['own' => ['authorization' => ['read' => [['group' => 'public', 'crossOrganisation' => true]]]]]]]
		);
		$this->configurationService->expects($this->never())->method('importFromJson');

		$this->assertSame(403, $this->controller->import(1)->getStatus());
	}//end testAManagersBundleWithANewMarkerIsRefused()

	/**
	 * The importer gets the register's application and the session's user, whatever was sent.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-bundle-uploaded-by-a-register-manager-stays-inside-that-register
	 */
	public function testABundleImportTakesAppIdAndOwnerFromTheServer(): void {
		$this->currentUserIsAdmin = false;
		$this->currentUser = $this->createMock(\OCP\IUser::class);
		$this->currentUser->method('getUID')->willReturn('alice');
		$this->registerForBundleUpload(
			params: [
				['type', null, null],
				['appId', null, 'victim-app'],
				['owner', null, 'mallory'],
				['version', null, '1.2.3'],
			]
		);
		$bundle = ['appId' => 'victim-app', 'components' => ['schemas' => ['own' => ['title' => 'Own']]]];
		$this->configurationService->method('getUploadedJson')->willReturn($bundle);
		$this->configurationService->expects($this->once())
			->method('importFromJson')
			->with(
				data: ['components' => ['schemas' => ['own' => ['title' => 'Own']]]],
				configuration: null,
				owner: 'alice',
				appId: 'shipping-app',
				version: '1.2.3',
				force: false
			)
			->willReturn(['registers' => ['r'], 'schemas' => [], 'objects' => []]);

		$this->assertSame(200, $this->controller->import(1)->getStatus());
	}//end testABundleImportTakesAppIdAndOwnerFromTheServer()

	/**
	 * An administrator's bundle is not bound to the register.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-bundle-uploaded-by-a-register-manager-stays-inside-that-register
	 */
	public function testAnAdministratorsBundleIsNotBound(): void {
		$this->registerForBundleUpload();
		$this->configurationService->method('getUploadedJson')->willReturn(['components' => ['schemas' => ['foreign' => ['title' => 'F']]]]);
		$this->configurationService->expects($this->once())->method('importFromJson')->willReturn(['registers' => ['r'], 'schemas' => [], 'objects' => []]);

		$this->assertSame(200, $this->controller->import(1)->getStatus());
	}//end testAnAdministratorsBundleIsNotBound()

	// ── Import: register-bundle auto-create (register-import-auto-create, #1487) ──

	/**
	 * REQ-IMP-AC-01: an admin uploading a register-bundle JSON for a
	 * register that does not exist is let through (register: null) to
	 * ImportService::importFromJson(), which resolves/creates it from the
	 * bundle — the pre-existing immediate 404 no longer fires for this case.
	 */
	public function testImportMissingRegisterJsonBundleAdminPassesThrough(): void {
		$bundlePath = tempnam(sys_get_temp_dir(), 'bundle_test_') . '.json';
		file_put_contents($bundlePath, json_encode([
			'components' => [
				'registers' => ['products' => ['slug' => 'products', 'title' => 'Products']],
				'schemas' => ['product' => ['slug' => 'product', 'title' => 'Product']],
			],
		]));

		$this->request->method('getUploadedFile')->willReturn([
			'name' => 'bundle.json',
			'tmp_name' => $bundlePath,
			'size' => 512,
		]);
		$this->request->method('getParam')->willReturnMap([
			['type', null, null],
			['includeObjects', false, false],
			['validation', false, false],
			['events', false, false],
			['publish', false, false],
			['enrich', true, true],
			['rbac', true, true],
			['multi', true, true],
			['schema', null, null],
		]);

		$this->registerMapper->method('find')
			->willThrowException(new DoesNotExistException('Not found'));
		// Default currentUser (set up in setUp()) is an admin.
		$this->importService->expects($this->once())
			->method('importFromJson')
			->with(
				$this->callback(fn (ImportRequest $request): bool => $request->scope->register === null)
			)
			->willReturn(['created' => [], 'updated' => [], 'errors' => []]);

		$result = $this->controller->import('products');

		$this->assertSame(200, $result->getStatus());
		unlink($bundlePath);
	}

	/**
	 * A non-admin uploading the same register-bundle JSON for a missing
	 * register still gets the existing 404 — auto-create requires admin
	 * (mirrors the existing admin-only register-creation gate).
	 */
	public function testImportMissingRegisterJsonBundleNonAdminReturns404(): void {
		$bundlePath = tempnam(sys_get_temp_dir(), 'bundle_test_') . '.json';
		file_put_contents($bundlePath, json_encode([
			'components' => [
				'registers' => ['products' => ['slug' => 'products', 'title' => 'Products']],
				'schemas' => ['product' => ['slug' => 'product', 'title' => 'Product']],
			],
		]));

		$this->request->method('getUploadedFile')->willReturn([
			'name' => 'bundle.json',
			'tmp_name' => $bundlePath,
			'size' => 512,
		]);
		$this->request->method('getParam')->willReturnMap([
			['type', null, null],
		]);

		$this->registerMapper->method('find')
			->willThrowException(new DoesNotExistException('Not found'));
		// Simulate an anonymous/non-admin caller.
		$this->currentUser = null;

		$this->importService->expects($this->never())->method('importFromJson');

		$result = $this->controller->import('products');

		$this->assertSame(404, $result->getStatus());
		unlink($bundlePath);
	}

	/**
	 * REQ-IMP-AC-02: an admin's plain object list for a register that does not
	 * exist cannot create it, so the import answers 404 naming the register and
	 * both remedies, before any schema lookup or import runs.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-clear-failure-when-auto-create-is-impossible-req-imp-ac-02
	 */
	public function testImportMissingRegisterPlainJsonListAdminAnswers404NamingTheRegister(): void {
		$listPath = tempnam(sys_get_temp_dir(), 'list_test_') . '.json';
		file_put_contents($listPath, json_encode([['name' => 'Order 1'], ['name' => 'Order 2']]));

		$this->request->method('getUploadedFile')->willReturn([
			'name' => 'orders.json',
			'tmp_name' => $listPath,
			'size' => 64,
		]);
		$this->request->method('getParam')->willReturnMap([
			['type', null, null],
			['includeObjects', false, false],
			['validation', false, false],
			['events', false, false],
			['publish', false, false],
			['enrich', true, true],
			['rbac', true, true],
			['multi', true, true],
			['schema', null, '7'],
		]);

		$this->registerMapper->method('find')
			->willThrowException(new DoesNotExistException('Not found'));
		$this->schemaMapper->expects($this->never())->method('find');
		$this->importService->expects($this->never())->method('importFromJson');

		$result = $this->controller->import('orders');
		unlink($listPath);

		$this->assertSame(404, $result->getStatus());
		$error = $result->getData()['error'];
		$this->assertStringContainsString("'orders'", $error);
		$this->assertStringContainsString('Create the register first', $error);
		$this->assertStringContainsString('full register bundle', $error);
	}//end testImportMissingRegisterPlainJsonListAdminAnswers404NamingTheRegister()

	/**
	 * REQ-IMP-AC-02: the same plain list without a schema parameter is refused
	 * for its missing register, not with the less helpful missing-schema 400.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-clear-failure-when-auto-create-is-impossible-req-imp-ac-02
	 */
	public function testImportMissingRegisterPlainJsonListWithoutSchemaNamesTheRegister(): void {
		$listPath = tempnam(sys_get_temp_dir(), 'list_test_') . '.json';
		file_put_contents($listPath, json_encode(['results' => [['name' => 'Order 1']]]));

		$this->request->method('getUploadedFile')->willReturn([
			'name' => 'orders.json',
			'tmp_name' => $listPath,
			'size' => 64,
		]);
		$this->request->method('getParam')->willReturnMap([
			['type', null, null],
			['includeObjects', false, false],
			['validation', false, false],
			['events', false, false],
			['publish', false, false],
			['enrich', true, true],
			['rbac', true, true],
			['multi', true, true],
			['schema', null, null],
		]);

		$this->registerMapper->method('find')
			->willThrowException(new DoesNotExistException('Not found'));
		$this->importService->expects($this->never())->method('importFromJson');

		$result = $this->controller->import('orders');
		unlink($listPath);

		$this->assertSame(404, $result->getStatus());
		$this->assertStringContainsString("Register not found: 'orders'", $result->getData()['error']);
	}//end testImportMissingRegisterPlainJsonListWithoutSchemaNamesTheRegister()

	/**
	 * A missing register with a non-JSON upload (e.g. Excel) still 404s
	 * immediately, unchanged — auto-create only applies to JSON bundles.
	 */
	public function testImportMissingRegisterExcelReturns404(): void {
		$this->request->method('getUploadedFile')->willReturn([
			'name' => 'data.xlsx',
			'tmp_name' => '/tmp/nonexistent-data.xlsx',
			'size' => 2048,
		]);
		$this->request->method('getParam')->willReturnMap([
			['type', null, 'excel'],
		]);

		$this->registerMapper->method('find')
			->willThrowException(new DoesNotExistException('Not found'));

		$this->importService->expects($this->never())->method('importFromExcel');

		$result = $this->controller->import(999);

		$this->assertSame(404, $result->getStatus());
	}

	// ── PublishToGitHub edge cases ───────────────────────────────────

	public function testPublishToGitHubUsesDefaultPathWhenEmpty(): void {
		$register = $this->createRealRegister(1, 'Test');
		$register->setSlug('my-register');
		$this->registerMapper->method('find')->willReturn($register);
		$this->request->method('getParams')->willReturn([
			'owner' => 'org',
			'repo' => 'repo',
			'path' => '',
			'branch' => 'main',
		]);
		$this->oasService->method('createOas')->willReturn(['openapi' => '3.0.0']);

		$this->githubService->expects($this->once())
			->method('publishConfiguration')
			->with(
				$this->callback(fn (GitHubFileLocation $file): bool => $file->owner === 'org' && $file->repo === 'repo' && $file->path === 'my-register_openregister.json'),
				$this->anything()
			)
			->willReturn([
				'commit_sha' => 'abc',
				'commit_url' => 'https://example.com',
				'file_url' => 'https://example.com/file',
			]);
		$this->githubService->method('getRepositoryInfo')->willReturn(['default_branch' => 'main']);

		$result = $this->controller->publishToGitHub(1);

		$this->assertSame(200, $result->getStatus());
	}

	public function testPublishToGitHubNonDefaultBranchMessage(): void {
		$register = $this->createRealRegister(1, 'Test');
		$register->setSlug('my-register');
		$this->registerMapper->method('find')->willReturn($register);
		$this->request->method('getParams')->willReturn([
			'owner' => 'org',
			'repo' => 'repo',
			'path' => 'api/spec.json',
			'branch' => 'develop',
		]);
		$this->oasService->method('createOas')->willReturn(['openapi' => '3.0.0']);
		$this->githubService->method('publishConfiguration')->willReturn([
			'commit_sha' => 'abc',
			'commit_url' => 'https://example.com',
			'file_url' => 'https://example.com/file',
		]);
		$this->githubService->method('getRepositoryInfo')->willReturn(['default_branch' => 'main']);

		$result = $this->controller->publishToGitHub(1);

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertStringContainsString('develop', $data['message']);
		$this->assertStringContainsString('main', $data['message']);
		$this->assertSame('develop', $data['branch']);
		$this->assertSame('main', $data['default_branch']);
		$this->assertSame("Published to non-default branch. For discovery, publish to 'main' branch.", $data['indexing_note']);
	}

	public function testPublishToGitHubGetRepositoryInfoFails(): void {
		$register = $this->createRealRegister(1, 'Test');
		$register->setSlug('my-register');
		$this->registerMapper->method('find')->willReturn($register);
		$this->request->method('getParams')->willReturn([
			'owner' => 'org',
			'repo' => 'repo',
			'path' => 'api/spec.json',
			'branch' => 'main',
		]);
		$this->oasService->method('createOas')->willReturn(['openapi' => '3.0.0']);
		$this->githubService->method('publishConfiguration')->willReturn([
			'commit_sha' => 'abc',
			'commit_url' => 'https://example.com',
			'file_url' => 'https://example.com/file',
		]);
		$this->githubService->method('getRepositoryInfo')
			->willThrowException(new Exception('API rate limit'));

		$result = $this->controller->publishToGitHub(1);

		// Should still succeed — getRepositoryInfo failure is non-fatal
		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertTrue($data['success']);
		$this->assertNull($data['default_branch']);
	}

	public function testPublishToGitHubGetFileShaFails(): void {
		$register = $this->createRealRegister(1, 'Test');
		$register->setSlug('my-register');
		$this->registerMapper->method('find')->willReturn($register);
		$this->request->method('getParams')->willReturn([
			'owner' => 'org',
			'repo' => 'repo',
			'path' => 'new-file.json',
			'branch' => 'main',
		]);
		$this->oasService->method('createOas')->willReturn(['openapi' => '3.0.0']);
		// getFileSha throws — file doesn't exist, should pass null for fileSha
		$this->githubService->method('getFileSha')
			->willThrowException(new Exception('Not Found'));
		$this->githubService->expects($this->once())
			->method('publishConfiguration')
			->with(
				$this->anything(),
				$this->callback(fn (GitHubFileWrite $write): bool => $write->fileSha === null)
			)
			->willReturn([
				'commit_sha' => 'abc',
				'commit_url' => 'https://example.com',
				'file_url' => 'https://example.com/file',
			]);
		$this->githubService->method('getRepositoryInfo')->willReturn(['default_branch' => 'main']);

		$result = $this->controller->publishToGitHub(1);

		$this->assertSame(200, $result->getStatus());
	}

	public function testPublishToGitHubStripsLeadingSlashFromPath(): void {
		$register = $this->createRealRegister(1, 'Test');
		$register->setSlug('my-register');
		$this->registerMapper->method('find')->willReturn($register);
		$this->request->method('getParams')->willReturn([
			'owner' => 'org',
			'repo' => 'repo',
			'path' => '/api/spec.json',
			'branch' => 'main',
		]);
		$this->oasService->method('createOas')->willReturn(['openapi' => '3.0.0']);
		$this->githubService->expects($this->once())
			->method('publishConfiguration')
			->with(
				$this->callback(fn (GitHubFileLocation $file): bool => $file->path === 'api/spec.json'),  // Leading slash stripped
				$this->anything()
			)
			->willReturn([
				'commit_sha' => 'abc',
				'commit_url' => 'https://example.com',
				'file_url' => 'https://example.com/file',
			]);
		$this->githubService->method('getRepositoryInfo')->willReturn(['default_branch' => 'main']);

		$result = $this->controller->publishToGitHub(1);

		$this->assertSame(200, $result->getStatus());
	}

	// ── Create removes underscore-prefixed params ────────────────────

	public function testCreateRemovesUnderscorePrefixedParams(): void {
		$register = $this->createRealRegister(1, 'Test');

		$this->request->method('getParams')->willReturn([
			'_route' => 'some.route',
			'_method' => 'POST',
			'title' => 'Test',
		]);
		$this->registerService->expects($this->once())
			->method('createFromArray')
			->with($this->callback(function ($data) {
				return !isset($data['_route'])
					&& !isset($data['_method'])
					&& isset($data['title']);
			}))
			->willReturn($register);

		$result = $this->controller->create();

		$this->assertSame(201, $result->getStatus());
	}

	// ── Update removes underscore-prefixed params ────────────────────

	public function testUpdateRemovesUnderscorePrefixedParams(): void {
		$register = $this->createRealRegister(1, 'Updated');

		$this->request->method('getParams')->willReturn([
			'_route' => 'some.route',
			'_method' => 'PUT',
			'title' => 'Updated',
		]);
		$this->registerService->expects($this->once())
			->method('updateFromArray')
			->with(
				$this->equalTo(1),
				$this->callback(function ($data) {
					return !isset($data['_route'])
						&& !isset($data['_method'])
						&& isset($data['title']);
				})
			)
			->willReturn($register);

		$result = $this->controller->update(1);

		$this->assertSame(200, $result->getStatus());
	}

	// ── Import configuration type with objects in result ─────────────

	public function testImportConfigurationWithObjectsInResult(): void {
		$register = $this->createRealRegister(1, 'Test');

		$object = $this->createRealObjectEntity(42, 'uuid-123');

		$this->request->method('getUploadedFile')->willReturn([
			'name' => 'config.json',
			'tmp_name' => '/tmp/config.json',
			'size' => 512,
		]);
		$this->request->method('getParam')->willReturnMap([
			['type', null, 'configuration'],
			['includeObjects', false, false],
			['validation', false, false],
			['events', false, false],
			['publish', false, false],
			['enrich', true, true],
			['owner', null, null],
			['appId', null, null],
			['version', null, null],
		]);
		$this->request->method('getParams')->willReturn([]);

		$this->registerService->method('find')->willReturn($register);
		$this->configurationService->method('getUploadedJson')->willReturn(['info' => []]);
		$this->configurationService->method('importFromJson')->willReturn([
			'registers' => [$register],
			'schemas' => [],
			'objects' => [$object],
		]);

		$result = $this->controller->import(1);

		$this->assertSame(200, $result->getStatus());
		$data = $result->getData();
		$this->assertSame('Import successful', $data['message']);
		$this->assertCount(1, $data['summary']['configuration']['created']);
		$this->assertSame(42, $data['summary']['configuration']['created'][0]['id']);
		$this->assertSame('uuid-123', $data['summary']['configuration']['created'][0]['uuid']);
	}

	public function testImportConfigurationNoRegistersInResultMergesSchemas(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->setRegisterSchemas($register, [10]);

		$newSchema = $this->createRealSchema(20, 'New Schema');

		$this->request->method('getUploadedFile')->willReturn([
			'name' => 'config.json',
			'tmp_name' => '/tmp/config.json',
			'size' => 512,
		]);
		$this->request->method('getParam')->willReturnMap([
			['type', null, 'configuration'],
			['includeObjects', false, false],
			['validation', false, false],
			['events', false, false],
			['publish', false, false],
			['enrich', true, true],
			['owner', null, null],
			['appId', null, null],
			['version', null, null],
		]);
		$this->request->method('getParams')->willReturn([]);

		$this->registerService->method('find')->willReturn($register);
		$this->configurationService->method('getUploadedJson')->willReturn(['info' => []]);
		$this->configurationService->method('importFromJson')->willReturn([
			'registers' => [],  // No registers -> merge schemas branch
			'schemas' => [$newSchema],
			'objects' => [],
		]);
		// Track what updateFromArray receives (don't use callback constraint
		// since PHPUnit throws ExpectationFailedException which the controller catches)
		$capturedData = null;
		$this->registerService->expects($this->atLeastOnce())
			->method('updateFromArray')
			->willReturnCallback(function ($id, $data) use ($register, &$capturedData) {
				$capturedData = $data;
				return $register;
			});

		$result = $this->controller->import(1);

		$this->assertSame(200, $result->getStatus());
		// Verify updateFromArray was called (the no-registers branch was exercised)
		$this->assertNotNull($capturedData);
		$this->assertArrayHasKey('schemas', $capturedData);
	}

	public function testImportConfigurationGetUploadedJsonReturnsJsonResponse(): void {
		$this->request->method('getUploadedFile')->willReturn([
			'name' => 'config.json',
			'tmp_name' => '/tmp/config.json',
			'size' => 512,
		]);
		$this->request->method('getParam')->willReturnMap([
			['type', null, 'configuration'],
			['includeObjects', false, false],
			['validation', false, false],
			['events', false, false],
			['publish', false, false],
			['enrich', true, true],
		]);
		$this->request->method('getParams')->willReturn([]);

		$register = $this->createRealRegister(1, 'Test');
		$this->registerService->method('find')->willReturn($register);

		// getUploadedJson returns a JSONResponse (error case)
		$errorResponse = new JSONResponse(['error' => 'Invalid JSON'], 400);
		$this->configurationService->method('getUploadedJson')->willReturn($errorResponse);

		$result = $this->controller->import(1);

		// Should return the error JSONResponse directly
		$this->assertSame(400, $result->getStatus());
		$this->assertSame('Invalid JSON', $result->getData()['error']);
	}

	// ── PublishToGitHub custom commit message ────────────────────────

	public function testPublishToGitHubCustomCommitMessage(): void {
		$register = $this->createRealRegister(1, 'Test');
		$register->setSlug('my-register');
		$this->registerMapper->method('find')->willReturn($register);
		$this->request->method('getParams')->willReturn([
			'owner' => 'org',
			'repo' => 'repo',
			'path' => 'spec.json',
			'branch' => 'main',
			'commitMessage' => 'Custom commit message',
		]);
		$this->oasService->method('createOas')->willReturn(['openapi' => '3.0.0']);
		$this->githubService->expects($this->once())
			->method('publishConfiguration')
			->with(
				$this->anything(),
				$this->callback(fn (GitHubFileWrite $write): bool => $write->commitMessage === 'Custom commit message')
			)
			->willReturn([
				'commit_sha' => 'abc',
				'commit_url' => 'https://example.com',
				'file_url' => 'https://example.com/file',
			]);
		$this->githubService->method('getRepositoryInfo')->willReturn(['default_branch' => 'main']);

		$result = $this->controller->publishToGitHub(1);

		$this->assertSame(200, $result->getStatus());
	}

	// ── Schemas with string ID (UUID/slug) ───────────────────────────

	public function testSchemasWithStringId(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->registerService->method('find')
			->with($this->equalTo('test-slug'))
			->willReturn($register);

		$this->registerMapper->method('getSchemasByRegisterId')->willReturn([]);

		$result = $this->controller->schemas('test-slug');

		$this->assertSame(200, $result->getStatus());
		$this->assertSame(0, $result->getData()['total']);
	}

	// ── Destroy calls delete on service ──────────────────────────────

	public function testDestroyCallsDeleteOnService(): void {
		$register = $this->createRealRegister(1, 'Test');
		$this->registerService->method('find')->willReturn($register);
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 0]);
		$this->registerService->expects($this->once())
			->method('delete')
			->with($this->equalTo($register));

		$result = $this->controller->destroy(1);

		$this->assertSame(200, $result->getStatus());
	}

	// ── Index with null schemas in register ──────────────────────────

	public function testIndexExtendSchemasWithNullSchemasField(): void {
		// Register with no schemas set (null/empty)
		$register = $this->createRealRegister(1, 'Test');
		// schemas defaults to [] in Register entity

		$this->request->method('getParams')->willReturn([
			'_extend' => ['schemas'],
		]);
		$this->registerService->method('findAll')->willReturn([$register]);

		$result = $this->controller->index();

		$this->assertSame(200, $result->getStatus());
		// schemas should remain as empty array (no expansion needed)
		$this->assertSame([], $result->getData()['results'][0]['schemas']);
	}

	// ── Export configuration JSON encode failure ─────────────────────

	public function testExportConfigurationJsonEncodeFails(): void {
		$register = $this->createRealRegister(1, 'Test');
		$register->setSlug('test-register');
		$this->request->method('getParam')->willReturnMap([
			['format', 'configuration', 'configuration'],
			['includeObjects', false, false],
			['schema', null, null],
		]);
		$this->registerService->method('find')->willReturn($register);
		// json_encode fails on resources or certain values — use INF to trigger failure
		$this->configurationService->method('exportConfig')->willReturn(['value' => INF]);

		$result = $this->controller->export(1);

		// json_encode returns false for INF, triggering the exception catch
		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(400, $result->getStatus());
	}

	/**
	 * The statistics the controller reports through.
	 *
	 * @return \OCA\OpenRegister\Controller\Support\RegisterStatistics
	 */
	private function statistics(): \OCA\OpenRegister\Controller\Support\RegisterStatistics {
		return (new \ReflectionProperty(RegistersController::class, 'statistics'))->getValue($this->controller);
	}

	/**
	 * objectTotals() sums the per-schema counts, reporting a LIVE total.
	 *
	 * `total` must exclude soft-deleted rows (the per-schema UNION's `total` includes
	 * them, `deleted` is the subset), so a register with two schemas — one with 5 objects
	 * / 1 deleted, one with 3 / 0 deleted — reports total 7 (=(5-1)+(3-0)) and deleted 1.
	 * ObjectEntityMapper::getStatistics() must NOT be called when per-schema counts exist.
	 *
	 * @return void
	 */
	public function testRegisterObjectStatsSumsLiveCountsFromSchemaStats(): void {
		$this->objectMapper->expects($this->never())->method('getStatistics');

		$schemaStats = [
			10 => ['total' => 5, 'deleted' => 1, 'invalid' => 0, 'locked' => 0, 'size' => 100],
			20 => ['total' => 3, 'deleted' => 0, 'invalid' => 0, 'locked' => 0, 'size' => 50],
		];

		$result = $this->statistics()->objectTotals(7, $schemaStats);

		$this->assertSame(7, $result['total']);
		$this->assertSame(1, $result['deleted']);
		$this->assertSame(150, $result['size']);
	}

	/**
	 * A schema reporting more deleted rows than rows adds nothing to the live total.
	 *
	 * @return void
	 */
	public function testObjectTotalsKeepEveryCountAndNeverSubtractFromTheLiveTotal(): void {
		$result = $this->statistics()->objectTotals(7, [
			['total' => 2, 'deleted' => 0, 'invalid' => 1, 'locked' => 2, 'size' => 4],
			['total' => 1, 'deleted' => 3],
		]);

		$this->assertSame(['total' => 2, 'size' => 4, 'invalid' => 1, 'deleted' => 3, 'locked' => 2], $result);
	}

	/**
	 * With no per-schema counts (the '@self.stats'-without-'schemas' caller),
	 * objectTotals() falls back to the mapper rather than reporting zero.
	 *
	 * @return void
	 */
	public function testRegisterObjectStatsFallsBackToMapperWithoutSchemaStats(): void {
		$this->objectMapper->expects($this->once())
			->method('getStatistics')
			->with(new StatisticsScope(registerId: 7))
			->willReturn(['total' => 42, 'size' => 0, 'invalid' => 0, 'deleted' => 0, 'locked' => 0]);

		$result = $this->statistics()->objectTotals(7, null);

		$this->assertSame(42, $result['total']);
	}

	/**
	 * Stub the request params from a simple map.
	 *
	 * @param array<string,mixed> $params The params the request should answer.
	 *
	 * @return void
	 */
	private function stubParams(array $params): void {
		$this->request->method('getParam')->willReturnCallback(
			static function (string $key, mixed $default = null) use ($params): mixed {
				return ($params[$key] ?? $default);
			}
		);
	}

	public function testImportTemplateRejectsAnUnsupportedFormat(): void {
		$this->stubParams(['format' => 'pdf']);
		$this->exportService->expects($this->never())->method('buildTemplateCsv');

		$result = $this->controller->importTemplate(1, 'zaak');

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(400, $result->getStatus());
		$this->assertStringContainsString('Unsupported template format', $result->getData()['error']);
	}

	public function testImportTemplateStreamsAHeaderOnlyCsv(): void {
		$this->stubParams(['format' => 'csv']);

		// A real Schema: the slug is reached through the Entity magic accessor,
		// which a generated double does not implement.
		$schema = new \OCA\OpenRegister\Db\Schema();
		$schema->setSlug('zaak');

		$this->registerMapper->method('find')->willReturn(new Register());
		$this->schemaMapper->method('find')->willReturn($schema);

		$this->exportService->expects($this->once())
			->method('buildTemplateCsv')
			->willReturn("titel,status\n");

		$result = $this->controller->importTemplate(1, 'zaak');

		$this->assertInstanceOf(\OCP\AppFramework\Http\DataDownloadResponse::class, $result);
		$this->assertSame("titel,status\n", $result->render());
	}

	public function testImportTemplateReturns404ForAnUnknownRegister(): void {
		$this->stubParams(['format' => 'csv']);
		$this->registerMapper->method('find')->willThrowException(new DoesNotExistException('nope'));

		$result = $this->controller->importTemplate('nope', 'zaak');

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(404, $result->getStatus());
	}

	public function testRollbackImportRequiresAnImportJobId(): void {
		$this->stubParams([]);
		$this->importService->expects($this->never())->method('softDeleteByImportJobId');

		$result = $this->controller->rollbackImport();

		$this->assertSame(422, $result->getStatus());
		$this->assertSame('importJobId is required', $result->getData()['error']);
	}

	public function testRollbackImportReturns404WhenTheImportJobHasNoAuditRows(): void {
		$this->stubParams(['importJobId' => 'job-1']);
		$this->auditTrailMapper->method('findByImportJobId')->willReturn([]);
		$this->importService->expects($this->never())->method('softDeleteByImportJobId');

		$result = $this->controller->rollbackImport();

		$this->assertSame(404, $result->getStatus());
		$this->assertSame('job-1', $result->getData()['importJobId']);
	}

	public function testRollbackImportSoftDeletesTheJobsObjectsForAnAdmin(): void {
		$this->stubParams(['importJobId' => 'job-1']);

		$auditRow = new \OCA\OpenRegister\Db\AuditTrail();
		$this->auditTrailMapper->method('findByImportJobId')->willReturn([$auditRow]);

		$this->importService->expects($this->once())
			->method('softDeleteByImportJobId')
			->with('job-1')
			->willReturn(['importJobId' => 'job-1', 'candidates' => 3, 'deleted' => 3]);

		$result = $this->controller->rollbackImport();

		$this->assertSame(200, $result->getStatus());
		$this->assertSame(3, $result->getData()['deleted']);
	}

	public function testRollbackImportRejectsAnAnonymousCallerBeforeTouchingTheAuditTrail(): void {
		$this->stubParams(['importJobId' => 'job-1']);

		// Rollback wipes every object an import created; an unauthenticated
		// caller must be stopped before the audit lookup even runs.
		$this->currentUser = null;
		$this->auditTrailMapper->expects($this->never())->method('findByImportJobId');
		$this->importService->expects($this->never())->method('softDeleteByImportJobId');

		$result = $this->controller->rollbackImport();

		$this->assertSame(401, $result->getStatus());
		$this->assertSame('Authentication required', $result->getData()['error']);
	}

	/**
	 * An app's example data never leaves through the HTTP rollback.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-http-rollback-route-must-refuse-an-app-imports-job-id
	 */
	public function testRollbackRefusesAnAppImportJob(): void {
		$this->stubParams(['importJobId' => 'job-demo']);
		$this->appImportJobRecorder->method('appForJob')->with('job-demo')->willReturn('learniq.demo');
		$this->importService->expects($this->never())->method('softDeleteByImportJobId');

		$result = $this->controller->rollbackImport();

		$this->assertSame(409, $result->getStatus());
		$this->assertSame('learniq.demo', $result->getData()['app']);
		$this->assertStringContainsString('occ openregister:objects:purge --import-job job-demo', $result->getData()['error']);
	}

	public function testANonAdminListingRegistersIsNotGivenTheTrailCount(): void {
		$this->currentUserIsAdmin = false;
		$this->auditTrailMapper->expects($this->never())->method('statisticsTotals');
		$this->request->method('getParams')->willReturn(['_extend' => ['@self.stats']]);
		$this->registerService->method('findAll')->willReturn([$this->createRealRegister(1, 'Test')]);
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 5]);

		$data = $this->controller->index()->getData();

		$this->assertSame(['total' => 0, 'size' => 0], $data['results'][0]['stats']['logs']);
		$this->assertSame(['total' => 5], $data['results'][0]['stats']['objects']);
	}

	/**
	 * @spec openspec/changes/archive/2026-11-30-registers-list-reads-once/tasks.md#task-2
	 *
	 * @return void
	 */
	public function testAnAdminListingRegistersIsGivenTheTrailCountFromOneGroupedRead(): void {
		$this->auditTrailMapper->expects($this->once())->method('statisticsTotalsPerPair')->with([1, 2])->willReturn([
			'1' => ['9' => ['total' => 2, 'size' => 20], '' => ['total' => 1, 'size' => 10]],
		]);
		$this->auditTrailMapper->expects($this->never())->method('statisticsTotals');
		$this->request->method('getParams')->willReturn(['_extend' => ['@self.stats']]);
		$this->registerService->method('findAll')->willReturn([$this->createRealRegister(1, 'Test'), $this->createRealRegister(2, 'Other')]);
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 5]);

		$data = $this->controller->index()->getData();

		$this->assertSame(['total' => 3, 'size' => 30], $data['results'][0]['stats']['logs'], 'the sum over the stored schema values');
		$this->assertSame(['total' => 0, 'size' => 0], $data['results'][1]['stats']['logs'], 'a register without rows');
	}

	/**
	 * @spec openspec/changes/archive/2026-11-30-registers-list-reads-once/tasks.md#task-2
	 *
	 * @return void
	 */
	public function testAFailedGroupedTrailReadCountsEachRegisterOnItsOwn(): void {
		$this->auditTrailMapper->method('statisticsTotalsPerPair')->willThrowException(new \RuntimeException('no grouped read'));
		$this->auditTrailMapper->expects($this->once())->method('statisticsTotals')
			->with(AuditStatisticsCalls::scope(1, null))->willReturn(['total' => 3, 'size' => 30]);
		$this->request->method('getParams')->willReturn(['_extend' => ['@self.stats']]);
		$this->registerService->method('findAll')->willReturn([$this->createRealRegister(1, 'Test')]);
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 5]);

		$data = $this->controller->index()->getData();

		$this->assertSame(['total' => 3, 'size' => 30], $data['results'][0]['stats']['logs']);
	}

	/**
	 * @spec openspec/changes/archive/2026-11-30-registers-list-reads-once/tasks.md#task-2
	 *
	 * @return void
	 */
	public function testANonAdminListingRegistersMakesNoTrailRead(): void {
		$this->currentUserIsAdmin = false;
		$this->auditTrailMapper->expects($this->never())->method('statisticsTotalsPerPair');
		$this->auditTrailMapper->expects($this->never())->method('statisticsTotals');
		$this->request->method('getParams')->willReturn(['_extend' => ['@self.stats']]);
		$this->registerService->method('findAll')->willReturn([$this->createRealRegister(1, 'Test')]);
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 5]);

		$data = $this->controller->index()->getData();

		$this->assertSame(['total' => 0, 'size' => 0], $data['results'][0]['stats']['logs']);
	}

	public function testANonAdminReadingARegisterIsNotGivenTheTrailCount(): void {
		$this->currentUserIsAdmin = false;
		$this->auditTrailMapper->expects($this->never())->method('statisticsTotals');
		$this->request->method('getParam')->willReturn('@self.stats');
		$this->registerService->method('find')->willReturn($this->createRealRegister(1, 'Test'));
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 10]);

		$data = $this->controller->show(1)->getData();

		$this->assertSame(['total' => 0, 'size' => 0], $data['stats']['logs']);
		$this->assertSame(['total' => 10], $data['stats']['objects']);
	}

	public function testAnAdminReadingARegisterIsGivenTheTrailCount(): void {
		$this->auditTrailMapper->expects($this->once())->method('statisticsTotals')
			->with(AuditStatisticsCalls::scope(1, null))->willReturn(['total' => 5, 'size' => 50]);
		$this->request->method('getParam')->willReturn('@self.stats');
		$this->registerService->method('find')->willReturn($this->createRealRegister(1, 'Test'));
		$this->objectMapper->method('getStatistics')->willReturn(['total' => 10]);

		$data = $this->controller->show(1)->getData();

		$this->assertSame(['total' => 5, 'size' => 50], $data['stats']['logs']);
	}

	/**
	 * A register edit that gives an action the editor does not hold, on a schema
	 * the register's block decides, is refused naming it; a schema with its own
	 * block is not judged, because the register's block does not reach it.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function testARegisterBlockBeyondTheEditorsRightsIsRefused(): void {
		$this->editorHolds(actions: ['read', 'update']);
		$this->managedRegister(schemas: [$this->schemaFor(id: 5, slug: 'publicatie'), $this->schemaFor(id: 6, slug: 'eigen', authorization: ['read' => ['eigen']])]);
		$this->request->method('getParams')->willReturn(['authorization' => ['manage' => ['admin'], 'read' => ['redactie'], 'delete' => ['redactie']]]);
		$this->registerService->expects($this->never())->method('updateFromArray');

		$result = $this->controller->update(1);

		$this->assertSame(403, $result->getStatus());
		$this->assertSame(
			['error' => 'grant-exceeds-granter', 'excess' => [['register' => null, 'schema' => 'publicatie', 'action' => 'delete']]],
			$result->getData()
		);
		$this->assertSame(['publicatie:delete'], $this->askedAbout);
	}//end testARegisterBlockBeyondTheEditorsRightsIsRefused()

	/**
	 * A register edit within the editor's rights is stored as before.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function testARegisterGrantWithinTheEditorsRightsIsStored(): void {
		$this->editorHolds(actions: ['read', 'update']);
		$this->managedRegister(schemas: [$this->schemaFor(id: 5, slug: 'publicatie')]);
		$this->request->method('getParams')->willReturn(['authorization' => ['manage' => ['admin'], 'read' => ['redactie'], 'update' => ['redactie']]]);
		$this->registerService->expects($this->once())->method('updateFromArray')->willReturn($this->createRealRegister(1, 'Woo'));

		$result = $this->controller->update(1);

		$this->assertSame(200, $result->getStatus());
	}//end testARegisterGrantWithinTheEditorsRightsIsStored()

	/**
	 * A manager cannot hand on manage through the register block either.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function testARegisterManagerCannotGrantManage(): void {
		$this->editorHolds(actions: ['read', 'update', 'manage']);
		$this->managedRegister(schemas: [$this->schemaFor(id: 5, slug: 'publicatie')]);
		$this->request->method('getParams')->willReturn(['authorization' => ['manage' => ['admin', 'redactie'], 'read' => ['redactie']]]);
		$this->registerService->expects($this->never())->method('updateFromArray');

		$result = $this->controller->update(1);

		$this->assertSame(403, $result->getStatus());
		$this->assertSame('manage', $result->getData()['excess'][0]['action']);
	}//end testARegisterManagerCannotGrantManage()

	/**
	 * With no schema the register decides, a new grant cannot be shown to be
	 * within the editor's rights and is refused, naming the register.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function testARegisterGrantWithNoSchemaToJudgeIsRefused(): void {
		$this->editorHolds(actions: ['read', 'update', 'delete']);
		$this->managedRegister(schemas: []);
		$this->request->method('getParams')->willReturn(['authorization' => ['manage' => ['admin'], 'read' => ['redactie'], 'delete' => ['redactie']]]);
		$this->registerService->expects($this->never())->method('updateFromArray');

		$result = $this->controller->update(1);

		$this->assertSame(403, $result->getStatus());
		$this->assertSame([['register' => 'woo', 'schema' => null, 'action' => 'delete']], $result->getData()['excess']);
	}//end testARegisterGrantWithNoSchemaToJudgeIsRefused()

	/**
	 * An unchanged block, and an administrator's edit, are not judged.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function testAnUnchangedBlockAndAnAdministratorsEditAreNotJudged(): void {
		$this->editorHolds(actions: []);
		$this->managedRegister(schemas: [$this->schemaFor(id: 5, slug: 'publicatie')]);
		$this->request->method('getParams')->willReturn(['title' => 'Woo', 'authorization' => ['manage' => ['admin'], 'read' => ['redactie']]]);
		$this->registerService->method('updateFromArray')->willReturn($this->createRealRegister(1, 'Woo'));

		$this->assertSame(200, $this->controller->update(1)->getStatus());
		$this->assertSame([], $this->askedAbout);
	}//end testAnUnchangedBlockAndAnAdministratorsEditAreNotJudged()

	/**
	 * An editor outside the register's manage rule is refused before anything is judged or stored.
	 *
	 * @return void
	 */
	public function testAnUpdateByANonManagerIsRefused(): void {
		$this->editorHolds(actions: ['read', 'update', 'delete']);
		$this->managedRegister(schemas: [$this->schemaFor(id: 5, slug: 'publicatie')], authorization: ['manage' => ['beheer']]);
		$this->request->method('getParams')->willReturn(['title' => 'Woo']);
		$this->registerService->expects($this->never())->method('updateFromArray');

		$result = $this->controller->update(1);

		$this->assertSame(403, $result->getStatus());
		$this->assertSame(['error' => 'User does not have permission to manage this register'], $result->getData());
		$this->assertSame([], $this->askedAbout);
	}//end testAnUpdateByANonManagerIsRefused()

	/**
	 * Removing the last administrator of a register is refused with a 409 naming the register,
	 * by its title, else its slug, else its id.
	 *
	 * @return void
	 */
	public function testRemovingTheLastAdministratorIsRefused(): void {
		$this->managedRegister(schemas: [$this->schemaFor(id: 5, slug: 'publicatie')]);
		$this->request->method('getParams')->willReturn(['authorization' => ['read' => ['redactie']]]);
		$this->registerService->expects($this->never())->method('updateFromArray');

		$result = $this->controller->update(1);

		$this->assertSame(409, $result->getStatus());
		$this->assertSame('last_administrator', $result->getData()['reason']);
		$this->assertSame('Woo', $result->getData()['name']);

		$register = $this->registerMapper->find(1);
		$register->setTitle(null);
		$register->setSlug(null);
		$this->assertSame('1', $this->controller->update(1)->getData()['name']);
	}//end testRemovingTheLastAdministratorIsRefused()

	/**
	 * An administrator may add any right through the register block.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function testAnAdministratorMayGrantBeyondTheRulesOnARegister(): void {
		$this->editorHolds(actions: []);
		$this->currentUserIsAdmin = true;
		$this->managedRegister(schemas: [$this->schemaFor(id: 5, slug: 'publicatie')]);
		$this->request->method('getParams')->willReturn(['authorization' => ['manage' => ['admin', 'redactie'], 'read' => ['redactie'], 'delete' => ['redactie']]]);
		$this->registerService->method('updateFromArray')->willReturn($this->createRealRegister(1, 'Woo'));

		$this->assertSame(200, $this->controller->update(1)->getStatus());
		$this->assertSame([], $this->askedAbout);
	}//end testAnAdministratorMayGrantBeyondTheRulesOnARegister()

	/**
	 * Adding a group to a role in the register's role matrix grants the role's actions, judged like a plain rule.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function testARegisterRoleAssignmentBeyondTheEditorsRightsIsRefused(): void {
		$this->editorHolds(actions: ['read', 'update']);
		$this->managedRegister(schemas: [$this->schemaFor(id: 5, slug: 'publicatie')]);
		$this->request->method('getParams')->willReturn(
			[
				'authorization' => ['manage' => ['admin'], 'read' => ['redactie'], 'roles' => ['editor' => ['stagiairs']]],
				'configuration' => ['roles' => [['name' => 'editor', 'actions' => ['read', 'delete']]]],
			]
		);
		$this->registerService->expects($this->never())->method('updateFromArray');

		$result = $this->controller->update(1);

		$this->assertSame(403, $result->getStatus());
		$this->assertSame([['register' => null, 'schema' => 'publicatie', 'action' => 'delete']], $result->getData()['excess']);
	}//end testARegisterRoleAssignmentBeyondTheEditorsRightsIsRefused()

	/**
	 * An action added to a role definition reaches every group the role is assigned to, here through a schema's own block.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function testARoleDefinitionThatGainsAnActionBeyondTheEditorsRightsIsRefused(): void {
		$this->editorHolds(actions: ['read', 'update']);
		$this->managedRegister(schemas: [$this->schemaFor(id: 6, slug: 'eigen', authorization: ['roles' => ['editor' => ['redactie']]])]);
		$this->request->method('getParams')->willReturn(['configuration' => ['roles' => [['name' => 'editor', 'actions' => ['read', 'delete']]]]]);
		$this->registerService->expects($this->never())->method('updateFromArray');

		$result = $this->controller->update(1);

		$this->assertSame(403, $result->getStatus());
		$this->assertSame([['register' => null, 'schema' => 'eigen', 'action' => 'delete']], $result->getData()['excess']);
	}//end testARoleDefinitionThatGainsAnActionBeyondTheEditorsRightsIsRefused()

	/**
	 * A role definition that gains an action within the editor's rights, or a role assigned nowhere, is stored.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function testARoleDefinitionWithinTheEditorsRightsOrAssignedNowhereIsStored(): void {
		$this->editorHolds(actions: ['read', 'update']);
		$this->managedRegister(schemas: [$this->schemaFor(id: 6, slug: 'eigen', authorization: ['roles' => ['editor' => ['redactie']]])]);
		$this->request->method('getParams')->willReturn(
			['configuration' => ['roles' => [['name' => 'editor', 'actions' => ['read', 'update']], ['name' => 'nobody', 'actions' => ['delete']]]]]
		);
		$this->registerService->expects($this->once())->method('updateFromArray')->willReturn($this->createRealRegister(1, 'Woo'));

		$result = $this->controller->update(1);

		$this->assertSame(200, $result->getStatus());
		$this->assertSame(['eigen:read', 'eigen:update'], $this->askedAbout);
	}//end testARoleDefinitionWithinTheEditorsRightsOrAssignedNowhereIsStored()

	/**
	 * A role the register's stored block already assigns reaches every schema the register decides,
	 * so an action its definition gains is judged there even when the request sends no block.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function testARoleTheStoredRegisterBlockAssignsIsJudgedOnTheSchemasItDecides(): void {
		$this->editorHolds(actions: ['read', 'update']);
		$this->managedRegister(
			schemas: [$this->schemaFor(id: 5, slug: 'publicatie')],
			authorization: ['manage' => ['admin'], 'read' => ['redactie'], 'roles' => ['editor' => ['stagiairs']]]
		);
		$this->request->method('getParams')->willReturn(['configuration' => ['roles' => [['name' => 'editor', 'actions' => ['read', 'delete']]]]]);
		$this->registerService->expects($this->never())->method('updateFromArray');

		$result = $this->controller->update(1);

		$this->assertSame(403, $result->getStatus());
		$this->assertSame([['register' => null, 'schema' => 'publicatie', 'action' => 'delete']], $result->getData()['excess']);
	}//end testARoleTheStoredRegisterBlockAssignsIsJudgedOnTheSchemasItDecides()

	/**
	 * A configuration whose role definitions gain nothing is not judged.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-nobody-grants-a-right-they-do-not-hold-req-rah-002
	 */
	public function testRoleDefinitionsThatGainNothingAreNotJudged(): void {
		$this->editorHolds(actions: []);
		$this->managedRegister(
			schemas: [$this->schemaFor(id: 5, slug: 'publicatie')],
			authorization: ['manage' => ['admin'], 'roles' => ['editor' => ['stagiairs']]]
		);
		$this->request->method('getParams')->willReturn(['configuration' => ['roles' => []]]);
		$this->registerService->method('updateFromArray')->willReturn($this->createRealRegister(1, 'Woo'));

		$this->assertSame(200, $this->controller->update(1)->getStatus());
		$this->assertSame([], $this->askedAbout);
	}//end testRoleDefinitionsThatGainNothingAreNotJudged()

	/**
	 * A signed-in non-administrator who holds these actions, through a real GrantCeiling.
	 *
	 * @param array<int, string> $actions The actions the editor holds on every schema.
	 *
	 * @return void
	 */
	private function editorHolds(array $actions): void {
		$this->currentUserIsAdmin = false;
		$permissions = $this->createMock(\OCA\OpenRegister\Service\Object\PermissionHandlerInterface::class);
		$permissions->method('hasPermission')->willReturnCallback(function (\OCA\OpenRegister\Service\Object\PermissionAsk $ask) use ($actions): bool {
			$this->askedAbout[] = $ask->schema->getSlug().':'.$ask->action;

			return in_array($ask->action, $actions, true);
		});
		$this->grantCeiling = new \OCA\OpenRegister\Service\Authorization\GrantCeiling(groups: $this->groupManager, permissions: $permissions);
	}//end editorHolds()

	/**
	 * The stored register `woo`, which the editor manages through group `admin`, holding these schemas.
	 *
	 * @param array<int, Schema>   $schemas       The schemas.
	 * @param array<string, mixed> $authorization The register's stored block.
	 *
	 * @return void
	 */
	private function managedRegister(array $schemas, array $authorization = ['manage' => ['admin'], 'read' => ['redactie']]): void {
		$register = $this->createRealRegister(1, 'Woo');
		$register->setSlug('woo');
		$register->setAuthorization($authorization);
		$this->setRegisterSchemas($register, array_map(static fn (Schema $schema): int => $schema->getId(), $schemas));
		$this->registerMapper->method('find')->willReturn($register);
		$this->schemaMapper->method('findMultiple')->willReturn($schemas);
	}//end managedRegister()

	/**
	 * A schema.
	 *
	 * @param int        $id            The id.
	 * @param string     $slug          The slug.
	 * @param array|null $authorization Its own block, or null.
	 *
	 * @return Schema The schema.
	 */
	private function schemaFor(int $id, string $slug, ?array $authorization = null): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		$schema->setAuthorization($authorization);

		return $schema;
	}//end schemaFor()

}
