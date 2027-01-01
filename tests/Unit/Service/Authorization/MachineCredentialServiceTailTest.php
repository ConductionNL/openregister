<?php

/**
 * Tail tests for MachineCredentialService: a user backend that does not create the account.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/auth-system/spec.md#requirement-a-service-account-is-a-principal-owned-by-a-team-req-sat-004
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Authorization;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Authorization\MachineCredentialService;
use OCA\OpenRegister\Service\Authorization\ServiceAccountRequest;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A createUser that answers false refuses the provisioning and adds nobody to a group.
 */
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(MachineCredentialService::class)]
#[UsesClass(ServiceAccountRequest::class)]
final class MachineCredentialServiceTailTest extends TestCase {

	/**
	 * The refusal names the uid, and no group membership or config is written.
	 *
	 * @return void
	 */
	public function testAUserTheBackendDoesNotCreateIsRefused(): void {
		$users = $this->createMock(IUserManager::class);
		$users->method('userExists')->willReturn(false);
		$users->expects($this->once())->method('createUser')->with('svc-import-bot')->willReturn(false);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('groupExists')->willReturn(true);
		$groups->expects($this->never())->method('get');
		$config = $this->createMock(IConfig::class);
		$config->expects($this->never())->method('setUserValue');
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturn('secret');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The user "svc-import-bot" could not be created.');

		(new MachineCredentialService($users, $groups, $config, $random))->provision(
			new ServiceAccountRequest('Import bot', 'integrations', 'Anna', 'anna@example.org', 'Nightly import'),
			'admin'
		);
	}//end testAUserTheBackendDoesNotCreateIsRefused()
}//end class
