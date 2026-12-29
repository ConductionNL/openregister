<?php

/**
 * The F11 anonymisation and lifecycle values in Service are named from Controller, Files and Listener through interfaces.
 *
 * Each class listed here was named directly by a file outside its component.
 * It now has an interface next to it; outside callers type against and resolve
 * that interface, which lives in the class's own component.
 * the class. The interfaces here hold only constants, so nothing is bound; this
 * test pins the implementation and the callers.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Kernel\Contracts\Core\StateFieldRulesInterface;
use OCA\OpenRegister\Service\Anonymisation\BackendMethodsInterface;
use OCA\OpenRegister\Service\Anonymisation\BackendState;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * @coversNothing
 */
final class F11ValueInterfacesTest extends TestCase {

	/**
	 * The app's lib directory.
	 *
	 * @var string
	 */
	private const LIB = __DIR__ . '/../../../lib';

	/**
	 * Class => the constants interface outside callers name instead, and the class's component (a value holder, not a service: nothing is bound).
	 *
	 * @var array<class-string, array{class-string, class-string}>
	 */
	private const CLASSES = [
		BackendState::class => [BackendMethodsInterface::class, BackendMethodsInterface::class],
		StateFieldRules::class => [StateFieldRulesInterface::class, StateFieldRulesInterface::class],
	];

	/**
	 * Outside files still allowed to name the class, and why.
	 *
	 * This lane retypes only the controllers (lib/Controller, P to Z and subdirectories).
	 * The e-Depot background jobs below still inject the classes; they are left for
	 * the lane that owns lib/BackgroundJob.
	 *
	 * The Core field rules port returns the class: PropertyRbacHandlerInterface::stateFieldRulesFor()
	 * publishes StateFieldRules to its callers, and the port answers that method.
	 *
	 * @var array<class-string, list<string>>
	 */
	private const KEPT_CALLERS = [
		StateFieldRules::class => ['Kernel/Contracts/Core/FieldRulesSourceInterface.php'],
	];

	/**
	 * One case per class.
	 *
	 * @return array<string, array{class-string}>
	 */
	public static function classes(): array {
		$cases = [];
		foreach (array_keys(self::CLASSES) as $class) {
			$cases[$class] = [$class];
		}

		return $cases;
	}//end classes()

	/**
	 * The class implements its interface, declared in its own component or in the Kernel contracts.
	 *
	 * @param class-string $class The class.
	 *
	 * @return void
	 */
	#[DataProvider('classes')]
	public function testTheClassImplementsItsInterface(string $class): void {
		[$contract, $registrar] = self::CLASSES[$class];
		$this->assertTrue(interface_exists($contract), $contract . ' exists');
		$this->assertContains($contract, class_implements($class), $class . ' implements ' . $contract);
		if (str_starts_with($registrar, 'OCA\\OpenRegister\\Kernel\\Contracts\\') === true) {
			// A contract moved into the Kernel contracts of its area (task 5.1 of
			// functional-areas-depend-in-one-direction) is declared there on purpose.
			$this->assertTrue(interface_exists($registrar), $registrar . ' is a Kernel contract');
			return;
		}

		$this->assertSame(explode('\\', $class)[2], explode('\\', $registrar)[2], 'Declared in its own component');
	}//end testTheClassImplementsItsInterface()

	/**
	 * No lib file outside the class's component names the class.
	 *
	 * @param class-string $class The class.
	 *
	 * @return void
	 */
	#[DataProvider('classes')]
	public function testNoOutsideFileNamesTheClass(string $class): void {
		$naming = [];
		foreach ($this->outsideFiles(class: $class) as $relative => $path) {
			if ($this->namesClass(source: (string) file_get_contents($path), class: $class) === true) {
				$naming[] = $relative;
			}
		}

		$this->assertSame(self::KEPT_CALLERS[$class] ?? [], $naming, 'Type against ' . self::CLASSES[$class][0] . ' instead.');
	}//end testNoOutsideFileNamesTheClass()

	/**
	 * Every lib PHP file outside the component of the class, keyed by its path under lib/.
	 *
	 * @param class-string $class The class.
	 *
	 * @return array<string, string>
	 */
	private function outsideFiles(string $class): array {
		$component = explode('\\', $class)[2];
		$lib       = (string) realpath(self::LIB);
		$files     = [];
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib)) as $file) {
			$relative = substr($file->getPathname(), strlen($lib) + 1);
			if ($file->getExtension() === 'php' && str_starts_with($relative, $component . '/') === false) {
				$files[$relative] = $file->getPathname();
			}
		}

		ksort($files);
		return $files;
	}//end outsideFiles()

	/**
	 * Whether code (not comments) in this source names the class.
	 *
	 * @param string       $source The PHP source.
	 * @param class-string $class  The class.
	 *
	 * @return bool
	 */
	private function namesClass(string $source, string $class): bool {
		$short    = substr($class, (int) strrpos($class, '\\') + 1);
		$imported = str_contains($source, 'use ' . $class . ';');
		foreach (token_get_all($source) as $token) {
			if (is_array($token) === false) {
				continue;
			}

			if ($this->tokenNames(token: $token, class: $class) === true
				|| ($imported === true && $token[0] === T_STRING && $token[1] === $short)
			) {
				return true;
			}
		}

		return false;
	}//end namesClass()

	/**
	 * Whether a qualified-name token is the class.
	 *
	 * @param array{int, string, int} $token The token.
	 * @param class-string            $class The class.
	 *
	 * @return bool
	 */
	private function tokenNames(array $token, string $class): bool {
		if (in_array($token[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true) === false) {
			return false;
		}

		return ltrim($token[1], '\\') === $class;
	}//end tokenNames()
}//end class
