<?php

/**
 * POST /api/objects/reads on ObjectsController: the batch is built on the
 * container's rate limiter and middleware replay and answers what the batch
 * answers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-several-object-list-reads-can-be-asked-in-one-request
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\ControllerMiddlewareReplayInterface;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCP\App\IAppManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Security\RateLimiting\ILimiter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * ObjectsController::reads() over the real batch.
 */
#[CoversClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectReadBatch::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectReadRun::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectReadControllers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectReadList::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectReadRateLimit::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectReadResult::class)]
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
class ObjectsControllerReadsTest extends TestCase {

	/**
	 * The request, mocked.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The services the batch is asked for, by id.
	 *
	 * @var list<string>
	 */
	private array $asked = [];

	/**
	 * The controller under test.
	 *
	 * @var ObjectsController
	 */
	private ObjectsController $controller;

	/**
	 * Build the controller on a container that answers the limiter and the replay.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$userSession   = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($this->createMock(IUser::class));

		$services  = [
			ILimiter::class                           => $this->createMock(ILimiter::class),
			ControllerMiddlewareReplayInterface::class => $this->createMock(ControllerMiddlewareReplayInterface::class),
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($services): mixed {
				$this->asked[] = $id;
				return $services[$id];
			}
		);

		$this->controller = ObjectsControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$container,
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(AuditTrailMapper::class),
			$this->createMock(ObjectService::class),
			$userSession,
			$this->createMock(IGroupManager::class),
			$this->createMock(ExportService::class),
			$this->createMock(ImportService::class),
			$this->createMock(IEventDispatcher::class),
			$this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * Send `reads` as this body parameter.
	 *
	 * @param mixed $reads The `reads` parameter.
	 *
	 * @return void
	 */
	private function withReads(mixed $reads): void {
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($key === 'reads' ? $reads : $default)
		);
	}//end withReads()

	/**
	 * No reads answers an empty result list, after building the batch on the container's services.
	 *
	 * @return void
	 */
	public function testNoReadsAnswersAnEmptyList(): void {
		$this->withReads([]);

		$response = $this->controller->reads();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['results' => []], $response->getData());
		$this->assertSame([ILimiter::class, ControllerMiddlewareReplayInterface::class], $this->asked);
	}//end testNoReadsAnswersAnEmptyList()

	/**
	 * A `reads` that is not a list is refused as a malformed batch.
	 *
	 * @return void
	 */
	public function testAReadsMapIsRefusedWith400(): void {
		$this->withReads(['first' => ['register' => 'r', 'schema' => 's']]);

		$response = $this->controller->reads();

		$this->assertSame(400, $response->getStatus());
		$this->assertStringContainsString('reads must be a list', json_encode($response->getData()));
	}//end testAReadsMapIsRefusedWith400()
}//end class
