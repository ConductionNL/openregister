<?php

/**
 * HexIconService when the app path, the fallback glyph or the appdata cache fails.
 *
 * Every glyph here is unreadable as SVG, so the answer is the raw glyph bytes
 * whether Imagick is installed (compositing fails and falls back) or not (no
 * compositing at all): the tests pin the resolution and cache paths, not the
 * rendering, and run the same on every PHP build.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\WebPush
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/web-push-delivery/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\WebPush;

use OCA\OpenRegister\Notifications\Service\WebPush\HexIconService;
use OCP\App\AppPathNotFoundException;
use OCP\App\IAppManager;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Notifications\Service\WebPush\HexIconService::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\WebPush\IconCacheEntry::class)]
final class HexIconFallbacksTest extends TestCase {

	private const GLYPH = 'not an svg';

	private const ONE_PIXEL = ['body' => '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>', 'mime' => 'image/svg+xml'];

	/**
	 * Resolves app paths.
	 *
	 * @var IAppManager&MockObject
	 */
	private IAppManager&MockObject $appManager;

	/**
	 * The appdata holding the icon cache folder.
	 *
	 * @var IAppData&MockObject
	 */
	private IAppData&MockObject $appData;

	/**
	 * The service's logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Debug lines the service logged.
	 *
	 * @var list<string>
	 */
	private array $debug = [];

	/**
	 * Temporary app root holding img/app.svg files.
	 *
	 * @var string
	 */
	private string $root;

	protected function setUp(): void {
		parent::setUp();
		$this->appManager = $this->createMock(IAppManager::class);
		$this->appData    = $this->createMock(IAppData::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
		$this->logger->method('debug')->willReturnCallback(function (string $message): void {
			$this->debug[] = $message;
		});
		$this->root = sys_get_temp_dir() . '/hexfallback-' . bin2hex(random_bytes(4));
		mkdir($this->root . '/openregister/img', 0777, true);
		file_put_contents($this->root . '/openregister/img/app.svg', self::GLYPH);
	}

	protected function tearDown(): void {
		unlink($this->root . '/openregister/img/app.svg');
		rmdir($this->root . '/openregister/img');
		rmdir($this->root . '/openregister');
		rmdir($this->root);
		parent::tearDown();
	}

	public function testAnAppWhosePathCannotBeResolvedGetsOpenRegistersGlyph(): void {
		$this->appData->method('getFolder')->willReturn($this->emptyFolder());
		$this->appManager->method('getAppPath')->willReturnCallback(function (string $app): string {
			if ($app !== 'openregister') {
				throw new AppPathNotFoundException($app);
			}

			return $this->root . '/openregister';
		});

		$this->assertSame(['body' => self::GLYPH, 'mime' => 'image/svg+xml'], $this->service()->getIcon('myapp'));
	}

	public function testAnAppWithoutAGlyphGetsOpenRegistersGlyph(): void {
		$this->appData->method('getFolder')->willReturn($this->emptyFolder());
		$this->appManager->method('getAppPath')->willReturnCallback(function (string $app): string {
			if ($app === 'openregister') {
				return $this->root . '/openregister';
			}

			return $this->root . '/no-such-app';
		});

		$this->assertSame(['body' => self::GLYPH, 'mime' => 'image/svg+xml'], $this->service()->getIcon('myapp'));
	}

	public function testWithoutOpenRegistersGlyphEitherTheMissFallbackIsLoggedAndOnePixelServed(): void {
		$this->appData->method('getFolder')->willReturn($this->emptyFolder());
		$this->appManager->method('getAppPath')->willThrowException(new AppPathNotFoundException('gone'));

		$this->assertSame(self::ONE_PIXEL, $this->service()->getIcon('myapp'));
		$this->assertContains('[HexIconService] openregister app.svg fallback missing: gone', $this->debug);
	}

	public function testAnUnreadableCacheEntryIsLoggedAndTheIconResolvedAgain(): void {
		$folder = $this->createMock(ISimpleFolder::class);
		$folder->method('fileExists')->willReturn(true);
		$folder->method('getFile')->willThrowException(new RuntimeException('locked'));
		$this->appData->method('getFolder')->willReturn($folder);
		$this->appManager->method('getAppPath')->willReturn($this->root . '/openregister');

		$this->assertSame(['body' => self::GLYPH, 'mime' => 'image/svg+xml'], $this->service()->getIcon('openregister'));
		$this->assertContains('[HexIconService] cache read failed: locked', $this->debug);
	}

	public function testAMissingCacheFolderIsCreated(): void {
		$this->appData->method('getFolder')->willThrowException(new NotFoundException('no folder'));
		$this->appData->expects($this->once())->method('newFolder')->with('webpush-icons')->willReturn($this->emptyFolder());
		$this->appManager->method('getAppPath')->willReturn($this->root . '/openregister');

		$this->assertSame(['body' => self::GLYPH, 'mime' => 'image/svg+xml'], $this->service()->getBadge('openregister'));
	}

	public function testWithoutAnyCacheFolderTheIconIsStillServed(): void {
		$this->appData->method('getFolder')->willThrowException(new NotFoundException('no folder'));
		$this->appData->method('newFolder')->willThrowException(new RuntimeException('read-only'));
		$this->appManager->method('getAppPath')->willReturn($this->root . '/openregister');

		$this->assertSame(['body' => self::GLYPH, 'mime' => 'image/svg+xml'], $this->service()->getIcon('openregister'));
		$this->assertContains('[HexIconService] appdata cache folder unavailable: read-only', $this->debug);
	}

	private function emptyFolder(): ISimpleFolder&MockObject {
		$folder = $this->createMock(ISimpleFolder::class);
		$folder->method('fileExists')->willReturn(false);

		return $folder;
	}

	private function service(): HexIconService {
		return new HexIconService($this->appManager, $this->appData, $this->logger);
	}
}
