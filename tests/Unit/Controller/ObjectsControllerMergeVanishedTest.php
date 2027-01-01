<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ObjectExporterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectImporterInterface;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A merge whose objects pass the access check but vanish before the merge runs answers 404.
 *
 * The neighbouring 404 test in ObjectsControllerTest never reaches the merge: both
 * objects are unreadable there, so the access check answers first. Here both are
 * readable and permitted, and it is mergeObjects() that reports the object gone.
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
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\MagicMappingOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\PermissionCheckOptions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LazyObjectTransfer::class)]
class ObjectsControllerMergeVanishedTest extends TestCase {
	private ObjectsController $controller;
	private IRequest&MockObject $request;
	private ObjectService&MockObject $objectService;
	private SchemaMapper&MockObject $schemaMapper;
	private ContainerInterface&MockObject $container;

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->objectService = $this->createMock(ObjectService::class);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->container = $this->createMock(ContainerInterface::class);

		$this->controller = ObjectsControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$this->container,
			$this->createMock(RegisterMapper::class),
			$this->schemaMapper,
			$this->createMock(AuditTrailMapper::class),
			$this->objectService,
			$this->createMock(IUserSession::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(ObjectExporterInterface::class),
			$this->createMock(ObjectImporterInterface::class),
			null,
			$this->createMock(LoggerInterface::class)
		);
	}

	public function testMergeAnswers404WhenTheSourceVanishesDuringTheMerge(): void {
		$this->request->method('getParams')->willReturn(['target' => 'uuid-456', 'object' => ['title' => 'Merged']]);
		$this->objectService->method('find')->willReturnCallback(
			static function ($id): ObjectEntity {
				$object = new ObjectEntity();
				$object->setUuid((string)$id);
				$object->setOwner('owner-1');
				return $object;
			}
		);
		$this->schemaMapper->method('find')->willReturn(new Schema());
		$permissions = $this->createMock(PermissionHandlerInterface::class);
		$permissions->expects($this->exactly(2))->method('hasPermission')->willReturn(true);
		$this->container->method('get')->willReturnCallback(
			static fn (string $id) => $id === PermissionHandlerInterface::class ? $permissions : null
		);
		$this->objectService->expects($this->once())->method('mergeObjects')
			->with('uuid-123', ['target' => 'uuid-456', 'object' => ['title' => 'Merged']])
			->willThrowException(new DoesNotExistException('gone'));

		$result = $this->controller->merge('uuid-123', 'reg1', 'schema1', $this->objectService);

		$this->assertSame(404, $result->getStatus());
		$this->assertSame(['error' => 'Object not found'], $result->getData());
	}
}
