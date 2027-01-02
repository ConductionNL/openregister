<?php

/**
 * Unit tests for the per-request memo of the caller's follows.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Interaction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Interaction;

use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Notifications\Db\WatcherMapper;
use OCA\OpenRegister\Service\Interaction\CallerFollowMemo;
use OCA\OpenRegister\Service\Interaction\WatcherAccessGuard;
use OCA\OpenRegister\Service\Interaction\WatcherCaller;
use OCA\OpenRegister\Service\Interaction\WatcherStore;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The second read costs no query; a write or a failure does not leave a wrong answer behind.
 */
class CallerFollowMemoTest extends TestCase {

	/**
	 * The watcher rows, mocked.
	 *
	 * @var WatcherMapper
	 */
	private WatcherMapper $mapper;

	/**
	 * The logger, mocked.
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * Build the shared mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mapper = $this->createMock(WatcherMapper::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A memo for the given caller.
	 *
	 * @param string|null $uid The calling uid, or null for anonymous.
	 *
	 * @return CallerFollowMemo
	 */
	private function memo(?string $uid): CallerFollowMemo {
		$session = $this->createMock(IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}

		$store  = new WatcherStore($this->mapper, $this->createMock(SchemaMapper::class), $this->logger);
		$access = new WatcherAccessGuard(
			$store,
			new WatcherCaller($session, $this->createMock(IGroupManager::class)),
			$this->createMock(PermissionCheckInterface::class),
			$this->createMock(ObjectAccessInterface::class)
		);

		return new CallerFollowMemo($store, $access);
	}//end memo()

	/**
	 * The store is asked once however often the map is read.
	 *
	 * @return void
	 */
	public function testTheStoreIsReadOncePerRequest(): void {
		$this->mapper->expects($this->once())->method('notifyMapForUser')->with('alice')->willReturn(['u1' => true]);
		$memo = $this->memo('alice');

		$this->assertSame(['u1' => true], $memo->all());
		$this->assertSame(['u1' => true], $memo->all());
	}//end testTheStoreIsReadOncePerRequest()

	/**
	 * Forgetting makes the next read see a follow written in between.
	 *
	 * @return void
	 */
	public function testForgetRereadsTheStore(): void {
		$this->mapper->expects($this->exactly(2))->method('notifyMapForUser')
			->willReturnOnConsecutiveCalls(['u1' => true], ['u1' => true, 'u2' => false]);
		$memo = $this->memo('alice');

		$this->assertSame(['u1' => true], $memo->all());
		$memo->forget();
		$this->assertSame(['u1' => true, 'u2' => false], $memo->all());
	}//end testForgetRereadsTheStore()

	/**
	 * An anonymous caller follows nothing and costs no query.
	 *
	 * @return void
	 */
	public function testAnonymousFollowsNothingWithoutAQuery(): void {
		$this->mapper->expects($this->never())->method('notifyMapForUser');

		$this->assertSame([], $this->memo(null)->all());
	}//end testAnonymousFollowsNothingWithoutAQuery()

	/**
	 * A failing store is logged and answers no follows.
	 *
	 * @return void
	 */
	public function testAFailingStoreIsLoggedAndAnswersNone(): void {
		$this->mapper->method('notifyMapForUser')->willThrowException(new \RuntimeException('db down'));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains('follow lookup failed for "alice"'));

		$this->assertSame([], $this->memo('alice')->all());
	}//end testAFailingStoreIsLoggedAndAnswersNone()
}//end class
