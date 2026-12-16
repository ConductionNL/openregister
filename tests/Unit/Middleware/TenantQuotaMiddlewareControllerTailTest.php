<?php

/**
 * Tail test for TenantQuotaMiddleware: a controller instance is judged by its own class.
 *
 * The framework can hand the middleware the controller object instead of its
 * class name; it is then judged by its class, so a controller that is not on
 * the status-exempt list is refused in a suspended organisation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/tenant-lifecycle/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Middleware\InboundCall;
use OCA\OpenRegister\Middleware\TenantQuotaMiddleware;
use OCA\OpenRegister\Middleware\TenantStatusException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Utility\IControllerMethodReflector;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(TenantQuotaMiddleware::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\InboundCall::class)]
#[UsesClass(\OCA\OpenRegister\Middleware\TenantStatusException::class)]
final class TenantQuotaMiddlewareControllerTailTest extends TestCase {

	public function testAControllerInstanceOffTheExemptListIsRefusedInASuspendedOrganisation(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));
		$organisation = new Organisation();
		$organisation->setStatus('suspended');
		$tenancy = $this->createMock(TenancyInterface::class);
		$tenancy->method('getActiveOrganisation')->willReturn($organisation);
		$logger = $this->createMock(LoggerInterface::class);

		$middleware = new TenantQuotaMiddleware(
			$tenancy,
			new InboundCall($this->createMock(IRequest::class), $session, $this->createMock(IControllerMethodReflector::class), $logger),
			$this->createMock(IGroupManager::class)
		);

		$this->expectException(TenantStatusException::class);
		$this->expectExceptionCode(403);
		$middleware->beforeController($this->createMock(Controller::class), 'index');
	}
}
