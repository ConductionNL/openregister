<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/context-chat-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\AuthorizationUnresolvableException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Mcp\Listener\ContextChatAudience;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The audience of a publicly readable object, fail-closed.
 */
class ContextChatAudienceTest extends TestCase {

	/** @var ObjectAccessInterface&MockObject */
	private ObjectAccessInterface $access;

	/** @var IUserManager&MockObject */
	private IUserManager $users;

	/**
	 * Fresh mocks per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->access = $this->createMock(ObjectAccessInterface::class);
		$this->users  = $this->createMock(IUserManager::class);
	}//end setUp()

	/**
	 * An unresolvable authorization, or an object the public may not read, has no audience.
	 *
	 * @return void
	 */
	public function testNoAudienceUnlessThePublicMayRead(): void {
		$this->access->method('resolveAuthorization')->willThrowException(new AuthorizationUnresolvableException('broken rule'));
		$this->assertNull($this->audience()->publicReaders(object: new ObjectEntity(), schema: new Schema()));

		$this->setUp();
		$this->access->method('resolveAuthorization')->willReturn(['read' => ['staff']]);
		$this->access->method('hasGroupPermission')->willReturn(false);
		$this->access->expects($this->never())->method('getReadableByUsers');
		$this->assertNull($this->audience()->publicReaders(object: new ObjectEntity(), schema: new Schema()));
	}//end testNoAudienceUnlessThePublicMayRead()

	/**
	 * A public object with named readers goes to those readers only.
	 *
	 * @return void
	 */
	public function testNamedReadersWin(): void {
		$this->access->method('resolveAuthorization')->willReturn(['read' => ['public']]);
		$this->access->method('hasGroupPermission')->willReturn(true);
		$this->access->method('getReadableByUsers')->willReturn(['alice', 'bob']);
		$this->users->expects($this->never())->method('callForSeenUsers');

		$this->assertSame(['alice', 'bob'], $this->audience()->publicReaders(object: new ObjectEntity(), schema: new Schema()));
	}//end testNamedReadersWin()

	/**
	 * A broadcast object goes to every seen user, enumerated once per audience.
	 *
	 * @return void
	 */
	public function testABroadcastGoesToEverySeenUserOnce(): void {
		$this->access->method('resolveAuthorization')->willReturn(null);
		$this->access->method('hasGroupPermission')->willReturn(true);
		$this->access->method('getReadableByUsers')->willReturn([]);
		$this->users->expects($this->once())->method('callForSeenUsers')->willReturnCallback(function (callable $each): void {
			foreach (['alice', 'carol'] as $uid) {
				$user = $this->createMock(IUser::class);
				$user->method('getUID')->willReturn($uid);
				$each($user);
			}
		});

		$audience = $this->audience();
		$this->assertSame(['alice', 'carol'], $audience->publicReaders(object: new ObjectEntity(), schema: new Schema()));
		$this->assertSame(['alice', 'carol'], $audience->publicReaders(object: new ObjectEntity(), schema: new Schema()));
	}//end testABroadcastGoesToEverySeenUserOnce()

	/**
	 * The audience under test.
	 *
	 * @return ContextChatAudience
	 */
	private function audience(): ContextChatAudience {
		return new ContextChatAudience(permissionHandler: $this->access, userManager: $this->users, logger: new NullLogger());
	}//end audience()
}//end class
