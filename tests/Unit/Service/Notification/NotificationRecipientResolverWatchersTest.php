<?php

/**
 * Unit tests for the `watchers` recipient kind.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-rule-may-address-the-objects-watchers
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectWatchersInterface;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolver;
use OCA\OpenRegister\Notifications\Service\Notification\RecipientSource;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCP\IGroupManager;
use OCP\IServerContainer;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The dispatcher resolves the block, and checks read while it does.
 *
 * The failure worth testing is not "a watcher is notified" — that one is
 * obvious the first time anyone tries it. It is the silent one: a watcher
 * whose group membership changed keeps receiving a sensitive case forever,
 * because the only read check ran when they subscribed.
 *
 * @coversDefaultClass \OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolver
 */
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\GroupRecipients::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\WatcherRecipients::class)]
class NotificationRecipientResolverWatchersTest extends TestCase {

	/**
	 * The object the rule fired on.
	 *
	 * @var ObjectEntity
	 */
	private ObjectEntity $object;

	/**
	 * The watcher primitive, mocked.
	 *
	 * @var ObjectWatchersInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private ObjectWatchersInterface $watchers;

	/**
	 * The RBAC evaluator, mocked.
	 *
	 * @var ObjectAccessInterface
	 */
	private ObjectAccessInterface $permissions;

	/**
	 * Build the fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->object = new ObjectEntity();
		$this->object->setUuid('uuid-case-1');

		$this->watchers = $this->createMock(ObjectWatchersInterface::class);
		$this->permissions = $this->createMock(ObjectAccessInterface::class);
	}//end setUp()

	/**
	 * A resolver wired to the mocked watcher service and permission handler.
	 *
	 * @return NotificationRecipientResolver
	 */
	private function makeResolver(): NotificationRecipientResolver {
		$container = $this->createMock(IServerContainer::class);
		$container->method('get')->willReturnCallback(
			function (string $id) {
				if ($id === ObjectWatchersInterface::class) {
					return $this->watchers;
				}

				if ($id === ObjectAccessInterface::class) {
					return $this->permissions;
				}

				return null;
			}
		);

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('userExists')->willReturn(true);

		return new NotificationRecipientResolver(
			$userManager,
			$this->createMock(IGroupManager::class),
			$this->createMock(LoggerInterface::class),
			$container
		);
	}//end makeResolver()

	/**
	 * Every watcher who may still read the object is addressed.
	 *
	 * @return void
	 */
	public function testWatchersAreResolvedToUids(): void {
		$this->watchers->method('watcherUids')->willReturn(['teamlead', 'clerk']);
		$this->permissions->method('getReadableByUsers')->willReturn(['teamlead', 'clerk', 'owner']);

		$uids = $this->makeResolver()->resolve([['watchers' => true]], new RecipientSource([], $this->object, [], []));

		$this->assertEqualsCanonicalizing(['teamlead', 'clerk'], $uids);
	}//end testWatchersAreResolvedToUids()

	/**
	 * A watcher who is also addressed another way is told once, not twice.
	 *
	 * @return void
	 */
	public function testAWatcherWhoIsAlsoTheAssigneeIsToldOnce(): void {
		$this->watchers->method('watcherUids')->willReturn(['teamlead']);
		$this->permissions->method('getReadableByUsers')->willReturn(['teamlead']);

		$uids = $this->makeResolver()->resolve(
			[
				['kind' => 'users', 'users' => ['teamlead']],
				['watchers' => true],
			],
			new RecipientSource([], $this->object, [], [])
		);

		$this->assertSame(['teamlead'], $uids);
	}//end testAWatcherWhoIsAlsoTheAssigneeIsToldOnce()

	/**
	 * A watcher who lost read receives nothing, and is dropped.
	 *
	 * @return void
	 */
	public function testAWatcherWhoLostReadIsSkippedAndDropped(): void {
		$this->watchers->method('watcherUids')->willReturn(['teamlead', 'moved-on']);
		$this->permissions->method('getReadableByUsers')->willReturn(['teamlead']);

		$this->watchers->expects($this->once())
			->method('dropWatchers')
			->with('uuid-case-1', ['moved-on']);

		$uids = $this->makeResolver()->resolve([['watchers' => true]], new RecipientSource([], $this->object, [], []));

		$this->assertSame(['teamlead'], $uids);
	}//end testAWatcherWhoLostReadIsSkippedAndDropped()

	/**
	 * An empty readable-user list means "open read rule", not "nobody may
	 * read", so no watcher is dropped and every one is kept.
	 *
	 * @return void
	 */
	public function testAnOpenReadRuleDropsNobody(): void {
		$this->watchers->method('watcherUids')->willReturn(['teamlead', 'clerk']);
		$this->permissions->method('getReadableByUsers')->willReturn([]);

		$this->watchers->expects($this->never())->method('dropWatchers');

		$uids = $this->makeResolver()->resolve([['watchers' => true]], new RecipientSource([], $this->object, [], []));

		$this->assertEqualsCanonicalizing(['teamlead', 'clerk'], $uids);
	}//end testAnOpenReadRuleDropsNobody()

	/**
	 * An object nobody follows addresses nobody.
	 *
	 * @return void
	 */
	public function testAnUnwatchedObjectAddressesNobody(): void {
		$this->watchers->method('watcherUids')->willReturn([]);

		$uids = $this->makeResolver()->resolve([['watchers' => true]], new RecipientSource([], $this->object, [], []));

		$this->assertSame([], $uids);
	}//end testAnUnwatchedObjectAddressesNobody()

	/**
	 * Without an object there is no audience to resolve, and the block is a
	 * no-op rather than a broadcast.
	 *
	 * @return void
	 */
	public function testNoObjectMeansNoRecipients(): void {
		$this->watchers->method('watcherUids')->willReturn(['teamlead']);

		$uids = $this->makeResolver()->resolve([['watchers' => true]], new RecipientSource([], null, [], []));

		$this->assertSame([], $uids);
	}//end testNoObjectMeansNoRecipients()

	/**
	 * A failing watcher lookup tells nobody rather than everybody.
	 *
	 * @return void
	 */
	public function testAFailingLookupFailsClosed(): void {
		$this->watchers->method('watcherUids')->willThrowException(new \RuntimeException('db down'));

		$uids = $this->makeResolver()->resolve([['watchers' => true]], new RecipientSource([], $this->object, [], []));

		$this->assertSame([], $uids);
	}//end testAFailingLookupFailsClosed()
}//end class
