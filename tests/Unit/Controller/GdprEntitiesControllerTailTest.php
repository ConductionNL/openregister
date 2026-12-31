<?php

/**
 * Tail test for GdprEntitiesController: a session gone at the administrator check is scoped, not unscoped.
 *
 * The listing reads the session once to refuse an anonymous caller and once more
 * to decide whether the caller is an administrator. A session that is gone at the
 * second read is not an administrator, so the listing falls back to the active
 * organisation scope, and without one it is the empty page (fail-closed).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\GdprEntitiesController;
use OCA\OpenRegister\Db\GdprEntityMapper;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use OCA\OpenRegister\Service\Decision\DecisionVisibility;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\GdprEntitiesControllerFactory;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(GdprEntitiesController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GdprEntitiesControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GdprEntitiesDomain::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GdprEntitiesMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GdprEntitiesPlatform::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\GdprEntityQueries::class)]
final class GdprEntitiesControllerTailTest extends TestCase {

	public function testASessionGoneAtTheAdministratorCheckGetsTheEmptyScopedPage(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls($user, null);

		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('isAdmin');
		$organisations = $this->createMock(OrganisationService::class);
		$organisations->expects($this->once())->method('activeOrganisationUuid')->willReturn(null);
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');

		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, $default = null) => $default);

		$controller = GdprEntitiesControllerFactory::create(
			$request,
			$this->createMock(GdprEntityMapper::class),
			$this->createMock(EntityMentionDecisionsInterface::class),
			$db,
			$this->createMock(LoggerInterface::class),
			$session,
			$groups,
			$organisations,
			$this->createMock(DecisionVisibility::class)
		);

		$response = $controller->index();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['success' => true, 'data' => [], 'count' => 0, 'limit' => 50, 'offset' => 0], $response->getData());
	}
}
