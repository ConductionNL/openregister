<?php

/**
 * Unit tests for NamedUserScope: the object service's runAs scope without the object service.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/delegated-identity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\NamedUserScope;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The named user acts inside the callable; the previous user is back after it.
 */
class NamedUserScopeTest extends TestCase {

	/**
	 * The active user as the session double holds it.
	 *
	 * @var IUser|null
	 */
	private ?IUser $active = null;

	/**
	 * Every user the scope set, in order.
	 *
	 * @var array<int, string|null>
	 */
	private array $set = [];

	private NamedUserScope $scope;

	protected function setUp(): void {
		parent::setUp();

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnCallback(fn (): ?IUser => $this->active);
		$session->method('setVolatileActiveUser')->willReturnCallback(
			function (?IUser $user): void {
				$this->active = $user;
				$this->set[]  = $user?->getUID();
			}
		);
		$session->expects($this->never())->method('setUser');

		$this->scope = new NamedUserScope($session);
	}

	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}

	public function testTheCallableRunsAsTheNamedUserAndThePreviousUserIsRestored(): void {
		$this->active = $this->user('admin');

		$seen = $this->scope->run($this->user('alice'), fn (): ?string => $this->active?->getUID());

		$this->assertSame('alice', $seen);
		$this->assertSame('admin', $this->active?->getUID());
		$this->assertSame(['alice', 'admin'], $this->set);
	}

	public function testThePreviousUserIsRestoredWhenTheCallableThrows(): void {
		try {
			$this->scope->run($this->user('alice'), static function (): void {
				throw new RuntimeException('denied');
			});
			$this->fail('The exception should reach the caller.');
		} catch (RuntimeException $denied) {
			$this->assertSame('denied', $denied->getMessage());
		}

		$this->assertNull($this->active);
		$this->assertSame(['alice', null], $this->set);
	}

	public function testASystemScopeIsLiftedForTheCallable(): void {
		$inside = (new SystemOperationContext())->run(
			fn (): bool => $this->scope->run($this->user('alice'), static fn (): bool => (new SystemOperationContext())->isActive())
		);

		$this->assertFalse($inside);
		$this->assertFalse((new SystemOperationContext())->isActive());
	}

	public function testNestedScopesReturnToTheirCaller(): void {
		$trail = $this->scope->run(
			$this->user('alice'),
			fn (): array => [
				$this->scope->run($this->user('bob'), fn (): ?string => $this->active?->getUID()),
				$this->active?->getUID(),
			]
		);

		$this->assertSame(['bob', 'alice'], $trail);
		$this->assertNull($this->active);
	}
}
