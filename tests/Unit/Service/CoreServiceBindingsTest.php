<?php

/**
 * Core binds its own service interfaces in CoreServiceBindings, through ServiceRegistrar.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\AppInfo\Application;
use OCA\OpenRegister\Kernel\Contracts\Core\FilterPlaceholdersInterface;
use OCA\OpenRegister\Kernel\Contracts\PropertySearchProfileInterface;
use OCA\OpenRegister\Kernel\Contracts\SemanticProvidersInterface;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolverInterface;
use OCA\OpenRegister\Search\Service\Search\PropertySearchProfile;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\SemanticProviderCatalogue;
use OCA\OpenRegister\Service\ServiceRegistrar;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Every Core entry is one alias, registered once, to the same class as before.
 */
#[CoversNothing]
final class CoreServiceBindingsTest extends TestCase {

	/**
	 * The app root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__ . '/../../..';

	/**
	 * ServiceRegistrar aliases every entry of the Core map.
	 *
	 * @return void
	 */
	public function testServiceRegistrarAliasesEveryEntry(): void {
		$context = new RecordingRegistrationContext();
		ServiceRegistrar::register(context: $context);
		$aliases = array_column($context->aliases, 'target', 'alias');

		$this->assertNotSame([], CoreServiceBindings::bindings());
		$this->assertSame(CoreServiceBindings::bindings(), array_intersect_key($aliases, CoreServiceBindings::bindings()));
	}//end testServiceRegistrarAliasesEveryEntry()

	/**
	 * Each class implements the interface it is bound under.
	 *
	 * @return void
	 */
	public function testEveryInterfaceIsImplementedByItsClass(): void {
		foreach (CoreServiceBindings::bindings() as $interface => $class) {
			$this->assertTrue((new ReflectionClass($class))->implementsInterface($interface), $class . ' implements ' . $interface);
		}
	}//end testEveryInterfaceIsImplementedByItsClass()

	/**
	 * The app registers each Core id exactly once, as an alias of its class, so it resolves to that class's shared instance.
	 *
	 * @return void
	 */
	public function testTheAppBindsEveryIdOnceToItsClass(): void {
		$context = new RecordingRegistrationContext();
		(new ReflectionClass(Application::class))->newInstanceWithoutConstructor()->register($context);

		foreach (CoreServiceBindings::bindings() as $interface => $class) {
			$targets = array_column(array_filter($context->aliases, static fn (array $alias): bool => $alias['alias'] === $interface), 'target');
			$this->assertSame([$class], $targets, $interface . ' is aliased once, to ' . $class);
			$this->assertNotContains($interface, $context->services, $interface . ' has no factory of its own');
		}
	}//end testTheAppBindsEveryIdOnceToItsClass()

	/**
	 * ContractBindings registers none of the Core entries again.
	 *
	 * @return void
	 */
	public function testContractBindingsDoesNotRegisterThemAgain(): void {
		$context = new RecordingRegistrationContext();
		ContractBindings::register(context: $context);
		$aliases = array_column($context->aliases, 'target', 'alias');

		$this->assertSame([], array_intersect_key($aliases, CoreServiceBindings::bindings()));
	}//end testContractBindingsDoesNotRegisterThemAgain()

	/**
	 * The Core filter-placeholders port and the resolver contract resolve to the same
	 * resolver, so the aggregation runner resolves exactly what it did; the property
	 * search profile keeps its Kernel contract. All three are bound by Core.
	 *
	 * @return void
	 */
	public function testThePlaceholdersAndTheSearchProfileAreBoundByCore(): void {
		$this->assertSame(PlaceholderResolver::class, CoreServiceBindings::bindings()[FilterPlaceholdersInterface::class]);
		$this->assertSame(PlaceholderResolver::class, CoreServiceBindings::bindings()[PlaceholderResolverInterface::class]);
		$this->assertSame(PropertySearchProfile::class, CoreServiceBindings::bindings()[PropertySearchProfileInterface::class]);
		$this->assertTrue(is_subclass_of(PlaceholderResolverInterface::class, FilterPlaceholdersInterface::class));
	}//end testThePlaceholdersAndTheSearchProfileAreBoundByCore()

