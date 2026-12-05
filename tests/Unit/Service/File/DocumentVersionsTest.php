<?php

/**
 * Earlier versions through the optional versions app.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/register-document-store/specs/file-actions/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\DocumentVersions;
use OCP\App\IAppManager;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Without the versions app every answer is "none", and nothing reaches the container.
 */
#[CoversClass(DocumentVersions::class)]
class DocumentVersionsTest extends TestCase {

	private function versions(bool $installed): DocumentVersions {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->with('files_versions')->willReturn($installed);
		$container = $this->createMock(ContainerInterface::class);
		if ($installed === false || interface_exists(DocumentVersions::MANAGER) === false) {
			$container->expects($this->never())->method('get');
		}

		return new DocumentVersions(appManager: $apps, userManager: $this->createMock(IUserManager::class), container: $container);
	}//end versions()

	public function testWithoutTheVersionsAppNothingIsKept(): void {
		$versions = $this->versions(installed: false);

		$this->assertFalse($versions->keepsVersions(folder: $this->createMock(Folder::class)));
		$this->assertSame([], $versions->versionsOf(file: $this->createMock(File::class)));
	}//end testWithoutTheVersionsAppNothingIsKept()

	public function testAVersionThatCannotBeReadThrows(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('An earlier version cannot be read.');

		$this->versions(installed: false)->read(version: new \stdClass());
	}//end testAVersionThatCannotBeReadThrows()

	public function testAnUnreadableVersionNamesWhenItWasSaved(): void {
		$version = new class {
			public function getTimestamp(): int {
				return 1710000000;
			}
		};

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('An earlier version cannot be read (saved 2024-03-09T16:00:00+00:00).');

		$this->versions(installed: false)->read(version: $version);
	}//end testAnUnreadableVersionNamesWhenItWasSaved()

	public function testTheCurrentBytesAreNotAnEarlierVersion(): void {
		if (interface_exists(DocumentVersions::MANAGER) === false) {
			$this->markTestSkipped('The versions app is not loaded in this test run.');
		}

		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->with('files_versions')->willReturn(true);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($this->createMock(IUser::class));
		$file = $this->createMock(File::class);
		$file->method('getMTime')->willReturn(1720000000);
		$manager = $this->createMock(DocumentVersions::MANAGER);
		$manager->method('getVersionsForFile')->willReturn([self::at(time: 1720000000), self::at(time: 1710000000), self::at(time: 1700000000)]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(DocumentVersions::MANAGER)->willReturn($manager);

		$versions = (new DocumentVersions(appManager: $apps, userManager: $users, container: $container))->versionsOf(file: $file);

		$this->assertSame([1700000000, 1710000000], array_map(fn (object $version): int => $version->getTimestamp(), $versions));
	}//end testTheCurrentBytesAreNotAnEarlierVersion()

	private static function at(int $time): object {
		return new class($time) {
			public function __construct(private int $time) {
			}

			public function getTimestamp(): int {
				return $this->time;
			}
		};
	}//end at()
}//end class
