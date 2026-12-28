<?php

/**
 * The role interfaces ObjectWriterInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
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

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\BackgroundJob\FlowRunRecoveryServices;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectRunLocksInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSchemaValidatorInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Listener\FlowRunLockReleaseListener;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Object\ObjectWrites;
use OCA\OpenRegister\Service\Settings\ValidationOperationsHandler;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * The split keeps the whole ObjectWriterInterface port: both roles are extended, bound to ObjectWrites, and no method is lost.
 */
final class ObjectWriterRolesTest extends TestCase {

	private const ROLES = [
		ObjectRunLocksInterface::class        => ['releaseRunLocks', 'sweepOrphanedRunLocks'],
		ObjectSchemaValidatorInterface::class => ['generateErrorMessage', 'validate'],
	];

	public function testThePortExtendsEveryRoleAndObjectWritesImplementsIt(): void {
		foreach (array_keys(self::ROLES) as $role) {
			$this->assertContains($role, class_implements(ObjectWriterInterface::class));
			$this->assertContains($role, class_implements(ObjectWrites::class));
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

	public function testThePortStillOffersEveryWriteMethodAndDeclaresSixItself(): void {
		$port  = new ReflectionClass(ObjectWriterInterface::class);
		$own   = array_filter(
			$port->getMethods(),
			static fn (ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === ObjectWriterInterface::class
		);
		$names = array_map(static fn (ReflectionMethod $method): string => $method->getName(), $port->getMethods());

		$this->assertCount(10, $names);
		$this->assertCount(6, $own);
		foreach (self::ROLES as $methods) {
			foreach ($methods as $method) {
				$this->assertContains($method, $names);
			}
		}
	}

	public function testEveryRoleIsBoundToObjectWrites(): void {
		foreach (array_keys(self::ROLES) as $role) {
			$this->assertSame(ObjectWrites::class, CoreServiceBindings::bindings()[$role] ?? null, $role);
		}
	}

	public function testTheRunLockCallersDependOnTheRunLockRoleOnly(): void {
		$this->assertSame(ObjectRunLocksInterface::class, $this->parameterType(FlowRunLockReleaseListener::class, 'locks'));
		$this->assertSame(ObjectRunLocksInterface::class, $this->parameterType(FlowRunRecoveryServices::class, 'locks'));
	}

	public function testTheValidationHandlerDependsOnTheValidatorRoleOnly(): void {
		$this->assertSame(ObjectSchemaValidatorInterface::class, $this->parameterType(ValidationOperationsHandler::class, 'validateHandler'));
	}

	/**
	 * The declared type of one constructor parameter.
	 *
	 * @param class-string $class     The class.
	 * @param string       $parameter The parameter name.
	 *
	 * @return string The type name.
	 */
	private function parameterType(string $class, string $parameter): string {
		foreach ((new ReflectionClass($class))->getConstructor()->getParameters() as $candidate) {
			if ($candidate->getName() === $parameter) {
				$type = $candidate->getType();
				$this->assertInstanceOf(ReflectionNamedType::class, $type);
				return $type->getName();
			}
		}

		$this->fail($class . ' has no constructor parameter $' . $parameter);
	}
}
