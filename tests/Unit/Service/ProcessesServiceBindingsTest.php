<?php

/**
 * Processes binds its own service interfaces in ProcessesServiceBindings, through ProcessesServiceRegistrar.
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
use OCA\OpenRegister\Service\ComplianceServiceBindings;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\ProcessesServiceBindings;
use OCA\OpenRegister\Service\ProcessesServiceRegistrar;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Every Processes entry is one alias, registered once, to the same class as before.
 */
#[CoversNothing]
final class ProcessesServiceBindingsTest extends TestCase {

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
		$raw     = (string) file_get_contents(filename: ProcessesServiceBindings::MAP_FILE);
		$decoded = json_decode(json: $raw, associative: true, depth: 2, flags: JSON_THROW_ON_ERROR);

		$this->assertSame(expected: $decoded, actual: ProcessesServiceBindings::bindings());
		$this->assertSame(expected: ProcessesServiceBindings::bindings(), actual: ProcessesServiceBindings::bindings());
		$this->assertSame(expected: count(value: $decoded), actual: preg_match_all(pattern: '/^\s*"[^"]+":\s*"/m', subject: $raw));
		foreach ($decoded as $interface => $class) {
			$this->assertTrue(condition: interface_exists(interface: $interface) || class_exists(class: $interface), message: $interface . ' exists');
			$this->assertTrue(condition: class_exists(class: $class), message: $class . ' exists');
		}
	}//end testTheMapIsReadFromItsJsonFile()

	/**
	 * ProcessesServiceRegistrar aliases every entry of the Processes map.
	 *
	 * @return void
	 */
	public function testProcessesServiceRegistrarAliasesEveryEntry(): void {
		$context = new RecordingRegistrationContext();
		ProcessesServiceRegistrar::register(context: $context);
		$aliases = array_column($context->aliases, 'target', 'alias');

		$this->assertNotSame([], ProcessesServiceBindings::bindings());
		$this->assertSame(ProcessesServiceBindings::bindings(), array_intersect_key($aliases, ProcessesServiceBindings::bindings()));
	}//end testProcessesServiceRegistrarAliasesEveryEntry()

	/**
	 * Every role of FlowServiceInterface resolves to FlowService, so an app that asks for one role
	 * (integriq asks for FlowCatalogueInterface to find a webhook flow) gets the flow service.
	 * @return void
	 */
	public function testEveryFlowServiceRoleIsBoundToTheFlowService(): void {
		foreach ((new ReflectionClass(\OCA\OpenRegister\Service\Flow\FlowServiceInterface::class))->getInterfaceNames() as $role) {
			$this->assertSame(
				expected: \OCA\OpenRegister\Service\Flow\FlowService::class,
				actual: ProcessesServiceBindings::bindings()[$role] ?? null,
				message: $role . ' is not bound, so the container cannot resolve it.'
			);
		}
	}//end testEveryFlowServiceRoleIsBoundToTheFlowService()

	/**
	 * Each class implements the interface it is bound under.
	 *
	 * @return void
	 */
	public function testEveryInterfaceIsImplementedByItsClass(): void {
		foreach (ProcessesServiceBindings::bindings() as $interface => $class) {
			$this->assertTrue((new ReflectionClass($class))->implementsInterface($interface), $class . ' implements ' . $interface);
		}
	}//end testEveryInterfaceIsImplementedByItsClass()

	/**
	 * The app registers each Processes id exactly once, as an alias of its class, so it resolves to that class's shared instance.
	 *
	 * @return void
	 */
	public function testTheAppBindsEveryIdOnceToItsClass(): void {
		$context = new RecordingRegistrationContext();
		(new ReflectionClass(Application::class))->newInstanceWithoutConstructor()->register($context);

		foreach (ProcessesServiceBindings::bindings() as $interface => $class) {
			$targets = array_column(array_filter($context->aliases, static fn (array $alias): bool => $alias['alias'] === $interface), 'target');
			$this->assertSame([$class], $targets, $interface . ' is aliased once, to ' . $class);
			$this->assertNotContains($interface, $context->services, $interface . ' has no factory of its own');
		}
	}//end testTheAppBindsEveryIdOnceToItsClass()

	/**
	 * ContractBindings registers none of the Processes entries again.
	 *
	 * @return void
	 */
	public function testContractBindingsDoesNotRegisterThemAgain(): void {
		$context = new RecordingRegistrationContext();
		ContractBindings::register(context: $context);
		$aliases = array_column($context->aliases, 'target', 'alias');

		$this->assertSame([], array_intersect_key($aliases, ProcessesServiceBindings::bindings()));
	}//end testContractBindingsDoesNotRegisterThemAgain()

	/**
	 * The map binds only classes that count to Processes in scripts/component-map.csv.
	 *
	 * @return void
	 */
	public function testEveryClassCountsToProcesses(): void {
		[$files, $dirs] = $this->csvRows();
		$elsewhere      = [];
		foreach (ProcessesServiceBindings::bindings() as $class) {
			$path = 'lib/' . str_replace('\\', '/', substr($class, strlen('OCA\\OpenRegister\\'))) . '.php';
			$area = $files[$path] ?? $this->directoryArea(path: $path, dirs: $dirs);
			if ($area !== 'Processes') {
				$elsewhere[] = $class . ' counts to ' . $area;
			}
		}

		$this->assertSame([], $elsewhere);
	}//end testEveryClassCountsToProcesses()

	/**
	 * No other service map lists a Processes id, so the union of bound ids is the same set as before the move.
	 *
	 * @return void
	 */
	public function testNoOtherServiceMapListsAProcessesId(): void {
		$others = (ContractBindings::bindings() + CoreServiceBindings::BINDINGS + ComplianceServiceBindings::bindings());

		$this->assertSame([], array_intersect_key(ProcessesServiceBindings::bindings(), $others));
	}//end testNoOtherServiceMapListsAProcessesId()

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
