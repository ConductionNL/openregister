<?php

/**
 * ScopedPropertyGateTest: the save-time gate asks the governance about every scoped property, and only those.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\ScopedPropertyGate;
use OCA\OpenRegister\Service\Schemas\ScopedField;
use OCA\OpenRegister\Service\Schemas\ScopedPropertyDeclaration;
use OCA\OpenRegister\Service\Schemas\ScopedPropertyException;
use OCA\OpenRegister\Service\Schemas\ScopedPropertyGovernance;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ScopedPropertyGate::class)]
final class ScopedPropertyGateTest extends TestCase {

	private function schema(array $properties): Schema {
		$schema = new Schema();
		$schema->setProperties($properties);
		return $schema;
	}

	public function testScopedPropertiesAreTrimmedAndKeyedByName(): void {
		$schema = $this->schema([
			'a' => [ScopedPropertyDeclaration::ANNOTATION => ' team '],
			'b' => [ScopedPropertyDeclaration::ANNOTATION => '   '],
			'c' => ['type' => 'string'],
			'd' => 'not an array',
			7   => [ScopedPropertyDeclaration::ANNOTATION => 'org'],
		]);

		$this->assertSame(['a' => 'team', 7 => 'org'], ScopedPropertyGate::scopedProperties(schema: $schema));
	}

	public function testEveryScopedPropertyIsAskedBothQuestions(): void {
		$schema = $this->schema([
			'a' => [ScopedPropertyDeclaration::ANNOTATION => 'team'],
			'c' => ['type' => 'string'],
		]);
		$governance = $this->createMock(ScopedPropertyGovernance::class);
		$governance->expects($this->once())->method('assertMayAddAtScope')->with('team', 'a');
		$governance->expects($this->once())->method('assertBelowCeiling')->with(
			$schema,
			$this->callback(static fn (ScopedField $field): bool => $field->property === 'a' && $field->scope === 'team')
		);

		(new ScopedPropertyGate(governance: $governance))->assertGoverned(schema: $schema);
	}

	public function testASchemaWithoutScopesAsksNothing(): void {
		$governance = $this->createMock(ScopedPropertyGovernance::class);
		$governance->expects($this->never())->method('assertMayAddAtScope');
		$governance->expects($this->never())->method('assertBelowCeiling');

		(new ScopedPropertyGate(governance: $governance))->assertGoverned(schema: $this->schema(['c' => ['type' => 'string']]));
	}

	public function testARefusalOfTheGovernanceStopsTheSave(): void {
		$governance = $this->createMock(ScopedPropertyGovernance::class);
		$governance->method('assertMayAddAtScope')->willThrowException($this->createMock(ScopedPropertyException::class));

		$this->expectException(ScopedPropertyException::class);
		(new ScopedPropertyGate(governance: $governance))->assertGoverned(
			schema: $this->schema(['a' => [ScopedPropertyDeclaration::ANNOTATION => 'team']])
		);
	}
}//end class
