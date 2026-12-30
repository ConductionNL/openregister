<?php

/**
 * ObjectCopyIncoming: only a property that holds a list is searched for a reference, never `@self`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\ObjectCopyIncoming;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\Object\ObjectCopyIncoming::class)]
final class ObjectCopyIncomingPropertyListTest extends TestCase {

	/**
	 * Whether a field is a property list.
	 *
	 * @param string $property The field name.
	 * @param mixed  $value    The value.
	 *
	 * @return bool
	 */
	private static function isPropertyList(string $property, mixed $value): bool {
		return (new ReflectionMethod(ObjectCopyIncoming::class, 'isPropertyList'))->invoke(null, $property, $value);
	}//end isPropertyList()

	/**
	 * A list under a property name is a property list, an empty list included.
	 *
	 * @return void
	 */
	public function testAListUnderAPropertyIsOne(): void {
		self::assertTrue(self::isPropertyList('members', ['u-1', 'u-2']));
		self::assertTrue(self::isPropertyList('members', []));
	}//end testAListUnderAPropertyIsOne()

	/**
	 * The envelope, a map, and a scalar are not.
	 *
	 * @return void
	 */
	public function testTheEnvelopeAMapAndAScalarAreNot(): void {
		self::assertFalse(self::isPropertyList('@self', ['u-1']));
		self::assertFalse(self::isPropertyList('owner', ['id' => 'u-1']));
		self::assertFalse(self::isPropertyList('owner', 'u-1'));
	}//end testTheEnvelopeAMapAndAScalarAreNot()
}//end class
