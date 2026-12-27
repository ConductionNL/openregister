<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\ConfigurationsControllerFactory;
use OCA\OpenRegister\Controller\ConfigurationsController;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapper;
use OCA\OpenRegister\Service\ConfigurationService;
use OCA\OpenRegister\Files\Service\UploadService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ConfigurationsControllerTest extends TestCase {
	private ConfigurationsController $controller;
	private IRequest&MockObject $request;
	private ConfigurationMapper&MockObject $configurationMapper;
	private ConfigurationService&MockObject $configurationService;
	private UploadService&MockObject $uploadService;

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->configurationMapper = $this->createMock(ConfigurationMapper::class);
		$this->configurationService = $this->createMock(ConfigurationService::class);
		$this->uploadService = $this->createMock(UploadService::class);

		// Write endpoints are admin-gated (isCurrentUserAdmin -> groupManager
		// ->isAdmin). Simulate an authenticated admin so CRUD tests exercise
		// the happy path rather than the 403 guard.
		$adminUser = $this->createMock(\OCP\IUser::class);
		$adminUser->method('getUID')->willReturn('admin');
		$userSession = $this->createMock(\OCP\IUserSession::class);
		$userSession->method('getUser')->willReturn($adminUser);
		$groupManager = $this->createMock(\OCP\IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(true);

		$this->controller = ConfigurationsControllerFactory::create(
			$this->request,
			$this->configurationMapper,
			$this->configurationService,
			$this->uploadService,
			$userSession,
			$groupManager
		);
	}

	public function testIndexSuccess(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->configurationMapper->method('findListing')->willReturn([]);

		$result = $this->controller->index();

		$this->assertEquals(200, $result->getStatus());
		$this->assertArrayHasKey('results', $result->getData());
	}

	public function testShowSuccess(): void {
		$config = new \OCA\OpenRegister\Db\Configuration();
		$this->configurationMapper->method('find')->willReturn($config);

		$result = $this->controller->show(1);

		$this->assertEquals(200, $result->getStatus());
	}

	public function testShowNotFound(): void {
		$this->configurationMapper->method('find')
			->willThrowException(new \Exception('not found'));

		$result = $this->controller->show(999);

		$this->assertEquals(404, $result->getStatus());
	}

	public function testCreateSuccess(): void {
		$this->request->method('getParams')->willReturn([
			'title' => 'Test',
		]);
		$config = new \OCA\OpenRegister\Db\Configuration();
		$this->configurationMapper->method('createFromArray')->willReturn($config);

		$result = $this->controller->create();

		$this->assertEquals(201, $result->getStatus());
	}

	public function testCreateSetsDefaultSourceType(): void {
		$this->request->method('getParams')->willReturn([
			'title' => 'Test',
		]);
		$config = new \OCA\OpenRegister\Db\Configuration();
		$this->configurationMapper
			->expects($this->once())
			->method('createFromArray')
			->with($this->callback(function ($data) {
				return $data['sourceType'] === 'local' && $data['isLocal'] === true;
			}))
			->willReturn($config);

		$this->controller->create();
	}

	public function testCreateException(): void {
		$this->request->method('getParams')->willReturn([]);
		$this->configurationMapper->method('createFromArray')
			->willThrowException(new \Exception('Failed'));

		$result = $this->controller->create();

		$this->assertEquals(400, $result->getStatus());
	}

	public function testUpdateSuccess(): void {
		$this->request->method('getParams')->willReturn(['title' => 'Updated']);
		$config = new \OCA\OpenRegister\Db\Configuration();
		$this->configurationMapper->method('updateFromArray')->willReturn($config);

		$result = $this->controller->update(1);

		$this->assertEquals(200, $result->getStatus());
	}

	public function testUpdateRemovesImmutableFields(): void {
		$this->request->method('getParams')->willReturn([
			'id' => 999,
			'organisation' => 'hacked',
			'owner' => 'hacked',
			'created' => '2020-01-01',
			'title' => 'Updated',
		]);
		$config = new \OCA\OpenRegister\Db\Configuration();
		$this->configurationMapper
			->expects($this->once())
			->method('updateFromArray')
			->with(1, $this->callback(function ($data) {
				return !isset($data['id'])
					&& !isset($data['organisation'])
					&& !isset($data['owner'])
					&& !isset($data['created'])
					&& $data['title'] === 'Updated';
			}))
			->willReturn($config);

		$this->controller->update(1);
	}

	public function testPatchDelegatesToUpdate(): void {
		$this->request->method('getParams')->willReturn(['title' => 'Patched']);
		$config = new \OCA\OpenRegister\Db\Configuration();
		$this->configurationMapper->method('updateFromArray')->willReturn($config);

		$result = $this->controller->patch(1);

		$this->assertEquals(200, $result->getStatus());
	}

	public function testDestroySuccess(): void {
		$config = new \OCA\OpenRegister\Db\Configuration();
		$this->configurationMapper->method('find')->willReturn($config);

		$result = $this->controller->destroy(1);

		$this->assertEquals(204, $result->getStatus());
	}

	public function testDestroyException(): void {
		$this->configurationMapper->method('find')
			->willThrowException(new \Exception('not found'));

		$result = $this->controller->destroy(999);

		$this->assertEquals(400, $result->getStatus());
	}

	// ── create() sourceType / isLocal branches ──

	public function testCreateWithGithubSourceTypeSetsIsLocalFalse(): void {
		$this->request->method('getParams')->willReturn([
			'title' => 'GH Config',
			'sourceType' => 'github',
		]);
		$config = new \OCA\OpenRegister\Db\Configuration();
		$this->configurationMapper
			->expects($this->once())
			->method('createFromArray')
			->with($this->callback(function ($data) {
				return $data['sourceType'] === 'github' && $data['isLocal'] === false;
			}))
			->willReturn($config);

		$result = $this->controller->create();

		$this->assertEquals(201, $result->getStatus());
	}

	public function testCreateWithManualSourceTypeSetsIsLocalTrue(): void {
		$this->request->method('getParams')->willReturn([
			'title' => 'Manual Config',
			'sourceType' => 'manual',
		]);
		$config = new \OCA\OpenRegister\Db\Configuration();
		$this->configurationMapper
			->expects($this->once())
			->method('createFromArray')
			->with($this->callback(function ($data) {
				return $data['sourceType'] === 'manual' && $data['isLocal'] === true;
			}))
			->willReturn($config);

		$result = $this->controller->create();

		$this->assertEquals(201, $result->getStatus());
	}

	public function testCreateWithUnknownSourceTypeDefaultsIsLocalTrue(): void {
		// sourceType is something unknown and isLocal is not provided → defaults to true.
		$this->request->method('getParams')->willReturn([
			'title' => 'Unknown Config',
			'sourceType' => 'exotic',
		]);
		$config = new \OCA\OpenRegister\Db\Configuration();
		$this->configurationMapper
			->expects($this->once())
			->method('createFromArray')
			->with($this->callback(function ($data) {
				return $data['isLocal'] === true;
			}))
			->willReturn($config);

		$result = $this->controller->create();

		$this->assertEquals(201, $result->getStatus());
	}

	public function testCreateStripsInternalAndDataParams(): void {
		$this->request->method('getParams')->willReturn([
			'_route' => 'ignored',
			'data' => 'also-ignored',
			'title' => 'Kept',
		]);
		$config = new \OCA\OpenRegister\Db\Configuration();
		$this->configurationMapper
			->expects($this->once())
			->method('createFromArray')
			->with($this->callback(function ($data) {
				return isset($data['title']) && !isset($data['_route']) && !isset($data['data']);
			}))
			->willReturn($config);

		$result = $this->controller->create();

		$this->assertEquals(201, $result->getStatus());
	}

	// ── update() sourceType enforcement branches ──

	public function testUpdateWithUrlSourceTypeSetsIsLocalFalse(): void {
		$this->request->method('getParams')->willReturn([
			'title' => 'URL Config',
			'sourceType' => 'url',
		]);
		$config = new \OCA\OpenRegister\Db\Configuration();
		$this->configurationMapper
			->expects($this->once())
			->method('updateFromArray')
			->with(1, $this->callback(function ($data) {
				return $data['isLocal'] === false;
			}))
			->willReturn($config);

		$result = $this->controller->update(1);

		$this->assertEquals(200, $result->getStatus());
	}

	public function testUpdateWithLocalSourceTypeSetsIsLocalTrue(): void {
		$this->request->method('getParams')->willReturn([
			'sourceType' => 'local',
		]);
		$config = new \OCA\OpenRegister\Db\Configuration();
		$this->configurationMapper
			->expects($this->once())
			->method('updateFromArray')
			->with(1, $this->callback(function ($data) {
				return $data['isLocal'] === true;
			}))
			->willReturn($config);

		$this->controller->update(1);
	}

	public function testUpdateException(): void {
		$this->request->method('getParams')->willReturn(['title' => 'Updated']);
		$this->configurationMapper->method('updateFromArray')
			->willThrowException(new \Exception('Failed to update'));

		$result = $this->controller->update(1);

		$this->assertEquals(400, $result->getStatus());
		$this->assertStringContainsString('Failed to update configuration', $result->getData()['error']);
	}

	// ── export() ──

	// ── import() ──

	public function testImportFromUploadedFile(): void {
		$this->request->method('getUploadedFile')->willReturn(['tmp_name' => '/tmp/test.json']);
		$this->request->method('getParam')
			->willReturnMap([
				['appId', null, 'myapp'],
				['owner', null, 'admin'],
				['version', null, '1.0.0'],
				['force', null, false],
			]);
		$this->request->method('getParams')->willReturn([]);

		$jsonData = [
			'info' => ['title' => 'Test', 'description' => 'Desc', 'version' => '1.0.0'],
			'x-openregister' => ['app' => 'myapp'],
		];
		$this->configurationService->method('getUploadedJson')->willReturn($jsonData);
		$this->configurationService->method('importFromJson')->willReturn(['schemas' => [], 'registers' => [], 'objects' => []]);

		$result = $this->controller->import();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertEquals('Import successful', $data['message']);
		$this->assertArrayHasKey('imported', $data);
	}

	/**
	 * @spec openspec/specs/configuration-import/spec.md#scenario-a-descriptor-carrying-seed-objects-imports
	 */
	public function testADescriptorWhoseSeedObjectsComeBackAsIdsImportsAndListsThem(): void {
		$this->request->method('getUploadedFile')->willReturn(['tmp_name' => '/tmp/test.json']);
		$this->request->method('getParam')
			->willReturnMap([
				['appId', null, 'stackiq'],
				['owner', null, 'admin'],
				['version', null, '1.0.0'],
				['force', null, false],
			]);
		$this->request->method('getParams')->willReturn([]);
		$this->configurationService->method('getUploadedJson')->willReturn(
			['info' => ['title' => 'Stack', 'version' => '1.0.0'], 'x-openregister' => ['app' => 'stackiq']]
		);

		// The seed paths hand back bare ids, the other paths an entity: a mixed list.
		$seeded = new \OCA\OpenRegister\Db\ObjectEntity();
		$seeded->setId(9);
		$this->configurationService->method('importFromJson')->willReturn(
			['registers' => [3], 'schemas' => [5, 5], 'objects' => [7, $seeded, 7]]
		);

		$configuration = new Configuration();
		$this->configurationMapper->method('createFromArray')->willReturn($configuration);
		$this->configurationMapper->expects($this->once())->method('update')->with($configuration)->willReturn($configuration);

		$result = $this->controller->import();

		$this->assertSame(200, $result->getStatus());
		$this->assertSame('Import successful', $result->getData()['message']);
		$this->assertSame([3], $configuration->getRegisters());
		$this->assertSame([5], $configuration->getSchemas());
		$this->assertSame([7, 9], $configuration->getObjects());
	}

	public function testImportBuildsTheConfigurationThroughTheMapper(): void {
		// The entity used to be assembled here with `new Configuration()` and
		// then inserted, and two of the setters wrote `created`/`updated` that
		// the mapper stamps again on insert. It is one call now, so this pins
		// the fields the import actually carries across.
		$this->request->method('getUploadedFile')->willReturn(['tmp_name' => '/tmp/test.json']);
		$this->request->method('getParam')
			->willReturnMap([
				['appId', null, null],
				['owner', null, 'admin'],
				['version', null, '1.0.0'],
				['force', null, false],
			]);
		$this->request->method('getParams')->willReturn([]);

		$jsonData = [
			'info' => ['title' => 'Vergunningen', 'description' => 'Desc', 'version' => '2.1.0'],
			'x-openregister' => ['app' => 'buildiq'],
		];
		$this->configurationService->method('getUploadedJson')->willReturn($jsonData);
		$this->configurationService->method('importFromJson')->willReturn(['schemas' => [], 'registers' => [], 'objects' => []]);

		$seen = null;
		$this->configurationMapper->expects($this->once())
			->method('createFromArray')
			->willReturnCallback(function (array $data) use (&$seen): Configuration {
				$seen = $data;

				return new Configuration();
			});

		$this->controller->import();

		$this->assertSame('Vergunningen', $seen['title']);
		$this->assertSame('2.1.0', $seen['version']);
		$this->assertSame('upload', $seen['sourceType']);
		// No appId parameter, so the descriptor's own app is the fallback.
		$this->assertSame('buildiq', $seen['app']);
		$this->assertSame('admin', $seen['owner']);
		$this->assertArrayNotHasKey('created', $seen, 'the mapper stamps created on insert');
		$this->assertArrayNotHasKey('updated', $seen, 'the mapper stamps updated on insert');
	}

	public function testImportReturnsJsonResponseFromGetUploadedJson(): void {
		// When getUploadedJson returns a JSONResponse (error), it should be returned directly.
		$this->request->method('getUploadedFile')->willReturn([]);
		$this->request->method('getParams')->willReturn([]);

		$errorResponse = new JSONResponse(['error' => 'No file provided'], 400);
		$this->configurationService->method('getUploadedJson')->willReturn($errorResponse);

		$result = $this->controller->import();

		$this->assertEquals(400, $result->getStatus());
	}

	public function testImportException(): void {
		$this->request->method('getUploadedFile')->willReturn([]);
		$this->request->method('getParams')->willReturn([]);

		$this->configurationService->method('getUploadedJson')
			->willThrowException(new \Exception('Parse error'));

		$result = $this->controller->import();

		$this->assertEquals(400, $result->getStatus());
		$this->assertStringContainsString('Failed to import', $result->getData()['error']);
	}

	/**
	 * A known id answers 200 with the entity's JSON, an unknown one 404 with an error body,
	 * and PATCH writes through the same update path.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#scenario-crud-over-configuration-entities
	 *
	 * @return void
	 */
	public function testShowAnswersTheEntityOrA404AndPatchUpdates(): void {
		$config = new \OCA\OpenRegister\Db\Configuration();
		$config->setTitle('Woo-publicaties');
		$this->configurationMapper->method('find')->willReturnCallback(
			static function (int $id) use ($config) {
				if ($id === 1) {
					return $config;
				}

				throw new \OCP\AppFramework\Db\DoesNotExistException('not found');
			}
		);

		$shown = $this->controller->show(1);
		$this->assertSame(200, $shown->getStatus());
		$this->assertSame($config, $shown->getData(), 'the response serialises the entity itself');
		$this->assertSame('Woo-publicaties', json_decode(json_encode($shown->getData()), true)['title']);

		$missing = $this->controller->show(999);
		$this->assertSame(404, $missing->getStatus());
		$this->assertSame(['error' => 'Configuration not found'], $missing->getData());

		$this->request->method('getParams')->willReturn(['title' => 'Patched']);
		$this->configurationMapper->expects($this->once())
			->method('updateFromArray')
			->with(1, $this->callback(static fn (array $data): bool => ($data['title'] ?? null) === 'Patched'))
			->willReturn($config);
		$this->assertSame(200, $this->controller->patch(1)->getStatus());
	}
}
