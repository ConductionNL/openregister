<?php

/**
 * The mapper registrars of the functional areas bind each interface once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Db\ProcessesMapperRegistrar::class)]
#[CoversClass(\OCA\OpenRegister\Db\ProcessesMapperBindings::class)]
#[CoversClass(\OCA\OpenRegister\Db\IntegrationsMapperRegistrar::class)]
#[CoversClass(\OCA\OpenRegister\Db\IntegrationsMapperBindings::class)]
#[CoversClass(\OCA\OpenRegister\Db\ComplianceMapperRegistrar::class)]
#[CoversClass(\OCA\OpenRegister\Db\ComplianceMapperBindings::class)]
#[CoversClass(\OCA\OpenRegister\Db\FilesMapperRegistrar::class)]
#[CoversClass(\OCA\OpenRegister\Db\FilesMapperBindings::class)]
#[CoversClass(\OCA\OpenRegister\Db\ConfigurationMapperRegistrar::class)]
#[CoversClass(\OCA\OpenRegister\Db\ConfigurationMapperBindings::class)]
#[CoversClass(\OCA\OpenRegister\Db\PlatformMapperRegistrar::class)]
#[CoversClass(\OCA\OpenRegister\Db\PlatformMapperBindings::class)]
#[UsesClass(\OCA\OpenRegister\Db\DbRegistrar::class)]
#[CoversClass(\OCA\OpenRegister\Db\ServiceAliases::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
final class AreaMapperRegistrarsTest extends TestCase {

	/**
	 * One case per area mapper registrar, DbRegistrar left out.
	 *
	 * @return array<string, array{class-string}>
	 */
	public static function registrars(): array {
		$cases = [];
		foreach (array_diff(DbBindingMaps::REGISTRARS, [DbRegistrar::class]) as $registrar) {
			$cases[$registrar] = [$registrar];
		}

		return $cases;
	}//end registrars()

	/**
	 * The registrar aliases exactly the bindings of its map.
	 *
	 * @param class-string $registrar The area's mapper registrar.
	 *
	 * @return void
	 */
	#[DataProvider('registrars')]
	public function testTheRegistrarAliasesEveryBindingOfItsMap(string $registrar): void {
		$context = new RecordingRegistrationContext();
		// An instance call reaches both static and instance register() methods.
		(new $registrar())->register(context: $context);

		$bindings = \OCA\OpenRegister\Tests\Unit\BindingMapOf::of($registrar);
		$this->assertNotSame([], $bindings);
		$this->assertSame($bindings, array_column($context->aliases, 'target', 'alias'));
	}//end testTheRegistrarAliasesEveryBindingOfItsMap()

	/**
	 * Every bound class is a Db class that implements its interface.
	 *
	 * @param class-string $registrar The area's mapper registrar.
	 *
	 * @return void
	 */
	#[DataProvider('registrars')]
	public function testEveryBindingIsImplementedByItsClass(string $registrar): void {
		foreach (\OCA\OpenRegister\Tests\Unit\BindingMapOf::of($registrar) as $interface => $class) {
			$this->assertStringStartsWith('OCA\\OpenRegister\\Db\\', $class);
			$this->assertTrue((new ReflectionClass($class))->implementsInterface($interface), $class . ' implements ' . $interface);
		}
	}//end testEveryBindingIsImplementedByItsClass()

	/**
	 * No interface is bound by two of the registrars.
	 *
	 * @return void
	 */
	public function testEachInterfaceIsBoundOnce(): void {
		$seen = [];
		foreach (DbBindingMaps::REGISTRARS as $registrar) {
			$keys = array_keys(\OCA\OpenRegister\Tests\Unit\BindingMapOf::of($registrar));
			$this->assertSame([], array_values(array_intersect($seen, $keys)), $registrar . ' binds an interface bound elsewhere');
			$seen = array_merge($seen, $keys);
		}
	}//end testEachInterfaceIsBoundOnce()
}//end class
