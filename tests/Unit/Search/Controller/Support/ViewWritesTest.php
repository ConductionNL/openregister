<?php

/**
 * Unit tests for ViewWrites.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Search\Controller\Support
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\ViewAlertsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReachInterface;
use OCA\OpenRegister\Search\Controller\Support\ViewResponses;
use OCA\OpenRegister\Search\Controller\Support\ViewsControllerServices;
use OCA\OpenRegister\Search\Controller\Support\ViewStoreServices;
use OCA\OpenRegister\Search\Controller\Support\ViewWrites;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Service\ViewPresentationService;
use OCA\OpenRegister\Search\Service\ViewService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The reach lookup and the unauthenticated refusals of the write paths.
 */
class ViewWritesTest extends TestCase {

	/**
	 * The view store.
	 *
	 * @var ViewService&MockObject
	 */
	private ViewService&MockObject $viewService;

	/**
	 * The caller's reach over views.
	 *
	 * @var ViewerReachInterface&MockObject
	 */
	private ViewerReachInterface&MockObject $viewers;

	/**
	 * The writes under test.
	 *
	 * @var ViewWrites
	 */
	private ViewWrites $writes;

	/**
	 * Build the writes over mocked services.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->viewService = $this->createMock(originalClassName: ViewService::class);
		$this->viewers     = $this->createMock(originalClassName: ViewerReachInterface::class);
		$services          = new ViewsControllerServices(
			views: new ViewStoreServices(viewService: $this->viewService, viewPresentation: $this->createMock(originalClassName: ViewPresentationService::class)),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			viewers: $this->viewers,
			alerts: $this->createMock(originalClassName: ViewAlertsInterface::class)
		);
		$this->writes      = new ViewWrites(
			services: $services,
			responses: new ViewResponses(logger: $this->createMock(originalClassName: LoggerInterface::class)),
			request: $this->createMock(originalClassName: IRequest::class)
		);
	}//end setUp()

	/**
	 * A view that reaches the caller comes back with the caller's access set on it.
	 *
	 * @return void
	 */
	public function testReachableViewCarriesTheCallersAccess(): void {
		$view  = new View();
		$reach = new ViewerReach(userId: 'alice', groups: [], isAdmin: false);
		$this->viewService->method('findById')->willReturn($view);
		$this->viewers->method('reachOf')->willReturn($reach);
		$this->viewers->method('reaches')->willReturn(true);
		$this->viewers->method('accessOf')->willReturn('read');

		$found = $this->writes->requireReachableView(id: 'v1', userId: 'alice');

		$this->assertSame(expected: $view, actual: $found);
		$this->assertSame(expected: 'read', actual: $found->getAccess());
	}//end testReachableViewCarriesTheCallersAccess()

	/**
	 * A view that does not reach the caller reads as missing.
	 *
	 * @return void
	 */
	public function testUnreachableViewReadsAsMissing(): void {
		$this->viewService->method('findById')->willReturn(new View());
		$this->viewers->method('reachOf')->willReturn(new ViewerReach(userId: 'bob', groups: [], isAdmin: false));
		$this->viewers->method('reaches')->willReturn(false);

		$this->expectException(exception: DoesNotExistException::class);
		$this->writes->requireReachableView(id: 'v1', userId: 'bob');
	}//end testUnreachableViewReadsAsMissing()

	/**
	 * Without a signed-in caller, create, update and patch refuse with 401 and store nothing.
	 *
	 * @return void
	 */
	public function testWritesWithoutACallerAreRefused(): void {
		$this->viewers->method('currentUid')->willReturn('');
		$this->viewService->expects($this->never())->method('create');
		$this->viewService->expects($this->never())->method('revise');

		$this->assertSame(expected: 401, actual: $this->writes->createView()->getStatus());
		$this->assertSame(expected: 401, actual: $this->writes->updateView(id: 'v1')->getStatus());
		$this->assertSame(expected: 401, actual: $this->writes->patchView(id: 'v1')->getStatus());
	}//end testWritesWithoutACallerAreRefused()
}//end class
