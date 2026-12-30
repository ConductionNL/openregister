<?php

/**
 * A register import is gated on its descriptor's own version (#3452).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\DescriptorVersion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Repair\DescriptorVersion::class)]
class DescriptorVersionTest extends TestCase {

	/**
	 * The descriptor's info.version wins; without one the fallback is used.
	 *
	 * @return void
	 */
	public function testTheDescriptorVersionWinsOverTheFallback(): void {
		$this->assertSame('1.6.0', DescriptorVersion::of(data: ['info' => ['version' => '1.6.0']], fallback: '1.0.0'));
		$this->assertSame('1.0.0', DescriptorVersion::of(data: ['info' => []]));
		$this->assertSame('2.0.0', DescriptorVersion::of(data: ['info' => ['version' => ' ']], fallback: '2.0.0'));
		$this->assertSame('1.0.0', DescriptorVersion::of(data: ['info' => ['version' => 3]]));
	}//end testTheDescriptorVersionWinsOverTheFallback()

	/**
	 * No repair step keeps its own copy of the version, and every descriptor a step imports names one.
	 *
	 * @return void
	 */
	public function testNoRepairStepDuplicatesItsDescriptorVersion(): void {
		$root = __DIR__ . '/../../..';
		$duplicates = [];
		$unversioned = [];
		foreach (glob($root . '/lib/Repair/*.php') as $file) {
			$source = (string)file_get_contents($file);
			if (basename($file) !== 'AbstractRegisterImportStep.php' && str_contains($source, 'const REGISTER_VERSION') === true) {
				$duplicates[] = basename($file);
			}

			if (preg_match("/REGISTER_PATH = '([^']+\\.json)'/", $source, $match) === 1) {
				$data = json_decode((string)file_get_contents($root . $match[1]), true);
				if (is_string($data['info']['version'] ?? null) === false) {
					$unversioned[] = $match[1];
				}
			}
		}

		$this->assertSame([], $duplicates, 'a repair step names its own REGISTER_VERSION');
		$this->assertSame([], $unversioned, 'a descriptor a repair step imports has no info.version');
	}//end testNoRepairStepDuplicatesItsDescriptorVersion()
}//end class
