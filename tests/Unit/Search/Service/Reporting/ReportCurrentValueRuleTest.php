<?php

/**
 * Tests the declaration a current-value section checks and how it compares a row with its related object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportCurrentValueRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReportCurrentValueRuleTest extends TestCase {

	private const RULE = [
		'schema'  => 'person',
		'match'   => ['personId' => 'id'],
		'compare' => ['field' => 'version', 'relatedField' => 'currentVersion'],
	];

	public function testADeclarationIsReadWithItsDefaults(): void {
		$rule = new ReportCurrentValueRule(self::RULE);

		$this->assertSame('person', $rule->schema);
		$this->assertNull($rule->register);
		$this->assertSame(['personId' => 'id'], $rule->match);
		$this->assertSame('version', $rule->field);
		$this->assertSame('currentVersion', $rule->relatedField);
		$this->assertSame('>=', $rule->operator);
		$this->assertSame([], $rule->section());
		$this->assertSame([], $rule->filter());
	}

	public function testItsRegisterOperatorAndContextAreKept(): void {
		$declaration = self::RULE;
		$declaration['register'] = 'people';
		$declaration['compare']['operator'] = '=';
		$declaration['match'] = ['personId' => 7];

		$rule = new ReportCurrentValueRule($declaration, ['section' => ['title' => 'Now'], 'filter' => ['status' => 'open']]);

		$this->assertSame('people', $rule->register);
		$this->assertSame('=', $rule->operator);
		$this->assertSame(['personId' => '7'], $rule->match);
		$this->assertSame(['title' => 'Now'], $rule->section());
		$this->assertSame(['status' => 'open'], $rule->filter());
	}

	/**
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function refusals(): array {
		$noSchema = self::RULE;
		unset($noSchema['schema']);
		$emptyMatch = self::RULE;
		$emptyMatch['match'] = [];
		$noRelated = self::RULE;
		unset($noRelated['compare']['relatedField']);
		$badOperator = self::RULE;
		$badOperator['compare']['operator'] = '<';

		return [
			'not a map'           => ['person', 'MUST name `schema`, `match` and `compare`'],
			'no schema'           => [$noSchema, 'MUST name `schema`, `match` and `compare`'],
			'empty match'         => [$emptyMatch, 'MUST name `schema`, `match` and `compare`'],
			'no related field'    => [$noRelated, 'MUST name `field` and `relatedField`'],
			'unknown operator'    => [$badOperator, 'compares with one of: >=, ='],
		];
	}

	#[DataProvider('refusals')]
	public function testAMalformedDeclarationIsRefused(mixed $declaration, string $message): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage($message);

		new ReportCurrentValueRule($declaration);
	}

	public function testRowAndRelatedKeysJoinTheMatchedFieldsInOrder(): void {
		$declaration = self::RULE;
		$declaration['match'] = ['personId' => 'id', '_owner' => 'owner'];
		$rule = new ReportCurrentValueRule($declaration);

		$this->assertSame("p1\x1falice", $rule->rowKey(row: ['personId' => 'p1', '@self' => ['owner' => 'alice']]));
		$this->assertSame("p1\x1fbob", $rule->relatedKey(row: ['id' => 'p1', 'owner' => 'bob']));
	}

	public function testAtLeastAcceptsARowAtOrAboveTheCurrentValueNumerically(): void {
		$rule = new ReportCurrentValueRule(self::RULE);
		$related = ['p1' => '10'];

		$this->assertTrue($rule->accepts(row: ['personId' => 'p1', 'version' => 10], related: $related));
		$this->assertTrue($rule->accepts(row: ['personId' => 'p1', 'version' => '11'], related: $related));
		$this->assertFalse($rule->accepts(row: ['personId' => 'p1', 'version' => 9], related: $related));
	}

	public function testTextIsComparedAsText(): void {
		$rule = new ReportCurrentValueRule(self::RULE);

		$this->assertTrue($rule->accepts(row: ['personId' => 'p1', 'version' => 'b'], related: ['p1' => 'a']));
		$this->assertFalse($rule->accepts(row: ['personId' => 'p1', 'version' => 'a'], related: ['p1' => 'b']));
	}

	public function testEqualsAcceptsOnlyTheCurrentValue(): void {
		$declaration = self::RULE;
		$declaration['compare']['operator'] = '=';
		$rule = new ReportCurrentValueRule($declaration);

		$this->assertTrue($rule->accepts(row: ['personId' => 'p1', 'version' => '2.0'], related: ['p1' => 2]));
		$this->assertFalse($rule->accepts(row: ['personId' => 'p1', 'version' => 3], related: ['p1' => 2]));
	}

	public function testARowWithoutARelatedObjectOrAValueIsNotAccepted(): void {
		$rule = new ReportCurrentValueRule(self::RULE);

		$this->assertFalse($rule->accepts(row: ['personId' => 'p2', 'version' => 5], related: ['p1' => 1]));
		$this->assertFalse($rule->accepts(row: ['personId' => 'p1'], related: ['p1' => 1]));
	}
}
