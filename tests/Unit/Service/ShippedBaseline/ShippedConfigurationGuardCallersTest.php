<?php

/**
 * ShippedConfigurationGuardCallersTest: the import steps reach the shipped-configuration guard through its interface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ShippedBaseline;

use OCA\OpenRegister\Service\ShippedBaseline\ShippedConfigurationGuard;
use OCA\OpenRegister\Service\ShippedBaseline\ShippedConfigurationGuardInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Only the factory that builds it and the class itself name ShippedConfigurationGuard; every caller types the interface.
 */
#[CoversClass(ShippedConfigurationGuard::class)]
final class ShippedConfigurationGuardCallersTest extends TestCase {

	/**
	 * The lib directory.
	 *
	 * @var string
	 */
	private const LIB = __DIR__ . '/../../../../lib';

	/**
	 * The lib files allowed to import or type the concrete class: the factory that builds it.
	 *
	 * @var list<string>
	 */
	private const ALLOWED = [
		'Service/Configuration/ConfigurationServiceFactories.php',
	];

	/**
	 * The interface carries every method the callers use, and the class implements it.
	 *
	 * @return void
	 */
	public function testTheInterfaceCarriesWhatTheCallersUse(): void {
		foreach (['guardUpgrade', 'recordShippedSchema', 'recordShippedConflicts', 'recordShippedRegister'] as $method) {
			$this->assertTrue(condition: method_exists(object_or_class: ShippedConfigurationGuardInterface::class, method: $method), message: $method);
		}

		$implemented = class_implements(object_or_class: ShippedConfigurationGuard::class);
		$this->assertContains(needle: ShippedConfigurationGuardInterface::class, haystack: $implemented);
	}//end testTheInterfaceCarriesWhatTheCallersUse()

	/**
	 * No other lib file imports the concrete class or types against it.
	 *
	 * @return void
	 */
	public function testNoOtherLibFileNamesTheClass(): void {
		$lib    = (string) realpath(self::LIB);
		$naming = [];
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib)) as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$relative = substr($file->getPathname(), strlen($lib) + 1);
			if ($relative === 'Service/ShippedBaseline/ShippedConfigurationGuard.php') {
				continue;
			}

			if (preg_match('/\\\\ShippedConfigurationGuard;|\bShippedConfigurationGuard(\|null)?\s+\$/', (string) file_get_contents($file->getPathname())) === 1) {
				$naming[] = $relative;
			}
		}

		sort($naming);
		$this->assertSame(expected: self::ALLOWED, actual: $naming, message: 'Type against ShippedConfigurationGuardInterface instead.');
	}//end testNoOtherLibFileNamesTheClass()
}//end class
