<?php

/**
 * The Db binding map lives in DbWiring, and the other areas bind without naming DbRegistrar.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\DbWiring;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Db\DbWiring
 * @covers \OCA\OpenRegister\Db\DbRegistrar
 */
final class DbWiringTest extends TestCase {

	/**
	 * The registrars of other areas that used to bind through DbRegistrar::bind().
	 */
	private const AREA_REGISTRARS = [
		'lib/Db/ComplianceMapperRegistrar.php',
		'lib/Db/ConfigurationMapperRegistrar.php',
		'lib/Db/FilesMapperRegistrar.php',
		'lib/Db/IntegrationsMapperRegistrar.php',
		'lib/Db/PlatformMapperRegistrar.php',
		'lib/Db/ProcessesMapperRegistrar.php',
		'lib/Service/ComplianceServiceRegistrar.php',
		'lib/Service/NotificationsServiceRegistrar.php',
		'lib/Service/PlatformServiceRegistrar.php',
	];

	/**
	 * DbRegistrar's map is DbWiring's map, entry for entry.
	 *
	 * @return void
	 */
	public function testTheRegistrarMapIsTheWiringMap(): void {
		$this->assertGreaterThan(50, count(DbWiring::BINDINGS));
		$this->assertSame(DbWiring::BINDINGS, DbRegistrar::BINDINGS);
	}//end testTheRegistrarMapIsTheWiringMap()

	/**
	 * Register aliases every interface of DbWiring's map to its class.
	 *
	 * @return void
	 */
	public function testRegisterAliasesTheWiringMap(): void {
		$context = new RecordingRegistrationContext();

		DbRegistrar::register(context: $context);

		$this->assertSame(DbWiring::BINDINGS, array_column($context->aliases, 'target', 'alias'));
	}//end testRegisterAliasesTheWiringMap()

	/**
	 * Every bound target exists, and a class target implements its interface.
	 *
	 * @return void
	 */
	public function testEveryBindingResolvesToAnImplementation(): void {
		$wrong = [];
		foreach (DbWiring::BINDINGS as $interface => $target) {
			if (interface_exists($interface) === false) {
				$wrong[] = $interface . ' is no interface';
				continue;
			}

			if (interface_exists($target) === true) {
				if (is_a($target, $interface, true) === false) {
					$wrong[] = $target . ' does not extend ' . $interface;
				}

				continue;
			}

			if (class_exists($target) === false || is_a($target, $interface, true) === false) {
				$wrong[] = $target . ' does not implement ' . $interface;
			}
		}

		$this->assertSame([], $wrong);
	}//end testEveryBindingResolvesToAnImplementation()

	/**
	 * One case per other-area registrar.
	 *
	 * @return array<string, array{string}>
	 */
	public static function areaRegistrars(): array {
		$cases = [];
		foreach (self::AREA_REGISTRARS as $path) {
			$cases[$path] = [$path];
		}

		return $cases;
	}//end areaRegistrars()

	/**
	 * An area registrar aliases through the Kernel and does not name DbRegistrar.
	 *
	 * @param string $path The registrar's path, relative to the app root.
	 *
	 * @return void
	 */
	#[DataProvider('areaRegistrars')]
	public function testAnAreaRegistrarBindsWithoutNamingDbRegistrar(string $path): void {
		$source = (string) file_get_contents(__DIR__ . '/../../../' . $path);

		$this->assertDoesNotMatchRegularExpression('/\bDbRegistrar::|\\\\Db\\\\DbRegistrar;/', $source);
		$this->assertStringContainsString('(new DirectServiceAliases())->aliasAll(', $source);
	}//end testAnAreaRegistrarBindsWithoutNamingDbRegistrar()
}//end class
