<?php

/**
 * SchemaAnnotationValidators hands out the save-time annotation validators.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Service\Hinge\HingeAnnotationValidator;
use OCA\OpenRegister\Service\Schemas\SchemaAnnotationValidators;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipAnnotationValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaAnnotationValidators::class)]
final class SchemaAnnotationValidatorsTest extends TestCase {

	public function testEachValidatorIsAFreshInstanceOfItsKind(): void {
		$this->assertInstanceOf(HingeAnnotationValidator::class, SchemaAnnotationValidators::hinge());
		$this->assertInstanceOf(SurvivorshipAnnotationValidator::class, SchemaAnnotationValidators::survivorship());
		$this->assertNotSame(SchemaAnnotationValidators::hinge(), SchemaAnnotationValidators::hinge());
	}
}
