<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCP\IGroupManager;
use OCA\OpenRegister\Service\File\FileSession;
use OCA\OpenRegister\Service\File\FileVersionsPlatform;
use OCA\OpenRegister\Service\File\FileVersioningHandler;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\App\IAppManager;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class FileVersioningHandlerTest extends TestCase {
	private FileVersioningHandler $handler;
	private IRootFolder&MockObject $rootFolder;
	private IAppManager&MockObject $appManager;
	private IUserSession&MockObject $userSession;
	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();

		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->appManager = $this->createMock(IAppManager::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->handler = new FileVersioningHandler(
			new FileVersionsPlatform($this->rootFolder, $this->appManager, $this->createMock(ContainerInterface::class)),
			new FileSession($this->userSession, $this->createMock(IGroupManager::class), $this->logger)
		);
	}

	/**
	 * Test listing versions when files_versions is disabled.
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}

	public function testWithoutTheVersionsAppsManagerOnlyTheCurrentEntryIsListed(): void {
		// files_versions enabled, but its IVersionManager is not loadable: the
		// container is never asked, and the listing is the current file alone.
		FunctionShadow::override('interface_exists', static fn (array $args, callable $real): bool => false);
		FunctionShadow::override(
			'class_exists',
			static fn (array $args, callable $real): bool => $args[0] !== 'OCA\\Files_Versions\\Versions\\IVersionManager' && $real(...$args) === true
		);
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$handler = new FileVersioningHandler(
			new FileVersionsPlatform($this->rootFolder, $this->appManager, $container),
			new FileSession($this->userSession, $this->createMock(IGroupManager::class), $this->logger)
		);

		$file = $this->createMock(File::class);
		$file->method('getMTime')->willReturn(1765000000);
		$result = $handler->listVersions($file);

		$this->assertArrayNotHasKey('warning', $result);
		$this->assertCount(1, $result['versions']);
		$this->assertTrue($result['versions'][0]['isCurrent']);
	}

	public function testListVersionsDisabled(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(false);

		$file = $this->createMock(File::class);
		$result = $this->handler->listVersions($file);

		$this->assertEmpty($result['versions']);
		$this->assertArrayHasKey('warning', $result);
		$this->assertStringContainsString('not enabled', $result['warning']);
	}

	/**
	 * Test listing versions returns current version when enabled.
	 */
	public function testListVersionsEnabled(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(true);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('test-user');
		$this->userSession->method('getUser')->willReturn($user);

		$file = $this->createMock(File::class);
		$file->method('getMTime')->willReturn(time());
		$file->method('getSize')->willReturn(1024);

		$result = $this->handler->listVersions($file);

		$this->assertNotEmpty($result['versions']);
		$this->assertTrue($result['versions'][0]['isCurrent']);
	}

	/**
	 * Test restore version throws when versioning disabled.
	 */
	public function testRestoreVersionDisabled(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(false);

		$file = $this->createMock(File::class);

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('not enabled');

		$this->handler->restoreVersion($file, 'v-12345');
	}

	/**
	 * Test isVersioningEnabled.
	 */
	public function testIsVersioningEnabled(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$this->assertTrue($this->handler->isVersioningEnabled());
	}

	/**
	 * Test isVersioningEnabled returns false.
	 */
	public function testIsVersioningNotEnabled(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(false);
		$this->assertFalse($this->handler->isVersioningEnabled());
	}

	/**
	 * Test restoreVersion rejects malformed version IDs.
	 *
	 * Covers tasks.md Phase 4: "Write unit test for version restore" — at the
	 * version-id-parse level. Real Files_Versions integration is exercised via
	 * graceful-degradation paths (testRestoreVersionDisabled).
	 */
	public function testRestoreVersionRejectsMalformedId(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$file = $this->createMock(File::class);

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('Invalid version ID format');

		// Anything that doesn't yield a positive integer after stripping 'v-'.
		$this->handler->restoreVersion($file, 'not-a-version');
	}
}
