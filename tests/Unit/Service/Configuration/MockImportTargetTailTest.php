<?php

/**
 * Tail tests for MockImportTarget: a mock configuration that ships no schema map.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Configuration\MockImportTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Registers found, schemas not a map: the target resolves with no schemas and nothing missing.
 */
#[CoversClass(MockImportTarget::class)]
#[UsesClass(Register::class)]
final class MockImportTargetTailTest extends TestCase {

	/**
	 * A scalar `components.schemas` yields no schemas and asks the schema mapper nothing.
	 *
	 * @return void
	 */
	public function testScalarSchemasResolveToNone(): void {
		$register = new Register();
		$register->setSlug('zaken');
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->willReturn($register);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->expects($this->never())->method($this->anything());

		$resolved = (new MockImportTarget($registers, $schemas))->resolve(
			['x-openregister' => ['type' => 'mock'], 'components' => ['registers' => ['Zaken' => []], 'schemas' => 'broken']]
		);

		$this->assertSame(['registers' => ['zaken' => $register], 'schemas' => [], 'missing' => []], $resolved);
	}//end testScalarSchemasResolveToNone()
}//end class
