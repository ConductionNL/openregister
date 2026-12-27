<?php

/**
 * Tests for the audience of an object's Context Chat content.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\AuthorizationUnresolvableException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Mcp\Listener\ContextChatPublicAudience;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Fail closed; named readers first; every seen user for a broadcast schema.
 */
final class ContextChatPublicAudienceTest extends TestCase {

	/**
	 * An unresolvable authorization or a non-public object has no audience.
	 *
	 * @return void
	 */
	public function testNotPublicHasNoAudience(): void {
		$access = $this->createMock(ObjectAccessInterface::class);
		$access->method('resolveAuthorization')->willReturnOnConsecutiveCalls(
			$this->throwException(new AuthorizationUnresolvableException('broken')),
			['read' => ['staff']]
		);
		$access->method('hasGroupPermission')->willReturn(false);
		$audience = new ContextChatPublicAudience(permissionHandler: $access, userManager: $this->createMock(IUserManager::class), logger: new NullLogger());

		$this->assertNull($audience->resolve(object: new ObjectEntity(), schema: new Schema()));
		$this->assertNull($audience->resolve(object: new ObjectEntity(), schema: new Schema()));
	}//end testNotPublicHasNoAudience()

	/**
	 * Named readers win; without them every seen user is the audience, enumerated once.
	 *
	 * @return void
	 */
	public function testNamedReadersThenSeenUsers(): void {
		$access = $this->createMock(ObjectAccessInterface::class);
		$access->method('resolveAuthorization')->willReturn(['read' => ['public']]);
		$access->method('hasGroupPermission')->willReturn(true);
		$access->method('getReadableByUsers')->willReturnOnConsecutiveCalls(['alice'], [], []);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bob');
		$users = $this->createMock(IUserManager::class);
		$users->expects($this->once())->method('callForSeenUsers')->willReturnCallback(
			function (callable $callback) use ($user): void {
				$callback($user);
			}
		);
		$audience = new ContextChatPublicAudience(permissionHandler: $access, userManager: $users, logger: new NullLogger());

		$this->assertSame(['alice'], $audience->resolve(object: new ObjectEntity(), schema: new Schema()));
		$this->assertSame(['bob'], $audience->resolve(object: new ObjectEntity(), schema: new Schema()));
		$this->assertSame(['bob'], $audience->resolve(object: new ObjectEntity(), schema: new Schema()));
	}//end testNamedReadersThenSeenUsers()
}//end class
