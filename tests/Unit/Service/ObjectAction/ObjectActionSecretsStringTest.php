<?php

/**
 * ObjectActionSecrets: a held value counts as a secret string only when it is a non-empty scalar.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Service\ObjectAction\ObjectActionSecrets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\ObjectAction\ObjectActionSecrets::class)]
final class ObjectActionSecretsStringTest extends TestCase {

	/**
	 * Whether a held value is a secret string.
	 *
	 * @param mixed $value The held value.
	 *
	 * @return bool
	 */
	private static function isSecretString(mixed $value): bool {
		return (new ReflectionMethod(ObjectActionSecrets::class, 'isSecretString'))->invoke(null, $value);
	}//end isSecretString()

	/**
	 * Non-empty strings, integers and floats are secrets.
	 *
	 * @return void
	 */
	public function testNonEmptyScalarsAreSecrets(): void {
		self::assertTrue(self::isSecretString('s3cret'));
		self::assertTrue(self::isSecretString('0'));
		self::assertTrue(self::isSecretString(0));
		self::assertTrue(self::isSecretString(42));
		self::assertTrue(self::isSecretString(1.5));
	}//end testNonEmptyScalarsAreSecrets()

	/**
	 * Empty strings, booleans, null, arrays and objects are not.
	 *
	 * @return void
	 */
	public function testEverythingElseIsNoSecret(): void {
		self::assertFalse(self::isSecretString(''));
		self::assertFalse(self::isSecretString(true));
		self::assertFalse(self::isSecretString(null));
		self::assertFalse(self::isSecretString(['x']));
		self::assertFalse(self::isSecretString(new \stdClass()));
	}//end testEverythingElseIsNoSecret()
}//end class
