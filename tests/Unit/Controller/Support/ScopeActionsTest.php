<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ScopeActions;
use OCA\OpenRegister\Controller\Support\ScopeCaller;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Object\ProvenanceRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The actions a caller may take on a schema, and why: admin, granted per action, or none on failure.
 */
final class ScopeActionsTest extends TestCase {
	private PermissionHandlerInterface&MockObject $permissions;

	private Schema $schema;

	protected function setUp(): void {
		$this->permissions = $this->createMock(PermissionHandlerInterface::class);
		$this->schema      = new Schema();
	}

	private function actions(): ScopeActions {
		return new ScopeActions(permissionHandler: $this->permissions);
	}

	public function testAnAdministratorMayTakeEveryAction(): void {
		$this->permissions->expects($this->never())->method('hasPermission');

		$this->assertSame(
			['read', 'create', 'update', 'delete', 'list'],
			$this->actions()->forCaller(schema: $this->schema, caller: new ScopeCaller(userId: 'admin', isAdmin: true))
		);
	}

	public function testAUserGetsOnlyTheGrantedActionsInOrder(): void {
		$asked = [];
		$this->permissions->method('hasPermission')->willReturnCallback(
			function (PermissionAsk $ask) use (&$asked): bool {
				$asked[] = [$ask->action, $ask->check()->userId];
				return in_array($ask->action, ['list', 'read'], true);
			}
		);

		$granted = $this->actions()->forCaller(schema: $this->schema, caller: new ScopeCaller(userId: 'alice', isAdmin: false));

		$this->assertSame(['read', 'list'], $granted);
		$this->assertSame(
			[['read', 'alice'], ['create', 'alice'], ['update', 'alice'], ['delete', 'alice'], ['list', 'alice']],
			$asked
		);
	}

	public function testAnActionWhoseCheckThrowsIsNotGranted(): void {
		$this->permissions->method('hasPermission')->willReturnCallback(
			function (PermissionAsk $ask): bool {
				if ($ask->action === 'update') {
					throw new RuntimeException('rule engine down');
				}
				return true;
			}
		);

		$granted = $this->actions()->forCaller(schema: $this->schema, caller: new ScopeCaller(userId: 'alice', isAdmin: false));

		$this->assertSame(['read', 'create', 'delete', 'list'], $granted);
	}

	public function testAnAdministratorsProvenanceNamesTheAdminForEveryAction(): void {
		$this->permissions->expects($this->never())->method('provenanceFor');

		$provenance = $this->actions()->provenanceFor(schema: $this->schema, caller: new ScopeCaller(userId: 'admin', isAdmin: true));

		$this->assertSame(['read', 'create', 'update', 'delete', 'list'], array_keys($provenance));
		$this->assertSame(
			['granted' => true, 'source' => 'admin', 'rule' => null, 'principal' => 'admin', 'role' => null],
			$provenance['delete']
		);
	}

	public function testAUsersProvenanceIsAskedForEveryActionOfThatUser(): void {
		$this->permissions->expects($this->once())->method('provenanceFor')
			->with($this->callback(
				fn (ProvenanceRequest $request): bool => $request->userId === 'alice'
					&& $request->actions === ['read', 'create', 'update', 'delete', 'list']
					&& $request->schema === $this->schema
			))
			->willReturn(['read' => ['granted' => true, 'source' => 'rule']]);

		$provenance = $this->actions()->provenanceFor(schema: $this->schema, caller: new ScopeCaller(userId: 'alice', isAdmin: false));

		$this->assertSame(['read' => ['granted' => true, 'source' => 'rule']], $provenance);
	}

	public function testAProvenanceThatThrowsAnswersEmpty(): void {
		$this->permissions->method('provenanceFor')->willThrowException(new RuntimeException('explain failed'));

		$this->assertSame(
			[],
			$this->actions()->provenanceFor(schema: $this->schema, caller: new ScopeCaller(userId: 'alice', isAdmin: false))
		);
	}
}
