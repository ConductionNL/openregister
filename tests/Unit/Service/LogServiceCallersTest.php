<?php

/**
 * LogServiceCallersTest: the audit trail controller, its helpers and the audit export job reach LogService through its interface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ComplianceServiceBindings;
use OCA\OpenRegister\Service\LogService;
use OCA\OpenRegister\Kernel\Contracts\Compliance\LogServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Only the binding and the class itself name LogService; every caller types the interface.
 */
#[CoversClass(LogService::class)]
final class LogServiceCallersTest extends TestCase {

	/**
	 * The lib directory.
	 *
	 * @var string
	 */
	private const LIB = __DIR__ . '/../../../lib';

	/**
	 * The lib files allowed to import or type the concrete class: its binding.
	 *
	 * @var list<string>
	 */
	private const ALLOWED = [
		'Service/ComplianceServiceBindings.php',
	];

	/**
	 * The interface carries every method the callers use, and the binding points at the class.
	 *
	 * @return void
	 */
	public function testTheInterfaceCarriesWhatTheCallersUse(): void {
		foreach (['getLogs', 'count', 'getAllLogs', 'countAllLogs', 'getLog', 'maskExplicitReveal', 'exportLogs', 'exportRows'] as $method) {
			$this->assertTrue(condition: method_exists(object_or_class: LogServiceInterface::class, method: $method), message: $method);
		}

		$implemented = class_implements(object_or_class: LogService::class);
		$this->assertContains(needle: LogServiceInterface::class, haystack: $implemented);
		$this->assertSame(expected: LogService::class, actual: ComplianceServiceBindings::BINDINGS[LogServiceInterface::class]);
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
			if ($relative === 'Service/LogService.php') {
				continue;
			}

			if (preg_match('/\\\\LogService;|\\\\LogService::class|\bLogService\s+\$/', (string) file_get_contents($file->getPathname())) === 1) {
				$naming[] = $relative;
			}
		}

		sort($naming);
		$this->assertSame(expected: self::ALLOWED, actual: $naming, message: 'Type against LogServiceInterface instead.');
	}//end testNoOtherLibFileNamesTheClass()
}//end class
