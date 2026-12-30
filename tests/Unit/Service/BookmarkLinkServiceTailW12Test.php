<?php

/**
 * Unit tests for {@see \OCA\OpenRegister\Service\BookmarkLinkService} when
 * the Bookmarks app is enabled but its classes cannot be loaded: the picker
 * and tag lookups answer empty without asking the container.
 *
 * Runs in its own process so the Bookmarks doubles other tests load are absent.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/integration-bookmarks/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\BookmarkLinkMapper;
use OCA\OpenRegister\Service\BookmarkLinkService;
use OCA\OpenRegister\Service\BookmarkPeerMappers;
use OCA\OpenRegister\Service\BookmarkRows;
use OCA\OpenRegister\Service\LinkServiceRuntime;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\BookmarkLinkService::class)]
#[UsesClass(\OCA\OpenRegister\Service\BookmarkPeerMappers::class)]
#[UsesClass(\OCA\OpenRegister\Service\BookmarkRows::class)]
#[UsesClass(\OCA\OpenRegister\Service\LinkServiceRuntime::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class BookmarkLinkServiceTailW12Test extends TestCase {

	/**
	 * A service with Bookmarks enabled, a signed-in user and a container that must not be asked.
	 *
	 * @return BookmarkLinkService The service.
	 */
	private function service(): BookmarkLinkService {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForUser')->with('bookmarks')->willReturn(true);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		return new BookmarkLinkService(
			$this->createMock(BookmarkLinkMapper::class),
			new LinkServiceRuntime($appManager, $session, $this->createMock(LoggerInterface::class)),
			$container
		);
	}//end service()

	public function testThePickerIsEmptyWithoutTheBookmarkMapperClass(): void {
		$this->assertFalse(class_exists('\OCA\Bookmarks\Db\BookmarkMapper'));

		$this->assertSame([], $this->service()->getAvailableBookmarks(search: 'x', tags: ['a']));
	}//end testThePickerIsEmptyWithoutTheBookmarkMapperClass()

	public function testTagsAreEmptyWithoutTheTagMapperClass(): void {
		$this->assertFalse(class_exists('\OCA\Bookmarks\Db\TagMapper'));

		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$runtime = new LinkServiceRuntime(
			$this->createMock(IAppManager::class),
			$this->createMock(IUserSession::class),
			$this->createMock(LoggerInterface::class)
		);
		$rows    = new BookmarkRows(new BookmarkPeerMappers($container, $runtime));

		$lookup = new ReflectionMethod(BookmarkRows::class, 'lookupTags');
		$this->assertSame([], $lookup->invoke($rows, 7));
	}//end testTagsAreEmptyWithoutTheTagMapperClass()
}//end class
