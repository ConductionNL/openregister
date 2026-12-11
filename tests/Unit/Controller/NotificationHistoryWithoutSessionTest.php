<?php

/**
 * GET /api/notifications/history without a session.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Notifications\Controller\NotificationHistoryController;
use OCA\OpenRegister\Notifications\Controller\Support\NotificationHistoryControllerServices;
use OCA\OpenRegister\Notifications\Db\NotificationHistoryMapper;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationClearingService;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * No session reads no history and asks nobody whether they are an admin.
 */
final class NotificationHistoryWithoutSessionTest extends TestCase {

	/**
	 * Without a signed-in user the history is a 401 and the mapper is never read.
	 *
	 * @return void
	 */
	public function testWithoutASessionTheHistoryIs401(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$mapper = $this->createMock(NotificationHistoryMapper::class);
		$mapper->expects($this->never())->method($this->anything());
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('isAdmin');

		$controller = new NotificationHistoryController(
			$this->createMock(IRequest::class),
			new NotificationHistoryControllerServices(
				mapper: $mapper,
				userSession: $session,
				groupManager: $groups,
				clearing: $this->createMock(NotificationClearingService::class)
			)
		);

		$response = $controller->index();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $response->getData());
	}//end testWithoutASessionTheHistoryIs401()
}//end class
