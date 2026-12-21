<?php

/**
 * Tail test for PermissionsAuditController::matrix(): without the matrix services the export is unavailable.
 *
 * An administrator asking a well-formed matrix export on an instance where the
 * matrix export is not wired gets 503, not a 500.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\PermissionsAuditController;
use OCA\OpenRegister\Service\Rbac\AdminGate;
use OCA\OpenRegister\Service\Rbac\DenyEnforcementMode;
use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogue;
use OCA\OpenRegister\Service\Rbac\PermissionReportScope;
use OCA\OpenRegister\Service\Rbac\ScopeAudit;
use OCA\OpenRegister\Tests\Unit\Controller\Support\PermissionsAuditControllerFactory;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(PermissionsAuditController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\PermissionsAuditControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\PermissionsDenyPreview::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\PermissionsAuditRules::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\PermissionsAuditScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AdminGate::class)]
final class PermissionsAuditControllerTailTest extends TestCase {

	public function testAMatrixExportWithoutTheMatrixServicesIsUnavailable(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);
		$groups->method('isInGroup')->willReturn(true);

		$controller = PermissionsAuditControllerFactory::create(
			appName: 'openregister',
			request: $this->createMock(IRequest::class),
			catalogue: $this->createMock(PermissionCatalogue::class),
			enforcement: $this->createMock(DenyEnforcementMode::class),
			denyResolver: $this->createMock(DenyResolver::class),
			scope: $this->createMock(PermissionReportScope::class),
			audit: $this->createMock(ScopeAudit::class),
			adminGate: new AdminGate(userSession: $session, groupManager: $groups)
		);

		$response = $controller->matrix(format: 'json', level: 'user');

		$this->assertSame(503, $response->getStatus());
		$this->assertSame(['error' => 'The matrix export is not available.'], $response->getData());
	}

	public function testARegisterFilterThatResolvesToNoRegisterEntityLooksSchemasUpEverywhere(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);
		$groups->method('isInGroup')->willReturn(true);

		$scope = $this->createMock(PermissionReportScope::class);
		$scope->method('registers')->with('zaken')->willReturn(['zaken']);
		$scope->expects($this->once())->method('schemas')->with('zaak', null)->willReturn([]);
		$audit = $this->createMock(ScopeAudit::class);
		$audit->expects($this->once())->method('rows')->with(['zaken'], [])->willReturn([]);

		$controller = PermissionsAuditControllerFactory::create(
			appName: 'openregister',
			request: $this->createMock(IRequest::class),
			catalogue: $this->createMock(PermissionCatalogue::class),
			enforcement: $this->createMock(DenyEnforcementMode::class),
			denyResolver: $this->createMock(DenyResolver::class),
			scope: $scope,
			audit: $audit,
			adminGate: new AdminGate(userSession: $session, groupManager: $groups)
		);

		$response = $controller->scopeAudit(register: 'zaken', schema: 'zaak');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(0, $response->getData()['schemaCount']);
	}
}
