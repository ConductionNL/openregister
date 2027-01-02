<?php

/**
 * Unit tests for CaseTokenTarget: what a case token is bound to.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/integration-leaf-foundation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\CaseTokenTarget;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class CaseTokenTargetTest extends TestCase
{

	public function testOnlyTheObjectUuidIsRequiredAndTheRestIsUnset(): void {
		$target = new CaseTokenTarget(objectUuid: 'f3a1');

		$this->assertSame('f3a1', $target->objectUuid);
		$this->assertNull($target->registerId);
		$this->assertNull($target->schemaId);
		$this->assertNull($target->label);
	}

	public function testItCarriesTheRegisterSchemaAndLabelItWasGiven(): void {
		$target = new CaseTokenTarget(objectUuid: 'f3a1', registerId: 7, schemaId: 12, label: 'Complaint 2026-14');

		$this->assertSame(7, $target->registerId);
		$this->assertSame(12, $target->schemaId);
		$this->assertSame('Complaint 2026-14', $target->label);
	}

	public function testATargetCannotBeRebound(): void {
		$target = new CaseTokenTarget(objectUuid: 'f3a1');

		$this->assertTrue((new ReflectionProperty($target, 'objectUuid'))->isReadOnly());

		$this->expectException(\Error::class);
		$target->objectUuid = 'other';
	}
}
