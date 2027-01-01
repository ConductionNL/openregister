<?php

/**
 * Unit tests for PhotoAlbumReader — the NC Photos side of PhotoLinkService.
 *
 * The Photos AlbumMapper is resolved from the container by its class name, so
 * the container hands out a fake whose methods answer from a map. Each test
 * decides one branch: Photos off, the mapper unresolvable, album info read in
 * full, an album owned by someone else, a failing photo count, the picker with
 * and without a needle, an unreadable album skipped, and album creation.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Service\AlbumLinkRun;
use OCA\OpenRegister\Service\LinkServiceRuntime;
use OCA\OpenRegister\Service\PhotoAlbumReader;
use OCP\App\IAppManager;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

require_once __DIR__ . '/PhotoLinkServiceAlbumTest.php';

final class PhotoAlbumReaderTest extends TestCase {

	/** @var bool Whether the Photos app answers as enabled. */
	private bool $photosEnabled = true;

	/** @var string|null The signed-in user, or null for none. */
	private ?string $uid = 'alice';

	/** @var mixed The album mapper the container hands out, or a Throwable to throw. */
	private mixed $albumMapper = null;

	/** @var string[] */
	private array $logs = [];

	private function reader(): PhotoAlbumReader {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(function (string $id) {
			$this->assertSame('OCA\\Photos\\Album\\AlbumMapper', $id);
			if ($this->albumMapper instanceof Throwable) {
				throw $this->albumMapper;
			}
			return $this->albumMapper;
		});
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturnCallback(static fn (string $route) => '/r/' . $route . '/');

		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForUser')->willReturnCallback(fn (string $app) => $app === 'photos' && $this->photosEnabled);
		$session = $this->createMock(IUserSession::class);
		if ($this->uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($this->uid);
			$session->method('getUser')->willReturn($user);
		}
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['debug', 'warning'] as $level) {
			$logger->method($level)->willReturnCallback(function (string $message) use ($level): void {
				$this->logs[] = $level . ': ' . $message;
			});
		}

		return new PhotoAlbumReader($container, $urls, new LinkServiceRuntime($apps, $session, $logger));
	}

	private function fake(array $answers): PhotoLinkServiceAlbumTestFake {
		return new PhotoLinkServiceAlbumTestFake($answers);
	}

	private function album(int $id, string $title, string $owner = 'alice', int $lastAdded = 0): PhotoLinkServiceAlbumTestFake {
		return $this->fake(['getId' => $id, 'getTitle' => $title, 'getUserId' => $owner, 'getLastAddedPhoto' => $lastAdded]);
	}

	private function mapper(array $albums, mixed $files = []): PhotoLinkServiceAlbumTestFake {
		return $this->fake([
			'get' => fn (int $id) => $albums[$id] ?? throw new RuntimeException('album ' . $id . ' not found'),
			'getForAlbumIdAndUserWithFiles' => function (int $id, string $uid, array $x) use ($files) {
				if ($files instanceof Throwable) {
					throw $files;
				}
				return $files;
			},
			'getForUser' => fn (string $uid) => array_values($albums),
			'create' => fn (string $uid, string $name) => $this->fake(['getId' => 77]),
		]);
	}

	public function testAvailabilityFollowsThePhotosApp(): void {
		$this->assertTrue($this->reader()->isAvailable());
		$this->photosEnabled = false;
		$this->assertFalse($this->reader()->isAvailable());
	}

	public function testAlbumInfoReadsNameDeepLinkCountAndLastEdited(): void {
		$this->albumMapper = $this->mapper([5 => $this->album(5, 'Summer trip', 'alice', 1700000000)], ['a', 'b', 'c']);

		$info = $this->reader()->albumInfo(new AlbumLinkRun(uid: 'alice', albumId: 5));

		$this->assertSame('Summer trip', $info['name']);
		$this->assertSame('/r/photos.page.index/albums/Summer%20trip', $info['coverPhotoUrl']);
		$this->assertSame(3, $info['photoCount']);
		$this->assertSame(1700000000, $info['lastEdited']->getTimestamp());
	}

	public function testAlbumInfoIsNullForAnotherOwnersAlbumWhenAnOwnerIsRequired(): void {
		$this->albumMapper = $this->mapper([5 => $this->album(5, 'Bob only', 'bob')]);
		$run = new AlbumLinkRun(uid: 'alice', albumId: 5);

		$this->assertNull($this->reader()->albumInfo($run, 'alice'));
		$this->assertSame('Bob only', $this->reader()->albumInfo($run)['name']);
	}

	public function testAlbumInfoIsNullForAMissingAlbumOrWithoutPhotos(): void {
		$this->albumMapper = $this->mapper([]);
		$this->assertNull($this->reader()->albumInfo(new AlbumLinkRun(uid: 'alice', albumId: 9)));
		$this->assertContains('debug: PhotoLinkService::fetchAlbumInfo get failed: album 9 not found', $this->logs);

		$this->photosEnabled = false;
		$this->assertNull($this->reader()->albumInfo(new AlbumLinkRun(uid: 'alice', albumId: 9)));
	}

	public function testAFailingPhotoCountLeavesTheCountUnknown(): void {
		$this->albumMapper = $this->mapper([5 => $this->album(5, 'A')], new RuntimeException('boom'));

		$info = $this->reader()->albumInfo(new AlbumLinkRun(uid: 'alice', albumId: 5));

		$this->assertNull($info['photoCount']);
		$this->assertNull($info['lastEdited']);
		$this->assertContains('debug: PhotoLinkService::countPhotos failed: boom', $this->logs);
	}

	public function testPickerListsTheUsersAlbumsFilteredByACaseInsensitiveNeedle(): void {
		$this->albumMapper = $this->mapper([1 => $this->album(1, 'Holiday 2025'), 2 => $this->album(2, 'Work')]);

		$all = $this->reader()->pickerAlbums(null);
		$this->assertSame([1, 2], array_column($all, 'id'));
		$this->assertSame('/r/photos.page.index/albums/Work', $all[1]['url']);
		$this->assertNull($all[1]['photoCount']);

		$this->assertSame(['Holiday 2025'], array_column($this->reader()->pickerAlbums('HOLI'), 'name'));
		$this->assertCount(2, $this->reader()->pickerAlbums(''));
	}

	public function testPickerSkipsAnUnreadableAlbum(): void {
		$broken = $this->fake(['getTitle' => new RuntimeException('gone'), 'getId' => 3]);
		$this->albumMapper = $this->mapper([1 => $this->album(1, 'Fine'), 3 => $broken]);

		$this->assertSame(['Fine'], array_column($this->reader()->pickerAlbums(null), 'name'));
	}

	public function testPickerIsEmptyWithoutAUserPhotosOrAWorkingMapper(): void {
		$this->albumMapper = $this->fake(['getForUser' => new RuntimeException('db down')]);
		$this->assertSame([], $this->reader()->pickerAlbums(null));
		$this->assertContains('warning: PhotoLinkService::getAvailableAlbums failed: db down', $this->logs);

		$this->albumMapper = new RuntimeException('no class');
		$this->assertSame([], $this->reader()->pickerAlbums(null));

		$this->albumMapper = $this->mapper([1 => $this->album(1, 'A')]);
		$this->uid = null;
		$this->assertSame([], $this->reader()->pickerAlbums(null));
	}

	public function testCreateAlbumReturnsTheNewIdOrRefuses(): void {
		$this->albumMapper = $this->mapper([]);
		$this->assertSame(77, $this->reader()->createAlbum('alice', 'New'));

		$this->albumMapper = $this->fake(['create' => new RuntimeException('disk full')]);
		try {
			$this->reader()->createAlbum('alice', 'New');
			$this->fail('expected a 500');
		} catch (Exception $e) {
			$this->assertSame(500, $e->getCode());
		}

		$this->photosEnabled = false;
		$this->expectExceptionCode(503);
		$this->reader()->createAlbum('alice', 'New');
	}
}
