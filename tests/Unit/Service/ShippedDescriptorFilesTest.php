<?php

/**
 * Unit tests for ShippedDescriptorFiles: which of an app's descriptor files are read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ShippedDescriptorFiles;
use OCP\App\AppPathNotFoundException;
use OCP\App\IAppManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\ShippedDescriptorFiles
 */
class ShippedDescriptorFilesTest extends TestCase {

	private IAppManager&MockObject $appManager;
	private LoggerInterface&MockObject $logger;
	private string $appDir;

	protected function setUp(): void {
		parent::setUp();
		$this->appManager = $this->createMock(IAppManager::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
		$this->appDir     = sys_get_temp_dir() . '/shipped-descriptor-files-' . uniqid();
		mkdir($this->appDir . '/lib/Settings', 0777, true);
	}

	protected function tearDown(): void {
		foreach ((glob($this->appDir . '/lib/Settings/*') ?: []) as $file) {
			unlink($file);
		}

		rmdir($this->appDir . '/lib/Settings');
		rmdir($this->appDir . '/lib');
		rmdir($this->appDir);
		parent::tearDown();
	}

	private function files(): ShippedDescriptorFiles {
		return new ShippedDescriptorFiles(appManager: $this->appManager, logger: $this->logger);
	}

	public function testOnlyJsonFilesThatDeclareARegisterAreRead(): void {
		$this->appManager->method('getAppPath')->with('larpinq')->willReturn($this->appDir);
		$declares = ['components' => ['registers' => ['larpinq' => ['version' => '1.2.0']]]];
		file_put_contents($this->appDir . '/lib/Settings/larpinq_register.json', json_encode($declares));
		file_put_contents($this->appDir . '/lib/Settings/no_registers.json', json_encode(['components' => ['registers' => []]]));
		file_put_contents($this->appDir . '/lib/Settings/notes.txt', 'not a descriptor');
		file_put_contents($this->appDir . '/lib/Settings/broken.json', '{not json');
		$this->logger->expects($this->once())->method('debug')->with($this->stringContains('broken.json'));

		$found = $this->files()->read(appId: 'larpinq');

		$this->assertCount(1, $found);
		$this->assertSame('larpinq_register.json', $found[0]['file']);
		$this->assertSame($declares, $found[0]['data']);
		$this->assertSame(['larpinq' => ['version' => '1.2.0']], $found[0]['registers']);
	}

	public function testAnAppWithoutAPathHasNoDescriptors(): void {
		$this->appManager->method('getAppPath')->willThrowException(new AppPathNotFoundException('gone'));

		$this->assertSame([], $this->files()->read(appId: 'gone'));
	}

	public function testAnAppWithoutASettingsDirectoryHasNoDescriptors(): void {
		$this->appManager->method('getAppPath')->willReturn($this->appDir . '/missing');

		$this->assertSame([], $this->files()->read(appId: 'larpinq'));
	}
}
