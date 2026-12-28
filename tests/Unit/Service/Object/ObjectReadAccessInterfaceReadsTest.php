<?php

/**
 * ObjectReadAccessInterface carries the two reads the object history asks of ObjectReadAccess.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Object\ObjectReadAccess;
use OCA\OpenRegister\Service\Object\ObjectReadAccessInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The interface declares readableUnlogged() and readableOrAmbiguous() with the class's own signatures.
 */
class ObjectReadAccessInterfaceReadsTest extends TestCase {

	public function testTheInterfaceIsBoundToObjectReadAccess(): void {
		$this->assertSame(ObjectReadAccess::class, CoreServiceBindings::bindings()[ObjectReadAccessInterface::class] ?? null);
		$this->assertTrue(is_subclass_of(ObjectReadAccess::class, ObjectReadAccessInterface::class));
	}//end testTheInterfaceIsBoundToObjectReadAccess()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function reads(): array {
		return ['unlogged' => ['readableUnlogged'], 'or ambiguous' => ['readableOrAmbiguous']];
	}//end reads()

	#[DataProvider('reads')]
	public function testTheReadIsDeclaredAsTheClassDeclaresIt(string $method): void {
		$port  = new ReflectionMethod(ObjectReadAccessInterface::class, $method);
		$class = new ReflectionMethod(ObjectReadAccess::class, $method);

		$this->assertSame((string)$class->getReturnType(), (string)$port->getReturnType());
		$this->assertSame(
			array_map(static fn ($p): string => $p->getName() . ':' . $p->getType(), $class->getParameters()),
			array_map(static fn ($p): string => $p->getName() . ':' . $p->getType(), $port->getParameters())
		);
	}//end testTheReadIsDeclaredAsTheClassDeclaresIt()
}//end class
