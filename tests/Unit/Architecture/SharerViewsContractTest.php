<?php

/**
 * The sharer views are reached from other areas through their Core contract.
 *
 * The sweep job (Compliance) and the user-removal listener (Processes) named the
 * concrete SharerFolderAccess, which made the whole class count as exposed code.
 * They now ask for SharerViewsInterface, which Core binds to the class in its own
 * map. A missing binding is a runtime failure no other unit test sees, so this
 * test pins the binding, the implementation and both callers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md#task-5.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\BackgroundJob\SharerAccessSweepJob;
use OCA\OpenRegister\Kernel\Contracts\Core\SharerViewsInterface;
use OCA\OpenRegister\Listener\SharerViewsEndWithUserListener;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Rbac\SharerFolderAccess;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * @coversNothing
 */
final class SharerViewsContractTest extends TestCase {

	/**
	 * The lib directory.
	 */
	private const LIB = __DIR__ . '/../../../lib';

	/**
	 * The sharer folder access implements the Core contract.
	 *
	 * @return void
	 */
	public function testTheClassImplementsTheContract(): void {
		$this->assertContains(SharerViewsInterface::class, class_implements(SharerFolderAccess::class));
	}//end testTheClassImplementsTheContract()

	/**
	 * Core binds the contract to the class in its own map.
	 *
	 * @return void
	 */
	public function testCoreBindsTheContract(): void {
		$this->assertArrayHasKey(SharerViewsInterface::class, CoreServiceBindings::BINDINGS);
		$this->assertSame(SharerFolderAccess::class, CoreServiceBindings::BINDINGS[SharerViewsInterface::class]);
	}//end testCoreBindsTheContract()

	/**
	 * The callers in other areas.
	 *
	 * @return array<string, array{0: class-string}>
	 */
	public static function callers(): array {
		return [
			'sweep job'             => [SharerAccessSweepJob::class],
			'user-removal listener'  => [SharerViewsEndWithUserListener::class],
		];
	}//end callers()

	/**
	 * Each caller asks for the contract, not the class.
	 *
	 * @param class-string $caller The caller.
	 *
	 * @return void
	 */
	#[DataProvider('callers')]
	public function testTheCallerAsksForTheContract(string $caller): void {
		$types = [];
		foreach ((new ReflectionClass($caller))->getConstructor()->getParameters() as $parameter) {
			$types[] = (string) $parameter->getType();
		}

		$this->assertContains(SharerViewsInterface::class, $types);
		$this->assertNotContains(SharerFolderAccess::class, $types);
	}//end testTheCallerAsksForTheContract()

	/**
	 * No file outside lib/Service imports the concrete class.
	 *
	 * @return void
	 */
	public function testNoOutsideFileImportsTheClass(): void {
		$naming = [];
		$lib    = (string) realpath(self::LIB);
		foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($lib)) as $file) {
			$relative = substr($file->getPathname(), strlen($lib) + 1);
			if ($file->getExtension() !== 'php' || str_starts_with($relative, 'Service/') === true) {
				continue;
			}

			$source = (string) file_get_contents($file->getPathname());
			if (str_contains($source, 'use ' . SharerFolderAccess::class . ';') === true
				|| str_contains($source, '\\' . SharerFolderAccess::class) === true
			) {
				$naming[] = $relative;
			}
		}

		sort($naming);
		$this->assertSame([], $naming, 'Type against ' . SharerViewsInterface::class . ' instead.');
	}//end testNoOutsideFileImportsTheClass()
}//end class
