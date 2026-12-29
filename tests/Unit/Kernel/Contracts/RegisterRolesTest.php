<?php

/**
 * The role interfaces RegisterInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Kernel\Contracts\RegisterInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterLanguagesInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaListInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The split keeps the whole RegisterInterface: both roles are extended, implemented by Register, and no method is lost.
 */
final class RegisterRolesTest extends TestCase {

	private const ROLES = [
		RegisterSchemaListInterface::class => ['addSchemaId', 'getSchemas', 'listsSchema', 'setSchemas'],
		RegisterLanguagesInterface::class  => ['getDefaultLanguage', 'hasLanguage'],
	];

	public function testRegisterInterfaceExtendsEveryRoleAndRegisterImplementsIt(): void {
		foreach (array_keys(self::ROLES) as $role) {
			$this->assertContains($role, class_implements(RegisterInterface::class));
			$this->assertContains($role, class_implements(Register::class));
		}
	}

	public function testEachRoleDeclaresOnlyItsOwnMethods(): void {
		foreach (self::ROLES as $role => $methods) {
			$names = array_map(
				static fn (ReflectionMethod $method): string => $method->getName(),
				(new ReflectionClass($role))->getMethods()
			);
			sort($names);
			$this->assertSame($methods, $names, $role);
		}
	}

	public function testRegisterInterfaceStillOffersEveryMethodAndDeclaresSevenItself(): void {
		$port  = new ReflectionClass(RegisterInterface::class);
		$own   = array_filter(
			$port->getMethods(),
			static fn (ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === RegisterInterface::class
		);
		$names = array_map(static fn (ReflectionMethod $method): string => $method->getName(), $port->getMethods());

		$this->assertCount(7, $own);
		foreach (self::ROLES as $methods) {
			foreach ($methods as $method) {
				$this->assertContains($method, $names);
			}
		}
	}

	public function testARegisterUsedThroughTheSchemaListRoleKeepsItsSchemas(): void {
		$list = $this->schemaList(register: new Register());

		$this->assertTrue($list->addSchemaId(7));
		$this->assertFalse($list->addSchemaId(7));
		$this->assertTrue($list->listsSchema(7));
		$this->assertFalse($list->listsSchema(8));
	}

	public function testARegisterUsedThroughTheLanguagesRoleAnswersItsDefault(): void {
		$register = new Register();
		$register->setLanguages(['en', 'nl']);
		$languages = $this->languages(register: $register);

		$this->assertSame('en', $languages->getDefaultLanguage());
		$this->assertTrue($languages->hasLanguage('nl'));
		$this->assertFalse($languages->hasLanguage('de'));
	}

	/**
	 * The register as its schema-list role only.
	 *
	 * @param RegisterSchemaListInterface $register The register.
	 *
	 * @return RegisterSchemaListInterface The same register.
	 */
	private function schemaList(RegisterSchemaListInterface $register): RegisterSchemaListInterface {
		return $register;
	}

	/**
	 * The register as its languages role only.
	 *
	 * @param RegisterLanguagesInterface $register The register.
	 *
	 * @return RegisterLanguagesInterface The same register.
	 */
	private function languages(RegisterLanguagesInterface $register): RegisterLanguagesInterface {
		return $register;
	}
}
