<?php

/**
 * Unit tests for ObjectActionDefinition::refusals() over a malformed lifecycle block.
 *
 * A lifecycle that is not a map is read as no lifecycle at all: the refusals are
 * the same as for a schema that declares none, rather than a type error.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionDeclarationReader;
use OCA\OpenRegister\Service\ObjectAction\SchemaRules;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionElevation;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionEntry;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObjectActionDefinition::class)]
#[UsesClass(ObjectActionShape::class)]
#[UsesClass(ObjectActionEntry::class)]
#[UsesClass(ObjectActionElevation::class)]
#[UsesClass(ObjectActionDeclarationReader::class)]
#[UsesClass(SchemaRules::class)]
final class ObjectActionDefinitionTailTest extends TestCase {

	public function testANonMapLifecycleIsReadAsNoLifecycle(): void {
		$this->assertSame([], ObjectActionDefinition::refusals(['x-openregister-lifecycle' => 'draft->final']));
	}//end testANonMapLifecycleIsReadAsNoLifecycle()

	public function testANonMapLifecycleRefusesWhatAnAbsentOneRefuses(): void {
		$actions = ['publish' => ['name' => 'Publish', 'steps' => [['config' => []]]]];

		$malformed = ObjectActionDefinition::refusals(['x-openregister-lifecycle' => 42, 'x-openregister-action' => $actions]);

		$this->assertNotSame([], $malformed);
		$this->assertSame(ObjectActionDefinition::refusals(['x-openregister-action' => $actions]), $malformed);
	}//end testANonMapLifecycleRefusesWhatAnAbsentOneRefuses()
}//end class
