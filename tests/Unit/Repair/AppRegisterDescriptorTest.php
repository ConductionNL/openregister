<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\AppRegisterDescriptor;
use OCA\OpenRegister\Tests\Support\AppImportArgs;
use OCA\OpenRegister\Repair\RegisterDescriptorImport;
use OCA\OpenRegister\Service\AppConfigurationImporterInterface;
use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Reading a register descriptor the app ships and importing it, as the seed repair steps do.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
final class AppRegisterDescriptorTest extends TestCase {

	private string $dir;

	protected function setUp(): void {
		$this->dir = sys_get_temp_dir().'/or-descriptor-'.bin2hex(random_bytes(4));
		mkdir($this->dir.'/lib/Settings', 0777, true);
	}//end setUp()

	protected function tearDown(): void {
		foreach (glob($this->dir.'/lib/Settings/*') ?: [] as $file) {
			unlink($file);
		}

		rmdir($this->dir.'/lib/Settings');
		rmdir($this->dir.'/lib');
		rmdir($this->dir);
	}//end tearDown()

	private function descriptor(?AppConfigurationImporterInterface $importer = null): AppRegisterDescriptor {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getAppPath')->with('openregister')->willReturn($this->dir);
		return new AppRegisterDescriptor(
			new RegisterDescriptorImport($importer ?? $this->createMock(AppConfigurationImporterInterface::class), $apps, $this->createMock(LoggerInterface::class)),
			'Intake'
		);
	}//end descriptor()

	public function testAShippedDescriptorIsReadAsAnArray(): void {
		file_put_contents($this->dir.'/lib/Settings/intake.json', '{"openapi":"3.0.0","components":{"schemas":{}}}');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('warning');

		$this->assertSame(['openapi' => '3.0.0', 'components' => ['schemas' => []]], $this->descriptor()->read('/lib/Settings/intake.json', $output));
	}//end testAShippedDescriptorIsReadAsAnArray()

	public function testAMissingDescriptorWarnsWithTheLabelAndPath(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with('Intake register descriptor not found: '.$this->dir.'/lib/Settings/gone.json');
		$this->assertNull($this->descriptor()->read('/lib/Settings/gone.json', $output));
	}//end testAMissingDescriptorWarnsWithTheLabelAndPath()

	public function testADescriptorThatIsNoJsonObjectWarns(): void {
		file_put_contents($this->dir.'/lib/Settings/broken.json', '"just a string"');
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with('Intake register descriptor is not valid JSON: '.$this->dir.'/lib/Settings/broken.json');
		$this->assertNull($this->descriptor()->read('/lib/Settings/broken.json', $output));
	}//end testADescriptorThatIsNoJsonObjectWarns()

	public function testImportHandsTheDataToTheAppImporterWithoutForce(): void {
		$importer = $this->createMock(AppConfigurationImporterInterface::class);
		$importer->expects($this->once())->method('importApp')->with(AppImportArgs::matching('openregister', ['x' => 1], '1.2.3', false))->willReturn([]);
		$this->descriptor($importer)->import(['x' => 1], '1.2.3');
	}//end testImportHandsTheDataToTheAppImporterWithoutForce()
}//end class
