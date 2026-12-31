<?php

/**
 * Unit tests for ContextChatAudience: the public-read predicate and the audience it resolves.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/context-chat-provider/spec.md#requirement-only-opted-in-published-objects-are-submitted-to-context-chat
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\AuthorizationUnresolvableException;
use OCA\OpenRegister\Mcp\Listener\ContextChatAudience;
use OCA\OpenRegister\Mcp\Listener\ContextChatSubmissionServices;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Db\SchemaMapper;

class ContextChatAudienceTest extends TestCase {

	private PermissionHandler&MockObject $permissionHandler;

	private IUserManager&MockObject $userManager;

	private LoggerInterface&MockObject $logger;

	private ContextChatAudience $audience;

	protected function setUp(): void {
		parent::setUp();

		$this->permissionHandler = $this->createMock(PermissionHandler::class);
		$this->userManager       = $this->createMock(IUserManager::class);
		$this->logger            = $this->createMock(LoggerInterface::class);
		$this->audience          = new ContextChatAudience(
			services: new ContextChatSubmissionServices(
				new \OCA\OpenRegister\Mcp\Listener\ContextChatTargets($this->createMock(ContainerInterface::class), $this->userManager),
				$this->createMock(SchemaMapper::class),
				$this->logger,
			),
			permissionHandler: $this->permissionHandler,
		);
	}

	public function testAnObjectThePublicCannotReadHasNoAudience(): void {
		$this->permissionHandler->method('resolveAuthorization')->willReturn(['read' => ['admin']]);
		$this->permissionHandler->method('hasGroupPermission')->willReturn(false);
		$this->permissionHandler->expects($this->never())->method('getReadableByUsers');

		$this->assertNull($this->audience->forObject(object: new ObjectEntity(), schema: new Schema()));
	}

	public function testAnUnresolvableAuthorizationFailsClosed(): void {
		$this->permissionHandler->method('resolveAuthorization')
			->willThrowException(new AuthorizationUnresolvableException('unresolvable'));
		$this->permissionHandler->expects($this->never())->method('hasGroupPermission');

		$this->assertNull($this->audience->forObject(object: new ObjectEntity(), schema: new Schema()));
	}

	public function testThePublicObjectsNamedReadersAreItsAudience(): void {
		$this->permissionHandler->method('resolveAuthorization')->willReturn(['read' => ['public']]);
		$this->permissionHandler->method('hasGroupPermission')->willReturn(true);
		$this->permissionHandler->method('getReadableByUsers')->willReturn(['alice', 'bob']);
		$this->userManager->expects($this->never())->method('callForSeenUsers');

		$this->assertSame(['alice', 'bob'], $this->audience->forObject(object: new ObjectEntity(), schema: new Schema()));
	}

	public function testAnOpenSchemaFallsBackToEverySeenUserOnce(): void {
		$this->permissionHandler->method('resolveAuthorization')->willReturn(['read' => ['public']]);
		$this->permissionHandler->method('hasGroupPermission')->willReturn(true);
		$this->permissionHandler->method('getReadableByUsers')->willReturn([]);
		$this->userManager->expects($this->once())->method('callForSeenUsers')->willReturnCallback(
			function (callable $callback): void {
				foreach (['carol', 'dave'] as $uid) {
					$user = $this->createMock(IUser::class);
					$user->method('getUID')->willReturn($uid);
					$callback($user);
				}
			}
		);

		$this->assertSame(['carol', 'dave'], $this->audience->forObject(object: new ObjectEntity(), schema: new Schema()));
		// The second object reuses the cached list instead of enumerating the users again.
		$this->assertSame(['carol', 'dave'], $this->audience->forObject(object: new ObjectEntity(), schema: new Schema()));
	}

	public function testAFailingUserEnumerationGivesAnEmptyAudienceAndIsLogged(): void {
		$this->permissionHandler->method('resolveAuthorization')->willReturn(['read' => ['public']]);
		$this->permissionHandler->method('hasGroupPermission')->willReturn(true);
		$this->permissionHandler->method('getReadableByUsers')->willReturn([]);
		$this->userManager->method('callForSeenUsers')->willThrowException(new RuntimeException('database down'));
		$this->logger->expects($this->once())->method('warning');

		$this->assertSame([], $this->audience->forObject(object: new ObjectEntity(), schema: new Schema()));
	}
}
