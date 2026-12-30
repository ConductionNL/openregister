<?php

/**
 * QualityAuditServiceCallersTest: the quality audit callers reach the service through its interface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\Quality\QualityAuditService;
use OCA\OpenRegister\Service\Quality\QualityAuditServiceInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Only the binding and the class itself name QualityAuditService; every caller types the interface.
 */
#[CoversNothing]
final class QualityAuditServiceCallersTest extends TestCase {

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
	 * The interface carries every method the callers use and the two constants, and the class implements it.
	 *
	 * @return void
	 */
	public function testTheInterfaceCarriesWhatTheCallersUse(): void {
		foreach (['save', 'run', 'runDue', 'trend', 'failuresCsv', 'delete'] as $method) {
			$this->assertTrue(condition: method_exists(object_or_class: QualityAuditServiceInterface::class, method: $method), message: $method);
		}

		$this->assertSame(expected: 'schedule', actual: QualityAuditServiceInterface::STARTED_BY_SCHEDULE);
		$this->assertSame(expected: 'error', actual: QualityAuditService::VERDICT_ERROR);
		$this->assertContains(needle: QualityAuditServiceInterface::class, haystack: class_implements(object_or_class: QualityAuditService::class));
		$this->assertSame(expected: QualityAuditService::class, actual: ContractBindings::bindings()[QualityAuditServiceInterface::class]);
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
			if (preg_match('/\\\\QualityAuditService;|\bQualityAuditService(::|\s+\$)/', (string) file_get_contents($file->getPathname())) === 1) {
				$naming[] = $relative;
			}
		}

		sort($naming);
		$this->assertSame(expected: self::ALLOWED, actual: $naming, message: 'Type against QualityAuditServiceInterface instead.');
	}//end testNoOtherLibFileNamesTheClass()
}//end class
