<?php

/**
 * Unit tests for DeclaredProviderStatus.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/app-declared-credential-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\DeclaredProviderResolver;
use OCA\OpenRegister\Service\Credential\DeclaredProviderStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The admission states keep their stored values, and the resolver's names stay aliases of them.
 */
#[CoversClass(DeclaredProviderStatus::class)]
class DeclaredProviderStatusTest extends TestCase {

	/**
	 * The stored values are part of the approval records and the API, so they never change.
	 *
	 * @return void
	 */
	public function testStatesKeepTheirStoredValues(): void {
		$this->assertSame(expected: 'admitted', actual: DeclaredProviderStatus::ADMITTED);
		$this->assertSame(expected: 'pending', actual: DeclaredProviderStatus::PENDING);
		$this->assertSame(expected: 'rejected', actual: DeclaredProviderStatus::REJECTED);
		$this->assertSame(expected: 'revoked', actual: DeclaredProviderStatus::REVOKED);
		$this->assertSame(expected: 'invalid', actual: DeclaredProviderStatus::INVALID);
		$this->assertSame(expected: 'unknown', actual: DeclaredProviderStatus::UNKNOWN);
	}//end testStatesKeepTheirStoredValues()

	/**
	 * Callers in other apps read the states through the resolver; those names must give the same values.
	 *
	 * @return void
	 */
	public function testResolverNamesAreAliases(): void {
		$this->assertSame(expected: DeclaredProviderStatus::ADMITTED, actual: DeclaredProviderResolver::STATUS_ADMITTED);
		$this->assertSame(expected: DeclaredProviderStatus::PENDING, actual: DeclaredProviderResolver::STATUS_PENDING);
		$this->assertSame(expected: DeclaredProviderStatus::REJECTED, actual: DeclaredProviderResolver::STATUS_REJECTED);
		$this->assertSame(expected: DeclaredProviderStatus::REVOKED, actual: DeclaredProviderResolver::STATUS_REVOKED);
		$this->assertSame(expected: DeclaredProviderStatus::INVALID, actual: DeclaredProviderResolver::STATUS_INVALID);
		$this->assertSame(expected: DeclaredProviderStatus::UNKNOWN, actual: DeclaredProviderResolver::STATUS_UNKNOWN);
	}//end testResolverNamesAreAliases()

	/**
	 * The class holds names only and cannot be built.
	 *
	 * @return void
	 */
	public function testIsNotInstantiable(): void {
		$constructor = (new \ReflectionClass(objectOrClass: DeclaredProviderStatus::class))->getConstructor();
		$this->assertNotNull(actual: $constructor);
		$this->assertTrue(condition: $constructor->isPrivate());
	}//end testIsNotInstantiable()
}//end class
