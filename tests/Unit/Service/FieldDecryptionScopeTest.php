<?php

/**
 * FieldDecryptionScope: the schema and failure mode a field is decrypted under, and the property it is read for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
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


use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\FieldDecryptionScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/field-level-encryption/spec.md#requirement-authorized-reads-are-decrypted-unauthorized-reads-never-see-ciphertext
 */
#[CoversClass(\OCA\OpenRegister\Service\FieldDecryptionScope::class)]
class FieldDecryptionScopeTest extends TestCase {

	public function testPropertyIsEmptyUntilGiven(): void {
		$schema = new Schema();
		$scope  = new FieldDecryptionScope($schema, true);

		$this->assertSame('', $scope->property());
		$this->assertSame($schema, $scope->schema);
		$this->assertTrue($scope->throwOnFailure);
	}

	public function testForPropertyReturnsACopyAndKeepsTheRest(): void {
		$schema = new Schema();
		$scope  = new FieldDecryptionScope($schema, false);
		$copy   = $scope->forProperty('bsn');

		$this->assertNotSame($scope, $copy);
		$this->assertSame('bsn', $copy->property());
		$this->assertSame('', $scope->property());
		$this->assertSame($schema, $copy->schema);
		$this->assertFalse($copy->throwOnFailure);
	}
}
