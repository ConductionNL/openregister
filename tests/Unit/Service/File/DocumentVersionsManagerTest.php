<?php

/**
 * DocumentVersions with the versions app present: which versions a document move carries along.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\DocumentStore;
use OCA\OpenRegister\Service\File\DocumentVersions;
use OCP\App\IAppManager;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Storage\IStorage;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * DocumentVersionsTest covers the versions app being off; this covers it on,
 * with a version manager that answers, refuses or is missing.
 */
#[CoversClass(\OCA\OpenRegister\Service\File\DocumentVersions::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class DocumentVersionsManagerTest extends TestCase {

	protected function setUp(): void {
		// The versions app is optional and not loaded in unit runs; its manager is resolved by name.
		if (interface_exists(DocumentVersions::MANAGER) === false) {
			eval('namespace OCA\Files_Versions\Versions; interface IVersionManager { public function getBackendForStorage($storage); public function getVersionsForFile($user, $file); public function read($version); }');
		}
	}//end setUp()

	private function versions(mixed $manager, bool $installed = true, bool $account = true, bool $containerThrows = false): DocumentVersions {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->with('files_versions')->willReturn($installed);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->with(DocumentStore::ACCOUNT)->willReturn($account === true ? $this->createMock(IUser::class) : null);
		$container = $this->createMock(ContainerInterface::class);
		if ($containerThrows === true) {
			$container->method('get')->willThrowException(new RuntimeException('not registered'));
		} else {
			$container->method('get')->with(DocumentVersions::MANAGER)->willReturn($manager);
		}

		return new DocumentVersions(appManager: $apps, userManager: $users, container: $container);
	}//end versions()

	private static function version(int $timestamp): object {
		return new class($timestamp) {
			public function __construct(private int $timestamp) {
			}

			public function getTimestamp(): int {
				return $this->timestamp;
			}
		};
	}//end version()

	/** A manager whose backend lookup throws when $backend is false. */
	private static function manager(array $versions = [], bool $backend = true, mixed $stream = null, ?\Throwable $readFails = null): object {
		return new class($versions, $backend, $stream, $readFails) {
			public ?object $askedFor = null;

			public function __construct(private array $versions, private bool $backend, private mixed $stream, private ?\Throwable $readFails) {
			}

			public function getBackendForStorage(IStorage $storage): object {
				if ($this->backend === false) {
					throw new \OCP\Files\NotFoundException('no backend');
				}

				return new \stdClass();
			}

			public function getVersionsForFile(IUser $user, File $file): array {
				return $this->versions;
			}

			public function read(object $version): mixed {
				$this->askedFor = $version;
				if ($this->readFails !== null) {
					throw $this->readFails;
				}

				return $this->stream;
			}
		};
	}//end manager()

	private function folder(): Folder {
		$folder = $this->createMock(Folder::class);
		$folder->method('getStorage')->willReturn($this->createMock(IStorage::class));

		return $folder;
	}//end folder()

	public function testAStorageWithAVersionsBackendKeepsVersions(): void {
		$this->assertTrue($this->versions(self::manager())->keepsVersions($this->folder()));
	}//end testAStorageWithAVersionsBackendKeepsVersions()

	public function testAStorageWithoutABackendKeepsNone(): void {
		$this->assertFalse($this->versions(self::manager(backend: false))->keepsVersions($this->folder()));
	}//end testAStorageWithoutABackendKeepsNone()

	public function testAManagerThatCannotTellKeepsNone(): void {
		$this->assertFalse($this->versions(new \stdClass())->keepsVersions($this->folder()));
	}//end testAManagerThatCannotTellKeepsNone()

	public function testAManagerThatIsNoObjectOrCannotBeReachedIsNoManager(): void {
		$this->assertFalse($this->versions('not an object')->keepsVersions($this->folder()));
		$this->assertFalse($this->versions(null, containerThrows: true)->keepsVersions($this->folder()));
		$this->assertFalse($this->versions(self::manager(), installed: false)->keepsVersions($this->folder()));
	}//end testAManagerThatIsNoObjectOrCannotBeReachedIsNoManager()

	public function testEarlierVersionsComeOldestFirstWithoutTheCurrentBytes(): void {
		$file = $this->createMock(File::class);
		$file->method('getMTime')->willReturn(300);
		$manager = self::manager(versions: [self::version(200), self::version(300), 'not a version', self::version(100)]);

		$out = $this->versions($manager)->versionsOf($file);

		$this->assertSame([100, 200], array_map(static fn (object $v): int => $v->getTimestamp(), $out));
	}//end testEarlierVersionsComeOldestFirstWithoutTheCurrentBytes()

	public function testWithoutTheOpenregisterAccountThereAreNoVersions(): void {
		$file = $this->createMock(File::class);
		$file->expects($this->never())->method('getMTime');

		$this->assertSame([], $this->versions(self::manager(versions: [self::version(1)]), account: false)->versionsOf($file));
	}//end testWithoutTheOpenregisterAccountThereAreNoVersions()

	public function testAReadableVersionGivesItsStream(): void {
		$stream = fopen('php://memory', 'r+');
		$manager = self::manager(stream: $stream);
		$version = self::version(1);

		$this->assertSame($stream, $this->versions($manager)->read($version));
		$this->assertSame($version, $manager->askedFor);
		fclose($stream);
	}//end testAReadableVersionGivesItsStream()

	public function testAVersionTheManagerCannotReadNamesWhenAndWhy(): void {
		$cause = new RuntimeException('blob gone');
		$manager = self::manager(readFails: $cause);

		try {
			$this->versions($manager)->read(self::version(86400));
			$this->fail('expected the read to be refused');
		} catch (RuntimeException $refused) {
			$this->assertSame(
				'An earlier version cannot be read (saved 1970-01-02T00:00:00+00:00): its stored copy is missing or unreadable (blob gone).',
				$refused->getMessage()
			);
			$this->assertSame($cause, $refused->getPrevious());
		}
	}//end testAVersionTheManagerCannotReadNamesWhenAndWhy()

	public function testAReadThatGivesNoStreamIsRefusedWithoutACause(): void {
		try {
			$this->versions(self::manager(stream: false))->read(new \stdClass());
			$this->fail('expected the read to be refused');
		} catch (RuntimeException $refused) {
			$this->assertSame('An earlier version cannot be read.', $refused->getMessage(), 'no timestamp to name, nothing thrown');
			$this->assertNull($refused->getPrevious());
		}
	}//end testAReadThatGivesNoStreamIsRefusedWithoutACause()
}//end class
