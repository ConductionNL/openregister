<?php

/**
 * The F09 read-state and notification classes in Service are reached from outside the component through interfaces.
 *
 * Each class listed here was named directly by a file in another top-level
 * lib/ component. It now has an interface next to it; outside callers type
 * against that interface, and (unless the interface only carries constants)
 * the registrar of the class's own component aliases it to the class. A
 * missing alias is a runtime 500 that no other unit test sees, so this test
 * pins the binding as well as the implementation and the callers.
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

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReadStateCleanupInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectUnreadMarkerInterface;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Flow\FlowWiring;
use OCA\OpenRegister\Service\NotificationsServiceBindings;
use OCA\OpenRegister\Service\Interaction\ReadStateService;
use OCA\OpenRegister\Kernel\Contracts\Core\ReadStateServiceInterface;
use OCA\OpenRegister\Service\Notification\NotificationsAnnotationInstaller;
use OCA\OpenRegister\Service\Notification\NotificationsAnnotationInstallerInterface;
use OCA\OpenRegister\Service\Notification\ReferencedAddressNotifier;
use OCA\OpenRegister\Service\Notification\ReferencedAddressNotifierInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

#[CoversNothing]
final class F09ReadStateNotificationInterfaceBindingsTest extends TestCase {

	/**
	 * The app's lib directory.
	 *
	 * @var string
	 */
	private const LIB = __DIR__ . '/../../../lib';

	/**
	 * Class => the interface outside callers type against, and the registrar that binds it.
	 *
	 * A null registrar marks an interface that only carries constants: nothing resolves it.
	 *
	 * @var array<class-string, array{class-string, class-string|null}>
	 */
	private const CLASSES = [
		ReadStateService::class => [ReadStateServiceInterface::class, CoreServiceBindings::class],
		ReferencedAddressNotifier::class => [ReferencedAddressNotifierInterface::class, NotificationsServiceBindings::class],
		NotificationsAnnotationInstaller::class => [NotificationsAnnotationInstallerInterface::class, ContractBindings::class],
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
	 * The class implements its interface, and its registrar is in its own component.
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
		if ($registrar !== null) {
			$this->assertSame(explode('\\', $class)[2], explode('\\', $registrar)[2], 'Bound in its own component');
		}
	}//end testTheClassImplementsItsInterface()

	/**
	 * The interface is bound to the class in the registrar of the class's component.
	 *
	 * @param class-string $class The class.
	 *
	 * @return void
	 */
	#[DataProvider('classes')]
	public function testTheInterfaceIsBound(string $class): void {
		[$contract, $registrar] = self::CLASSES[$class];
		if ($registrar === null) {
			$this->assertSame([], get_class_methods($contract), $contract . ' only carries constants');
			return;
		}

		$bindings = \OCA\OpenRegister\Tests\Unit\BindingMapOf::of($registrar);
		$this->assertArrayHasKey($contract, $bindings);
		$this->assertSame($class, $bindings[$contract]);
	}//end testTheInterfaceIsBound()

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

		$this->assertSame([], $naming, 'Type against ' . self::CLASSES[$class][0] . ' instead.');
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
	 * A bare short name counts when the class is imported, or when the file
	 * sits in the class's own namespace.
	 *
	 * @param string       $source The PHP source.
	 * @param class-string $class  The class.
	 *
	 * @return bool
	 */
	private function namesClass(string $source, string $class): bool {
		$short     = substr($class, (int) strrpos($class, '\\') + 1);
		$namespace = substr($class, 0, (int) strrpos($class, '\\'));
		$bare      = str_contains($source, 'use ' . $class . ';') || str_contains($source, 'namespace ' . $namespace . ';');
		foreach (token_get_all($source) as $token) {
			if (is_array($token) === false) {
				continue;
			}

			if ($this->tokenNames(token: $token, class: $class) === true
				|| ($bare === true && $token[0] === T_STRING && $token[1] === $short)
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

	/**
	 * Core binds the unread-marker render port to its own read state; Processes no longer binds it.
	 *
	 * @return void
	 */
	public function testCoreBindsTheUnreadMarkerPortToItsReadState(): void {
		$this->assertSame(ReadStateService::class, CoreServiceBindings::BINDINGS[ObjectUnreadMarkerInterface::class] ?? null);
		$this->assertArrayNotHasKey(ObjectUnreadMarkerInterface::class, FlowWiring::bindings());
		$this->assertContains(ObjectUnreadMarkerInterface::class, class_implements(ReadStateService::class));
	}//end testCoreBindsTheUnreadMarkerPortToItsReadState()

	/**
	 * The prune listener (Processes) reaches the read-state cleanup through a Core port, bound in Core's wiring.
	 *
	 * @return void
	 */
	public function testCoreBindsTheReadStateCleanupPortToItsReadState(): void {
		$this->assertSame(ReadStateService::class, CoreServiceBindings::BINDINGS[ObjectReadStateCleanupInterface::class] ?? null);
		$this->assertArrayNotHasKey(ObjectReadStateCleanupInterface::class, FlowWiring::bindings());
		$this->assertContains(ObjectReadStateCleanupInterface::class, class_implements(ReadStateService::class));
		$this->assertSame(
			ObjectReadStateCleanupInterface::class,
			(string)(new \ReflectionClass(\OCA\OpenRegister\Listener\ReadStatePruneListener::class))->getConstructor()->getParameters()[0]->getType()
		);
	}//end testCoreBindsTheReadStateCleanupPortToItsReadState()
}//end class
