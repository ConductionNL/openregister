<?php

/**
 * ObjectReadControllers without its test closures: a read gets a fresh
 * ObjectsController on its own request with the container's shared services,
 * and is answered by that controller's index() with the container's object
 * service.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/object-list-reads-in-one-request/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\ObjectReadControllers;
use OCA\OpenRegister\Controller\Support\ObjectReadRequest;
use OCA\OpenRegister\Controller\Support\ObjectsControllerServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionProperty;

/**
 * The default construction and call of ObjectReadControllers.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ObjectReadControllers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectReadRequest::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GeoServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LinkedDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectGovernanceServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectStore::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LazyObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ObjectReadControllersDefaultsTest extends TestCase {

	/**
	 * Without a closure, the read's controller is an ObjectsController on the read's own request.
	 *
	 * @return void
	 */
	public function testAReadGetsAnObjectsControllerOnItsOwnRequest(): void {
		$args = ObjectsControllerFactory::args(
			'openregister',
			$this->createMock(IRequest::class),
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(AuditTrailMapper::class),
			$this->createMock(ObjectService::class),
			$this->createMock(IUserSession::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(ExportService::class),
			$this->createMock(ImportService::class)
		);
		$asked     = [];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use (&$asked, $args): mixed {
				$asked[] = $id;
				return match ($id) {
					ControllerSession::class => $args[2],
					ObjectsControllerServices::class => $args[3],
				};
			}
		);

		$controllers = new ObjectReadControllers(container: $container);
		$readRequest = $controllers->readRequest(
			request: $this->createMock(IRequest::class),
			query: '_limit=5',
			register: 'meetings',
			schema: 'meeting'
		);

		$controller = $controllers->controllerFor(readRequest: $readRequest);

		$this->assertInstanceOf(ObjectsController::class, $controller);
		$this->assertSame([ControllerSession::class, ObjectsControllerServices::class], $asked);
		$request = new ReflectionProperty($controller, 'request');
		$this->assertSame($readRequest, $request->getValue($controller));
	}//end testAReadGetsAnObjectsControllerOnItsOwnRequest()

	/**
	 * Without a closure, a read is answered by the controller's index() with the container's object service.
	 *
	 * @return void
	 */
	public function testAReadIsAnsweredByIndexWithTheObjectService(): void {
		$objects   = $this->createMock(ObjectOperationsInterface::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectOperationsInterface::class)->willReturn($objects);
		$answer     = new JSONResponse(data: ['results' => [], 'total' => 0]);
		$controller = $this->createMock(ObjectsController::class);
		$controller->expects($this->once())->method('index')
			->with('meetings', 'meeting', $objects)
			->willReturn($answer);

		$response = (new ObjectReadControllers(container: $container))->index(
			controller: $controller,
			register: 'meetings',
			schema: 'meeting'
		);

		$this->assertSame($answer, $response);
	}//end testAReadIsAnsweredByIndexWithTheObjectService()
}//end class
