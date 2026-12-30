<?php

/**
 * ExportRightServiceCallersTest: the export paths reach the export right through its interface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\Export\ExportRightService;
use OCA\OpenRegister\Service\Export\ExportRightServiceInterface;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Only the binding and the class itself name ExportRightService; every caller types the interface.
 */
final class ExportRightServiceCallersTest extends TestCase {

	/**
	 * The lib directory.
	 *
	 * @var string
	 */
	private const LIB = __DIR__ . '/../../../../lib';

	/**
	 * The lib files allowed to name the concrete class: none, the binding lives in contract-bindings.json.
	 *
	 * @var list<string>
	 */
	private const ALLOWED = [];

	/**
	 * The interface carries every method the callers use, and the class implements it.
	 *
	 * @return void
	 */
	public function testTheInterfaceCarriesWhatTheCallersUse(): void {
		foreach (['refusalFor', 'refusalForFilteredList', 'refusalForAnonymous', 'seesEveryExportRun', 'refusalForUid'] as $method) {
			$this->assertTrue(condition: method_exists(object_or_class: ExportRightServiceInterface::class, method: $method), message: $method);
		}

		$this->assertContains(needle: ExportRightServiceInterface::class, haystack: class_implements(object_or_class: ExportRightService::class));
		$this->assertSame(expected: ExportRightService::class, actual: ContractBindings::bindings()[ExportRightServiceInterface::class]);
	}//end testTheInterfaceCarriesWhatTheCallersUse()

	/**
	 * No other lib file imports the concrete class, types against it or reads its constants.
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
			if (preg_match('/\\\\ExportRightService;|\bExportRightService(::|\s+\$)/', (string) file_get_contents($file->getPathname())) === 1) {
				$naming[] = $relative;
			}
		}

		sort($naming);
		$this->assertSame(expected: self::ALLOWED, actual: $naming, message: 'Type against ExportRightServiceInterface instead.');
	}//end testNoOtherLibFileNamesTheClass()
}//end class