	/**
	 * The semantic provider port the integrations capability reads is the Core catalogue itself,
	 * so the capability and the cache listener share one instance.
	 *
	 * @return void
	 */
	public function testTheSemanticProvidersPortIsTheCatalogue(): void {
		$this->assertSame(SemanticProviderCatalogue::class, CoreServiceBindings::bindings()[SemanticProvidersInterface::class]);
		$this->assertTrue(is_subclass_of(SemanticProviderCatalogue::class, SemanticProvidersInterface::class));
	}//end testTheSemanticProvidersPortIsTheCatalogue()

	/**
	 * The delegation verdict port the flows read is the Core delegation service itself,
	 * so a flow and the delegation API answer from one resolver.
	 *
	 * @return void
	 */
	public function testTheDelegationVerdictsPortIsTheDelegationService(): void {
		$port    = \OCA\OpenRegister\Kernel\Contracts\Core\DelegationVerdictsInterface::class;
		$service = \OCA\OpenRegister\Service\Delegation\DelegationService::class;

		$this->assertSame(expected: $service, actual: CoreServiceBindings::bindings()[$port]);
		$this->assertTrue(condition: is_subclass_of(object_or_class: $service, class: $port));
	}//end testTheDelegationVerdictsPortIsTheDelegationService()

	/**
	 * The map binds only classes that count to Core in scripts/component-map.csv.
	 *
	 * @return void
	 */
	public function testEveryClassCountsToCore(): void {
		[$files, $dirs] = $this->csvRows();
		$elsewhere      = [];
		foreach (CoreServiceBindings::bindings() as $class) {
			$path = 'lib/' . str_replace('\\', '/', substr($class, strlen('OCA\\OpenRegister\\'))) . '.php';
			$area = $files[$path] ?? $this->directoryArea(path: $path, dirs: $dirs);
			if ($area !== 'Core') {
				$elsewhere[] = $class . ' counts to ' . $area;
			}
		}

		$this->assertSame([], $elsewhere);
	}//end testEveryClassCountsToCore()

	/**
	 * The csv rows: [file rows, directory rows], each `lib/...` path => component.
	 *
	 * @return array{0: array<string, string>, 1: array<string, string>}
	 */
	private function csvRows(): array {
		$handle = fopen(self::ROOT . '/scripts/component-map.csv', 'r');
		$this->assertNotFalse($handle);
		$header = (array) fgetcsv($handle, null, ',', '"', '');
		$files  = [];
		$dirs   = [];
		while (($line = fgetcsv($handle, null, ',', '"', '')) !== false) {
			if ($line === [null]) {
				continue;
			}

			$row  = array_combine($header, $line);
			$path = 'lib/' . trim((string) $row['file']);
			if (str_ends_with($path, '/') === true) {
				$dirs[rtrim($path, '/')] = trim((string) $row['component']);
				continue;
			}

			$files[$path] = trim((string) $row['component']);
		}

		fclose($handle);
		return [$files, $dirs];
	}//end csvRows()

	/**
	 * The component of the deepest directory row above a path.
	 *
	 * @param string                $path The `lib/...` path.
	 * @param array<string, string> $dirs Directory rows.
	 *
	 * @return string
	 */
	private function directoryArea(string $path, array $dirs): string {
		$directory = dirname($path);
		while ($directory !== 'lib' && $directory !== '.') {
			if (isset($dirs[$directory]) === true) {
				return $dirs[$directory];
			}

			$directory = dirname($directory);
		}

		return 'no row';
	}//end directoryArea()

	/**
	 * The map is read from the JSON file beside the class, and every pair names an interface and a class that exist.
	 *
	 * @return void
	 */
	public function testTheMapIsReadFromItsJsonFile(): void {
		$file = (string) file_get_contents(filename: CoreServiceBindings::MAP_FILE);
		$map  = json_decode(json: $file, associative: true, depth: 2, flags: JSON_THROW_ON_ERROR);

		$this->assertSame(expected: $map, actual: CoreServiceBindings::bindings());
		foreach (CoreServiceBindings::bindings() as $interface => $class) {
			$this->assertTrue(condition: interface_exists(interface: $interface), message: $interface . ' is an interface');
			$this->assertTrue(condition: class_exists(class: $class), message: $class . ' is a class');
		}
	}//end testTheMapIsReadFromItsJsonFile()
}//end class
