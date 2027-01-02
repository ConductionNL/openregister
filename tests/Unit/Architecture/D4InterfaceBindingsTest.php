<?php

/**
 * Lane D4: classes reached from other components only through their interface.
 *
 * Each class below sits in a first-level component under lib/ and has an
 * interface next to it. The test checks that the class implements it, that
 * the component's registrar binds it (a missing binding is a 500 at the first
 * request, which no other unit test sees), and that no lib/ file outside the
 * class's own component names the concrete class.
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

use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\FlowLinkService;
use OCA\OpenRegister\Kernel\Contracts\Integrations\FlowLinkServiceInterface;
use OCA\OpenRegister\Service\FormLinkService;
use OCA\OpenRegister\Service\FormLinkServiceInterface;
use OCA\OpenRegister\Service\LinkedEntityService;
use OCA\OpenRegister\Service\LinkedEntityServiceInterface;
use OCA\OpenRegister\Service\ManifestService;
use OCA\OpenRegister\Service\ManifestServiceInterface;
use OCA\OpenRegister\Service\MapLinkService;
use OCA\OpenRegister\Service\MapLinkServiceInterface;
use OCA\OpenRegister\Service\MappingService;
use OCA\OpenRegister\Service\MappingServiceInterface;
use OCA\OpenRegister\Service\MigrationPackService;
use OCA\OpenRegister\Service\MigrationPackServiceInterface;
use OCA\OpenRegister\Service\MigrationService;
use OCA\OpenRegister\Kernel\Contracts\Configuration\MigrationServiceInterface;
use OCA\OpenRegister\Service\NotificationService;
use OCA\OpenRegister\Kernel\Contracts\Configuration\NotificationServiceInterface;
use OCA\OpenRegister\Service\OasService;
use OCA\OpenRegister\Service\OasServiceInterface;
use OCA\OpenRegister\Service\ObjectRelationCleanupService;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectRelationCleanupServiceInterface;
use OCA\OpenRegister\Service\OpenProjectLinkService;
use OCA\OpenRegister\Service\OpenProjectLinkServiceInterface;
use OCA\OpenRegister\Service\OperationsConsoleService;
use OCA\OpenRegister\Service\OperationsConsoleServiceInterface;
use PHPUnit\Framework\TestCase;

/**
 * Guards the interfaces, bindings and outside callers of the D4 classes.
 */
final class D4InterfaceBindingsTest extends TestCase {

	/**
	 * The lib/ directory.
	 *
	 * @var string
	 */
	private const LIB = __DIR__ . '/../../../lib';

	/**
	 * Class => [its interface, the registrar whose BINDINGS bind it].
	 *
	 * @var array<class-string, array{0: class-string, 1: class-string}>
	 */
	private const CLASSES = [
		FlowLinkService::class => [FlowLinkServiceInterface::class, IntegrationWiring::class],
		FormLinkService::class => [FormLinkServiceInterface::class, IntegrationWiring::class],
		LinkedEntityService::class => [LinkedEntityServiceInterface::class, IntegrationWiring::class],
		ManifestService::class => [ManifestServiceInterface::class, ContractBindings::class],
		MapLinkService::class => [MapLinkServiceInterface::class, IntegrationWiring::class],
		MappingService::class => [MappingServiceInterface::class, IntegrationWiring::class],
		MigrationPackService::class => [MigrationPackServiceInterface::class, ContractBindings::class],
		MigrationService::class => [MigrationServiceInterface::class, ContractBindings::class],
		NotificationService::class => [NotificationServiceInterface::class, ContractBindings::class],
		OasService::class => [OasServiceInterface::class, CoreServiceBindings::class],
		ObjectRelationCleanupService::class => [ObjectRelationCleanupServiceInterface::class, IntegrationWiring::class],
		OpenProjectLinkService::class => [OpenProjectLinkServiceInterface::class, IntegrationWiring::class],
		OperationsConsoleService::class => [OperationsConsoleServiceInterface::class, ContractBindings::class],
	];

	/**
	 * Every class implements its interface.
	 *
	 * @return void
	 */
	public function testEveryClassImplementsItsInterface(): void {
		foreach (self::CLASSES as $class => [$interface]) {
			$this->assertTrue(is_subclass_of($class, $interface), $class . ' implements ' . $interface);
		}
	}//end testEveryClassImplementsItsInterface()

	/**
	 * Every interface is bound to its class in the registrar's BINDINGS.
	 *
	 * @return void
	 */
	public function testEveryInterfaceIsBound(): void {
		foreach (self::CLASSES as $class => [$interface, $registrar]) {
			$bindings = \OCA\OpenRegister\Tests\Unit\BindingMapOf::of($registrar);
			$this->assertSame($class, $bindings[$interface] ?? null, $interface . ' is bound in ' . $registrar);
		}
	}//end testEveryInterfaceIsBound()

	/**
	 * No lib/ file outside the class's component names the concrete class.
	 *
	 * @return void
	 */
	public function testNoOtherComponentNamesTheClass(): void {
		foreach (array_keys(self::CLASSES) as $class) {
			$this->assertSame([], $this->outsideFilesNaming(class: $class), $class . ' is named outside its component');
		}
	}//end testNoOtherComponentNamesTheClass()

	/**
	 * The lib/ files outside the class's component that name the class.
	 *
	 * @param string $class The fully qualified class name
	 *
	 * @return string[] Paths relative to lib/
	 */
	private function outsideFilesNaming(string $class): array {
		$component = $this->componentOf(class: $class);
		$found     = [];
		$files     = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::LIB));
		foreach ($files as $file) {
			$path = substr((string) $file, strlen(self::LIB) + 1);
			if (str_ends_with($path, '.php') === true
				&& str_starts_with($path, $component . '/') === false
				&& $this->names(source: (string) file_get_contents((string) $file), class: $class) === true
			) {
				$found[] = $path;
			}
		}

		sort($found);
		return $found;
	}//end outsideFilesNaming()

	/**
	 * Whether the code names the class, outside comments.
	 *
	 * @param string $source The PHP source
	 * @param string $class  The fully qualified class name
	 *
	 * @return bool True when the class is named
	 */
	private function names(string $source, string $class): bool {
		$code      = (string) preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $source);
		$namespace = substr($class, 0, (int) strrpos($class, '\\'));
		$short     = substr($class, (int) strrpos($class, '\\') + 1);
		$body      = (string) preg_replace('/^namespace\s+[^;]+;/m', '', $code);
		if (preg_match('/' . preg_quote($class, '/') . '(?![\w\\\\])/', $body) === 1) {
			return true;
		}

		$sameNamespace = preg_match('/^namespace\s+' . preg_quote($namespace, '/') . ';/m', $code) === 1;
		return $sameNamespace === true && preg_match('/(?<![\w\\\\$])' . $short . '(?!\w)/', $body) === 1;
	}//end names()

	/**
	 * The first-level lib/ directory holding the class.
	 *
	 * Read from the namespace, which PSR-4 maps onto lib/ (OCA\OpenRegister\<Component>\...
	 * lives in lib/<Component>/), so it does not depend on where the checkout or the
	 * autoloader's copy of the file sits.
	 *
	 * @param string $class The fully qualified class name
	 *
	 * @return string The component directory name
	 */
	private function componentOf(string $class): string {
		return explode('\\', $class)[2];
	}//end componentOf()
}//end class
