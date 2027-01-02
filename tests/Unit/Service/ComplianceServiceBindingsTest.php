<?php

/**
 * Compliance binds its own service interfaces in ComplianceServiceBindings, through ComplianceServiceRegistrar.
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
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\ComplianceServiceBindings;
use OCA\OpenRegister\Service\ComplianceServiceRegistrar;
use OCA\OpenRegister\Service\ProcessesServiceBindings;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Every Compliance entry is one alias, registered once, to the same class as before.
 */
#[CoversNothing]
final class ComplianceServiceBindingsTest extends TestCase {

	/**
	 * The app root.
	 *
	 * @var string
	 */
	private const ROOT = __DIR__ . '/../../..';

	/**
	 * The map is read from the JSON file beside the class, one pair per interface.
	 *
	 * A JSON object keeps only the last of two equal keys, so a duplicated
	 * interface would drop a binding without an error; the raw file is counted.
	 *
	 * @return void
	 */
	public function testTheMapIsReadFromItsJsonFile(): void {
		$raw     = (string) file_get_contents(filename: ComplianceServiceBindings::MAP_FILE);
		$decoded = json_decode(json: $raw, associative: true, depth: 2, flags: JSON_THROW_ON_ERROR);

		$this->assertSame(expected: $decoded, actual: ComplianceServiceBindings::bindings());
		$this->assertSame(expected: count(value: $decoded), actual: preg_match_all(pattern: '/^\s*"[^"]+":\s*"/m', subject: $raw));
		foreach ($decoded as $interface => $class) {
			$this->assertTrue(condition: interface_exists(interface: $interface) || class_exists(class: $interface), message: $interface . ' exists');
			$this->assertTrue(condition: class_exists(class: $class), message: $class . ' exists');
		}
	}//end testTheMapIsReadFromItsJsonFile()

	/**
	 * The registrar serves the same map as the bindings class.
	 *
	 * @return void
	 */
	public function testTheRegistrarServesTheSameMap(): void {
		$this->assertSame(ComplianceServiceBindings::bindings(), ComplianceServiceRegistrar::bindings());
	}//end testTheRegistrarServesTheSameMap()

	/**
	 * ComplianceServiceRegistrar aliases every entry of the Compliance map.
	 *
	 * @return void
	 */
	public function testComplianceServiceRegistrarAliasesEveryEntry(): void {
		$context = new RecordingRegistrationContext();
		ComplianceServiceRegistrar::register(context: $context);
		$aliases = array_column($context->aliases, 'target', 'alias');

		$this->assertNotSame([], ComplianceServiceBindings::bindings());
		$this->assertSame(ComplianceServiceBindings::bindings(), array_intersect_key($aliases, ComplianceServiceBindings::bindings()));
	}//end testComplianceServiceRegistrarAliasesEveryEntry()

	/**
	 * Each class implements the interface it is bound under.
	 *
	 * @return void
	 */
	public function testEveryInterfaceIsImplementedByItsClass(): void {
		foreach (ComplianceServiceBindings::bindings() as $interface => $class) {
			$this->assertTrue((new ReflectionClass($class))->implementsInterface($interface), $class . ' implements ' . $interface);
		}
	}//end testEveryInterfaceIsImplementedByItsClass()

	/**
	 * The app registers each Compliance id exactly once, as an alias of its class, so it resolves to that class's shared instance.
	 *
	 * @return void
	 */
	public function testTheAppBindsEveryIdOnceToItsClass(): void {
		$context = new RecordingRegistrationContext();
		(new ReflectionClass(Application::class))->newInstanceWithoutConstructor()->register($context);

		foreach (ComplianceServiceBindings::bindings() as $interface => $class) {
			$targets = array_column(array_filter($context->aliases, static fn (array $alias): bool => $alias['alias'] === $interface), 'target');
			$this->assertSame([$class], $targets, $interface . ' is aliased once, to ' . $class);
			$this->assertNotContains($interface, $context->services, $interface . ' has no factory of its own');
		}
	}//end testTheAppBindsEveryIdOnceToItsClass()

	/**
	 * ContractBindings registers none of the Compliance entries again.
	 *
	 * @return void
	 */
	public function testContractBindingsDoesNotRegisterThemAgain(): void {
		$context = new RecordingRegistrationContext();
		ContractBindings::register(context: $context);
		$aliases = array_column($context->aliases, 'target', 'alias');

		$this->assertSame([], array_intersect_key($aliases, ComplianceServiceBindings::bindings()));
	}//end testContractBindingsDoesNotRegisterThemAgain()

	/**
	 * The map binds only classes that count to Compliance in scripts/component-map.csv.
	 *
	 * @return void
	 */
	public function testEveryClassCountsToCompliance(): void {
		[$files, $dirs] = $this->csvRows();
		$elsewhere      = [];
		foreach (ComplianceServiceBindings::bindings() as $class) {
			$path = 'lib/' . str_replace('\\', '/', substr($class, strlen('OCA\\OpenRegister\\'))) . '.php';
			$area = $files[$path] ?? $this->directoryArea(path: $path, dirs: $dirs);
			if ($area !== 'Compliance') {
				$elsewhere[] = $class . ' counts to ' . $area;
			}
		}

		$this->assertSame([], $elsewhere);
	}//end testEveryClassCountsToCompliance()

	/**
	 * No other service map lists a Compliance id, so the union of bound ids is the same set as before the move.
	 *
	 * @return void
	 */
	public function testNoOtherServiceMapListsAComplianceId(): void {
		$others = (ContractBindings::bindings() + CoreServiceBindings::BINDINGS + ProcessesServiceBindings::bindings());

		$this->assertSame([], array_intersect_key(ComplianceServiceBindings::bindings(), $others));
	}//end testNoOtherServiceMapListsAComplianceId()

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
}//end class
