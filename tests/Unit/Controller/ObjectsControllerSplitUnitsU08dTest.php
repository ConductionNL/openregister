<?php

/**
 * The helpers split out of the listing, facet and permitted-actions units of ObjectsController.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Controller\Support\ObjectShow;
use OCA\OpenRegister\Controller\Support\ShowServices;
use OCA\OpenRegister\Controller\Support\ShownEntity;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCP\App\IAppManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Drives the private helpers directly; the listing and show routes have their own golden tests.
 */
class ObjectsControllerSplitUnitsU08dTest extends TestCase {

	/**
	 * A counted total gives its pages, rounded up; an uncounted one gives a single page.
	 *
	 * @return void
	 */
	public function testThePageCountRoundsUpAndDefaultsToOne(): void {
		$pageCount = new ReflectionMethod(ObjectsController::class, 'pageCount');

		$this->assertSame(3, $pageCount->invoke(null, 41, 20));
		$this->assertSame(2, $pageCount->invoke(null, 40, 20));
		$this->assertSame(0, $pageCount->invoke(null, 0, 20));
		$this->assertSame(1, $pageCount->invoke(null, null, 20));
	}//end testThePageCountRoundsUpAndDefaultsToOne()

	/**
	 * Resolved actions are added to the record's @self block.
	 *
	 * @return void
	 */
	public function testResolvedActionsAreAddedToTheRecord(): void {
		$permissions = $this->createMock(PermissionHandler::class);
		$permissions->method('permittedActionsFor')->willReturn(['read', 'update']);

		$record = $this->withResolvedActions($permissions, $this->createMock(LoggerInterface::class));

		$this->assertSame(['id' => 'o-1', '@self' => ['id' => 'o-1', 'actions' => ['read', 'update']]], $record);
	}//end testResolvedActionsAreAddedToTheRecord()

	/**
	 * Actions that cannot be resolved leave the record as it was and log a warning.
	 *
	 * @return void
	 */
	public function testActionsThatCannotBeResolvedLeaveTheRecordAlone(): void {
		$permissions = $this->createMock(PermissionHandler::class);
		$permissions->method('permittedActionsFor')->willThrowException(new \RuntimeException('No group cache.'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$record = $this->withResolvedActions($permissions, $logger);

		$this->assertSame(['id' => 'o-1', '@self' => ['id' => 'o-1']], $record);
	}//end testActionsThatCannotBeResolvedLeaveTheRecordAlone()

	/**
	 * Run withResolvedActions on a small record.
	 *
	 * @param PermissionHandler $permissions The permission handler the show carries.
	 * @param LoggerInterface   $logger      The controller's logger.
	 *
	 * @return array<string, mixed> The record.
	 */
	private function withResolvedActions(PermissionHandler $permissions, LoggerInterface $logger): array {
		$services = new ShowServices($this->createMock(ObjectService::class), $permissions, $this->createMock(CacheHandlerInterface::class));
		$show     = new ObjectShow('o-1', ['r', 's'], ['schemaEntity' => new Schema()], $services);
		$shown    = new ShownEntity($show, new ObjectEntity(), ['@self.actions']);

		$method = new ReflectionMethod(ObjectsController::class, 'withResolvedActions');

		return $method->invoke($this->controller($logger), ['id' => 'o-1', '@self' => ['id' => 'o-1']], $shown);
	}//end withResolvedActions()

	/**
	 * A controller over mocks.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return ObjectsController
	 */
	private function controller(LoggerInterface $logger): ObjectsController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn([]);

		return ObjectsControllerFactory::create(
			'openregister',
			$request,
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
			$this->createMock(ImportService::class),
			$this->createMock(IEventDispatcher::class),
			$logger
		);
	}//end controller()
}//end class
