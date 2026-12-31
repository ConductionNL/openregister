<?php

/**
 * The anonymisation, subject-export and RBAC interfaces lane E17 added are bound and implemented.
 *
 * Each interface here was added next to a class that a lib file in another
 * component named directly. The outside caller now types against the
 * interface; the component's registrar aliases it to the same class, so every
 * caller still gets the one shared instance. A missing alias is a runtime 500
 * that no other unit test sees, so this test pins the binding and the
 * implementation.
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

use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendService;
use OCA\OpenRegister\Service\Anonymisation\AnonymiserRequestInterface;
use OCA\OpenRegister\Service\ComplianceServiceBindings;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Gdpr\Export\SubjectExportAssemblerInterface;
use OCA\OpenRegister\Service\Gdpr\Export\SubjectExportService;
use OCA\OpenRegister\Service\Rbac\DerivedGrantLoginInterface;
use OCA\OpenRegister\Service\Rbac\DerivedGrantStore;
use OCA\OpenRegister\Service\Rbac\ViewerReachCheckInterface;
use OCA\OpenRegister\Service\Rbac\ViewerReachResolver;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class E17AccessInterfaceBindingsTest extends TestCase {

	/**
	 * Interface => [the class it is bound to, the registrar that binds it].
	 *
	 * @var array<class-string, array{class-string, class-string}>
	 */
	private const BINDINGS = [
		AnonymiserRequestInterface::class => [AnonymisationBackendService::class, ComplianceServiceBindings::class],
		DerivedGrantLoginInterface::class => [DerivedGrantStore::class, CoreServiceBindings::class],
		SubjectExportAssemblerInterface::class => [SubjectExportService::class, ComplianceServiceBindings::class],
		ViewerReachCheckInterface::class => [ViewerReachResolver::class, CoreServiceBindings::class],
	];

	/**
	 * One case per interface.
	 *
	 * @return array<string, array{class-string, class-string, class-string}>
	 */
	public static function bindings(): array {
		$cases = [];
		foreach (self::BINDINGS as $interface => [$class, $registrar]) {
			$cases[$interface] = [$interface, $class, $registrar];
		}

		return $cases;
	}//end bindings()

	/**
	 * The class implements the interface.
	 *
	 * @param class-string $interface The interface.
	 * @param class-string $class     The class it is bound to.
	 *
	 * @return void
	 */
	#[DataProvider('bindings')]
	public function testTheClassImplementsTheInterface(string $interface, string $class, string $registrar): void {
		$this->assertTrue(interface_exists($interface), $interface . ' exists');
		$this->assertTrue(is_subclass_of($class, $interface), $class . ' implements ' . $interface);
	}//end testTheClassImplementsTheInterface()

	/**
	 * The registrar binds the interface to the class.
	 *
	 * @param class-string $interface The interface.
	 * @param class-string $class     The class it is bound to.
	 * @param class-string $registrar The registrar of the class's component.
	 *
	 * @return void
	 */
	#[DataProvider('bindings')]
	public function testTheRegistrarBindsTheInterface(string $interface, string $class, string $registrar): void {
		$this->assertSame($class, \OCA\OpenRegister\Tests\Unit\BindingMapOf::of($registrar)[$interface] ?? null, $interface . ' is bound in ' . $registrar);
	}//end testTheRegistrarBindsTheInterface()
}//end class
