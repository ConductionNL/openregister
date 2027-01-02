<?php

/**
 * TaskAuthorizationServiceCallersTest: the task services and controllers reach task authorization through its interface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Service\ProcessesServiceBindings;
use OCA\OpenRegister\Service\Task\TaskAuthorizationService;
use OCA\OpenRegister\Service\Task\TaskAuthorizationServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Only the binding and the class itself name TaskAuthorizationService; every caller types the interface.
 */
#[CoversClass(TaskAuthorizationService::class)]
final class TaskAuthorizationServiceCallersTest extends TestCase {

	/**
	 * The lib directory.
	 *
	 * @var string
	 */
	private const LIB = __DIR__ . '/../../../../lib';

	/**
	 * The lib files allowed to import or type the concrete class: none, its
	 * binding lives in Service/processes-service-bindings.json.
	 *
	 * @var list<string>
	 */
	private const ALLOWED = [];

	/**
	 * The interface carries every method the callers use, and the binding points at the class.
	 *
	 * @return void
	 */
	public function testTheInterfaceCarriesWhatTheCallersUse(): void {
		foreach (['assertMay', 'mayRead', 'isAdministrator'] as $method) {
			$this->assertTrue(condition: method_exists(object_or_class: TaskAuthorizationServiceInterface::class, method: $method), message: $method);
		}

		$implemented = class_implements(object_or_class: TaskAuthorizationService::class);
		$this->assertContains(needle: TaskAuthorizationServiceInterface::class, haystack: $implemented);
		$this->assertSame(expected: TaskAuthorizationService::class, actual: ProcessesServiceBindings::bindings()[TaskAuthorizationServiceInterface::class]);
	}//end testTheInterfaceCarriesWhatTheCallersUse()

	/**
	 * The interface answers like the class: without a group backend nobody is an administrator.
	 *
	 * @return void
	 */
	public function testTheBoundClassAnswersThroughTheInterface(): void {
		$authorization = new TaskAuthorizationService();

		$this->assertInstanceOf(expected: TaskAuthorizationServiceInterface::class, actual: $authorization);
		$this->assertFalse(condition: $authorization->isAdministrator(uid: 'admin'));
		$this->assertFalse(condition: $authorization->isAdministrator(uid: null));
	}//end testTheBoundClassAnswersThroughTheInterface()

	/**
	 * No other lib file imports the concrete class, types against it or calls it statically.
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
			if (preg_match('/\\\\TaskAuthorizationService;|\bTaskAuthorizationService(::|\s+\$)/', (string) file_get_contents($file->getPathname())) === 1) {
				$naming[] = $relative;
			}
		}

		sort($naming);
		$this->assertSame(expected: self::ALLOWED, actual: $naming, message: 'Type against TaskAuthorizationServiceInterface instead.');
	}//end testNoOtherLibFileNamesTheClass()
}//end class
