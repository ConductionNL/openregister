<?php
/**
 * Callers reach TransitionEngine through TransitionEngineInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Kernel\Contracts\Compliance\LifecycleTransitionInterface;
use OCA\OpenRegister\Kernel\Contracts\LifecycleActionsInterface;
use OCA\OpenRegister\Service\Flow\FlowWiring;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngineInterface;
use PHPUnit\Framework\TestCase;

/**
 * The lifecycle engine is a hub: fifteen files named it before callers were typed against its interface.
 */
final class TransitionEngineIsReachedThroughItsInterfaceTest extends TestCase {

	private const LIB = __DIR__ . '/../../../lib';

	/**
	 * The engine implements the interface, and the interface keeps both kernel contracts.
	 *
	 * @return void
	 */
	public function testTheEngineImplementsTheInterface(): void {
		$this->assertTrue(is_subclass_of(TransitionEngine::class, TransitionEngineInterface::class));
		$this->assertTrue(is_subclass_of(TransitionEngineInterface::class, LifecycleTransitionInterface::class));
		$this->assertTrue(is_subclass_of(TransitionEngineInterface::class, LifecycleActionsInterface::class));
	}

	/**
	 * The container resolves the interface to the engine.
	 *
	 * @return void
	 */
	public function testTheInterfaceIsBound(): void {
		$this->assertSame(TransitionEngine::class, FlowWiring::bindings()[TransitionEngineInterface::class] ?? null);
	}

	/**
	 * At most ten files under lib/ name the engine class itself (comments not counted).
	 *
	 * @return void
	 */
	public function testAtMostTenFilesNameTheEngine(): void {
		$found = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::LIB));
		foreach ($files as $file) {
			$path = (string) $file;
			if (str_ends_with($path, '.php') === false
				|| in_array(basename($path, '.php'), ['TransitionEngine', 'TransitionEngineInterface'], true) === true
			) {
				continue;
			}

			$code = (string) preg_replace('#/\*.*?\*/|//[^\n]*#s', '', (string) file_get_contents($path));
			$sameNamespace = preg_match('/^namespace\s+OCA\\\\OpenRegister\\\\Service\\\\Lifecycle;/m', $code) === 1;
			$body = (string) preg_replace('/^namespace\s+[^;]+;/m', '', $code);
			if (preg_match('/OCA\\\\OpenRegister\\\\Service\\\\Lifecycle\\\\TransitionEngine(?![\w\\\\])/', $body) === 1
				|| ($sameNamespace === true && preg_match('/(?<![\w\\\\])TransitionEngine(?!\w)/', $code) === 1)
			) {
				$found[] = substr($path, strlen(self::LIB) + 1);
			}
		}

		$this->assertLessThanOrEqual(10, count($found), 'TransitionEngine is named by ' . implode(', ', $found) . '; type the caller against TransitionEngineInterface');
	}
}//end class
