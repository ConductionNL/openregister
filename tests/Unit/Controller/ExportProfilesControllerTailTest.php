<?php

/**
 * Tail test for ExportProfilesController: a session gone at the administrator check lists as a non-administrator.
 *
 * The listing reads the session for the caller's uid and once more for the
 * administrator flag. A session that is gone at the second read is not an
 * administrator, so the service is asked for the caller's own profiles only.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\ExportProfilesController;
use OCA\OpenRegister\Service\Export\ExportProfileService;
use OCA\OpenRegister\Service\Export\ExportRunRecorder;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ExportProfilesControllerFactory;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(ExportProfilesController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ExportProfilesControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportRunFile::class)]
final class ExportProfilesControllerTailTest extends TestCase {

	public function testASessionGoneAtTheAdministratorCheckListsAsANonAdministrator(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('eigenaar-1');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls($user, null);

		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('isAdmin');
		$service = $this->createMock(ExportProfileService::class);
		$service->expects($this->once())->method('listFor')->with('eigenaar-1', false)->willReturn([]);

		$controller = ExportProfilesControllerFactory::create(
			'openregister',
			$this->createMock(IRequest::class),
			$service,
			$session,
			$groups,
			$this->createMock(ExportRunRecorder::class)
		);

		$response = $controller->index();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['results' => [], 'total' => 0], $response->getData());
	}
}
