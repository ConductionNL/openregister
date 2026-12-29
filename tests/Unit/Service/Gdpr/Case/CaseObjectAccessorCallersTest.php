<?php

/**
 * CaseObjectAccessorCallersTest: the DSAR services reach the case accessor through its interface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Case;

use OCA\OpenRegister\Service\ComplianceServiceBindings;
use OCA\OpenRegister\Service\Gdpr\Case\CaseObjectAccessor;
use OCA\OpenRegister\Service\Gdpr\Case\CaseObjectAccessorInterface;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Only the binding and the class itself name CaseObjectAccessor; every caller types the interface.
 */
final class CaseObjectAccessorCallersTest extends TestCase {

	/**
	 * The lib directory.
	 *
	 * @var string
	 */
	private const LIB = __DIR__ . '/../../../../../lib';

	/**
	 * The lib files allowed to name the concrete class: the class and its binding.
	 *
	 * @var list<string>
	 */
	private const ALLOWED = [
		'Service/ComplianceServiceBindings.php',
		'Service/Gdpr/Case/CaseObjectAccessor.php',
	];

	/**
	 * The interface carries every method the callers use, and the class implements it.
	 *
	 * @return void
	 */
	public function testTheInterfaceCarriesWhatTheCallersUse(): void {
		foreach (['load', 'save', 'findAllCaseEntities', 'deleteForSweep'] as $method) {
			$this->assertTrue(condition: method_exists(object_or_class: CaseObjectAccessorInterface::class, method: $method), message: $method);
		}

		$this->assertContains(needle: CaseObjectAccessorInterface::class, haystack: class_implements(object_or_class: CaseObjectAccessor::class));
		$this->assertSame(expected: CaseObjectAccessor::class, actual: ComplianceServiceBindings::BINDINGS[CaseObjectAccessorInterface::class]);
	}//end testTheInterfaceCarriesWhatTheCallersUse()

	/**
	 * No other lib file names the concrete class, in code or in a docblock.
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
			if (preg_match('/\bCaseObjectAccessor\b(?!Interface)/', (string) file_get_contents($file->getPathname())) === 1) {
				$naming[] = $relative;
			}
		}

		sort($naming);
		$this->assertSame(expected: self::ALLOWED, actual: $naming, message: 'Type against CaseObjectAccessorInterface instead.');
	}//end testNoOtherLibFileNamesTheClass()
}//end class
