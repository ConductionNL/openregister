<?php

/**
 * Tail tests for UnenforcedRbacDeclarations: properties that are not a map.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Service\Configuration\UnenforcedRbacDeclarations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A schema-level keyword is still warned about when `properties` cannot be read.
 */
#[CoversClass(UnenforcedRbacDeclarations::class)]
final class UnenforcedRbacDeclarationsTailTest extends TestCase {

	/**
	 * Scalar properties: only the schema itself is named.
	 *
	 * @return void
	 */
	public function testScalarPropertiesNameOnlyTheSchema(): void {
		$warning = (new UnenforcedRbacDeclarations())->warning(
			['slug' => 'zaak', UnenforcedRbacDeclarations::KEYWORD => [], 'authorization' => ['read' => ['x']], 'properties' => 'broken']
		);

		$this->assertSame('zaak', $warning['schema']);
		$this->assertCount(1, $warning['messages']);
		$this->assertStringContainsString('on the schema is not enforced', $warning['messages'][0]);
	}//end testScalarPropertiesNameOnlyTheSchema()
}//end class
