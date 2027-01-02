<?php

/**
 * Tests for the discovery of the register descriptors an app ships.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ShippedDescriptorFiles;
use OCA\OpenRegister\Service\ShippedRegister;
use OCP\App\AppPathNotFoundException;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Descriptors are found by shape in an app's lib/Settings and attributed to the app that declares them.
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */
#[CoversClass(ShippedDescriptorFiles::class)]
#[UsesClass(ShippedRegister::class)]
final class ShippedDescriptorFilesTest extends TestCase {

	/**
	 * The fake app directory of the current test.
	 *
	 * @var string
	 */
	private string $appDir;

	/**
	 * Make an empty app directory.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appDir = sys_get_temp_dir() . '/or-shipped-descriptors-' . bin2hex(random_bytes(6));
		mkdir($this->appDir . '/lib/Settings', 0777, true);
	}//end setUp()

	/**
	 * Remove the app directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$files = glob($this->appDir . '/lib/Settings/*');
		if ($files === false) {
			$files = [];
		}

		foreach ($files as $file) {
			unlink($file);
		}

		rmdir($this->appDir . '/lib/Settings');
		rmdir($this->appDir . '/lib');
		rmdir($this->appDir);
	}//end tearDown()

	/**
	 * Write a file into the app's descriptor directory.
	 *
	 * @param string $name    The file name.
	 * @param mixed  $content An array is written as JSON, a string as is.
	 *
	 * @return void
	 */
	private function ship(string $name, mixed $content): void {
		if (is_array($content) === true) {
			$content = json_encode($content);
		}

		file_put_contents($this->appDir . '/lib/Settings/' . $name, $content);
	}//end ship()

	/**
	 * The discovery over an app manager that knows only the app `myapp`.
	 *
	 * @param LoggerInterface|null $logger The logger, a silent one when null.
	 *
	 * @return ShippedDescriptorFiles The discovery.
	 */
	private function files(?LoggerInterface $logger=null): ShippedDescriptorFiles {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppPath')->willReturnCallback(
			function (string $appId): string {
				if ($appId !== 'myapp') {
					throw new AppPathNotFoundException($appId);
				}

				return $this->appDir;
			}
		);

		return new ShippedDescriptorFiles(appManager: $apps, logger: ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end files()

	/**
	 * A descriptor is recognised by carrying components.registers, whatever its file name.
	 *
	 * @return void
	 */
	public function testDescriptorsAreFoundByShapeNotByName(): void {
		$this->ship('credential-providers.json', ['components' => ['registers' => ['creds' => ['title' => 'C']]]]);
		$this->ship('plain_register.json', ['components' => ['schemas' => ['a' => []]]]);
		$this->ship('empty.json', ['components' => ['registers' => []]]);
		$this->ship('notes.txt', 'not json and not *.json either');

		$found = $this->files()->descriptorsFor(appId: 'myapp');

		self::assertCount(1, $found);
		self::assertSame('credential-providers.json', $found[0]['file']);
		self::assertSame(['creds' => ['title' => 'C']], $found[0]['registers']);
		self::assertSame('myapp', $found[0]['owner']);
	}//end testDescriptorsAreFoundByShapeNotByName()

	/**
	 * A descriptor is attributed to the app it declares; a blank declaration falls back to the app it was found in.
	 *
	 * @return void
	 */
	public function testTheOwnerIsTheDeclaredAppOrElseTheScannedOne(): void {
		$this->ship('a.json', ['x-openregister' => ['app' => 'otherapp'], 'components' => ['registers' => ['r1' => []]]]);
		$this->ship('b.json', ['x-openregister' => ['app' => ''], 'components' => ['registers' => ['r2' => []]]]);

		$owners = [];
		foreach ($this->files()->descriptorsFor(appId: 'myapp') as $descriptor) {
			$owners[$descriptor['file']] = $descriptor['owner'];
		}

		self::assertSame(['a.json' => 'otherapp', 'b.json' => 'myapp'], $owners);
	}//end testTheOwnerIsTheDeclaredAppOrElseTheScannedOne()

	/**
	 * A file that is not JSON is skipped and logged at debug level.
	 *
	 * @return void
	 */
	public function testAFileThatIsNotJsonIsSkippedAndLogged(): void {
		$this->ship('broken.json', '{not json');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with($this->stringContains('not JSON, skipped: '));

		self::assertSame([], $this->files(logger: $logger)->descriptorsFor(appId: 'myapp'));
	}//end testAFileThatIsNotJsonIsSkippedAndLogged()

	/**
	 * An app that is not installed, or has no descriptor directory, ships nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownAppOrMissingDirectoryShipsNothing(): void {
		self::assertSame([], $this->files()->descriptorsFor(appId: 'unknownapp'));

		rmdir($this->appDir . '/lib/Settings');
		self::assertSame([], $this->files()->descriptorsFor(appId: 'myapp'));
		mkdir($this->appDir . '/lib/Settings');
	}//end testAnUnknownAppOrMissingDirectoryShipsNothing()

	/**
	 * The descriptor of the asked kind that declares the slug is returned, matching the slug case-insensitively.
	 *
	 * @return void
	 */
	public function testDescriptorForPicksTheKindThatDeclaresTheSlug(): void {
		$this->ship('real.json', ['components' => ['registers' => ['Cases' => []]]]);
		$this->ship('mock.json', ['x-openregister' => ['type' => 'mock'], 'components' => ['registers' => ['cases' => []]]]);
		$files = $this->files();

		self::assertSame('real.json', $files->descriptorFor(register: new ShippedRegister(appId: 'myapp', slug: 'CASES'), mock: false)['file'] ?? null);
		self::assertSame('mock.json', $files->descriptorFor(register: new ShippedRegister(appId: 'myapp', slug: 'cases'), mock: true)['file'] ?? null);
	}//end testDescriptorForPicksTheKindThatDeclaresTheSlug()

	/**
	 * No descriptor of the asked kind declaring the slug answers null.
	 *
	 * @return void
	 */
	public function testDescriptorForAnswersNullWhenNoneDeclaresTheSlug(): void {
		$this->ship('real.json', ['components' => ['registers' => ['cases' => []]]]);
		$files = $this->files();

		self::assertNull($files->descriptorFor(register: new ShippedRegister(appId: 'myapp', slug: 'tasks'), mock: false));
		self::assertNull($files->descriptorFor(register: new ShippedRegister(appId: 'myapp', slug: 'cases'), mock: true));
	}//end testDescriptorForAnswersNullWhenNoneDeclaresTheSlug()

	/**
	 * The installed apps are the app manager's list, as a plain list of ids.
	 *
	 * @return void
	 */
	public function testInstalledAppsListsTheAppManagersApps(): void {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn([3 => 'openregister', 7 => 'dossiq']);

		$files = new ShippedDescriptorFiles(appManager: $apps, logger: $this->createMock(LoggerInterface::class));

		self::assertSame(['openregister', 'dossiq'], $files->installedApps());
	}//end testInstalledAppsListsTheAppManagersApps()
}//end class
