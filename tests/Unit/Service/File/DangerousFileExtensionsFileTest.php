<?php

/**
 * DangerousFileExtensionsFileTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\File
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\DangerousFileExtensions;
use PHPUnit\Framework\TestCase;

/**
 * The extension list lives in dangerous-file-extensions.json beside the class:
 * groups of extensions by platform, joined in file order by all().
 */
class DangerousFileExtensionsFileTest extends TestCase {

	/**
	 * The file, decoded.
	 *
	 * @return array<string, list<string>>
	 */
	private static function extensionGroups(): array {
		$path = dirname(__DIR__, 4).'/lib/Service/File/dangerous-file-extensions.json';

		return json_decode((string) file_get_contents($path), true, 4, JSON_THROW_ON_ERROR);
	}

	public function testEveryGroupIsANonEmptyListOfStrings(): void {
		$groups = self::extensionGroups();

		$this->assertNotEmpty($groups);
		foreach ($groups as $name => $extensions) {
			$this->assertIsString($name);
			$this->assertNotEmpty($extensions, $name);
			$this->assertTrue(array_is_list($extensions), $name);
			$this->assertContainsOnly('string', $extensions, true, $name);
		}
	}

	public function testAllJoinsTheGroupsInFileOrder(): void {
		$this->assertSame(array_merge(...array_values(self::extensionGroups())), (new DangerousFileExtensions())->all());
	}

	public function testNoExtensionIsInTwoGroups(): void {
		$all = (new DangerousFileExtensions())->all();

		$this->assertSame(count($all), count(array_unique($all)));
	}

	public function testTheFileHoldsTheFiftySixExtensionsOfTheFormerConstant(): void {
		$this->assertCount(56, (new DangerousFileExtensions())->all());
		$this->assertSame(['exe', 'bat'], array_slice((new DangerousFileExtensions())->all(), 0, 2));
		$this->assertSame('dylib', (new DangerousFileExtensions())->all()[55]);
	}
}//end class
