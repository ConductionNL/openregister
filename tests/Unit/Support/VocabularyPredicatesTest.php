<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for small vocabulary predicates no test called by name:
 * AuditCategory::isCategory, ScheduledFilterGrammar::isCombinator /
 * isOperator / operandKey, PrincipalReach::isRevocable (group is listed but
 * never revocable, ADR-010), SchemaDeclarationOrder::isSlot / sectionOf,
 * ObjectTextSimilarity::isTextRule, Verwerkingsactiviteit::isValidLegalBasis
 * and OptOutAuthority::normaliseCategory.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use LogicException;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder;
use OCA\OpenRegister\Db\Verwerkingsactiviteit;
use OCA\OpenRegister\Notifications\Service\Notification\OptOutAuthority;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterGrammar;
use OCA\OpenRegister\Search\Service\Quality\ObjectTextSimilarity;
use OCA\OpenRegister\Kernel\Contracts\AuditCategory;
use OCA\OpenRegister\Service\Rbac\PrincipalReach;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\AuditCategory::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterGrammar::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\PrincipalReach::class)]
#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Quality\ObjectTextSimilarity::class)]
#[CoversClass(\OCA\OpenRegister\Db\Verwerkingsactiviteit::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\OptOutAuthority::class)]
final class VocabularyPredicatesTest extends TestCase {

	public function testAuditCategoryAcceptsOnlyItsTwoNamesExactly(): void {
		$this->assertTrue(AuditCategory::isCategory('domain'));
		$this->assertTrue(AuditCategory::isCategory('administrative'));
		foreach (['Domain', ' domain', 'admin', '', null, 1, ['domain'], true] as $value) {
			$this->assertFalse(AuditCategory::isCategory($value), var_export($value, true));
		}
	}

	public function testFilterGrammarCombinatorsAndOperators(): void {
		$this->assertTrue(ScheduledFilterGrammar::isCombinator('all'));
		$this->assertTrue(ScheduledFilterGrammar::isCombinator('any'));
		$this->assertFalse(ScheduledFilterGrammar::isCombinator('none'));
		$this->assertFalse(ScheduledFilterGrammar::isCombinator('ALL'));
		$this->assertFalse(ScheduledFilterGrammar::isCombinator('equals'));

		foreach (['equals', 'notEquals', 'withinNext', 'olderThan', 'in', 'notIn', 'before', 'after'] as $operator) {
			$this->assertTrue(ScheduledFilterGrammar::isOperator($operator), $operator);
		}

		foreach (['all', 'any', 'Equals', 'contains', 'between', ''] as $operator) {
			$this->assertFalse(ScheduledFilterGrammar::isOperator($operator), $operator);
		}
	}

	public function testOnlyMembershipOperatorsTakeAListOperand(): void {
		$this->assertSame('values', ScheduledFilterGrammar::operandKey('in'));
		$this->assertSame('values', ScheduledFilterGrammar::operandKey('notIn'));
		foreach (['equals', 'notEquals', 'withinNext', 'olderThan', 'before', 'after', 'IN', 'unknown'] as $operator) {
			$this->assertSame('value', ScheduledFilterGrammar::operandKey($operator), $operator);
		}
	}

	public function testAGroupReachIsListedButNeverRevocable(): void {
		$this->assertContains(PrincipalReach::SOURCE_GROUP, PrincipalReach::SOURCES);
		$this->assertFalse(PrincipalReach::isRevocable('group'));
		$this->assertTrue(PrincipalReach::isRevocable('authorization'));
		$this->assertTrue(PrincipalReach::isRevocable('derived'));
		$this->assertTrue(PrincipalReach::isRevocable('delegation'));
		$this->assertFalse(PrincipalReach::isRevocable(null));
		$this->assertFalse(PrincipalReach::isRevocable(''));
		$this->assertFalse(PrincipalReach::isRevocable('Authorization'));
	}

	public function testSlotsAreTheDeclaredPositionsOnly(): void {
		$this->assertTrue(SchemaDeclarationOrder::isSlot(SchemaDeclarationOrder::LIFECYCLE));
		$this->assertTrue(SchemaDeclarationOrder::isSlot(102));
		$this->assertTrue(SchemaDeclarationOrder::isSlot(235));
		$this->assertTrue(SchemaDeclarationOrder::isSlot(SchemaDeclarationOrder::REVIEW));
		foreach ([0, 9, 11, 101, 105, 245, 381, -10] as $position) {
			$this->assertFalse(SchemaDeclarationOrder::isSlot($position), (string) $position);
		}
	}

	/**
	 * @return array<string, array{0: int, 1: array{0: int, 1: int}}>
	 */
	public static function sectionCases(): array {
		return [
			'first behaviour slot' => [10, SchemaDeclarationOrder::BEHAVIOUR],
			'last behaviour slot' => [104, SchemaDeclarationOrder::BEHAVIOUR],
			'first data slot' => [110, SchemaDeclarationOrder::DATA],
			'team resources' => [235, SchemaDeclarationOrder::DATA],
			'last data slot' => [240, SchemaDeclarationOrder::DATA],
			'first exchange slot' => [250, SchemaDeclarationOrder::EXCHANGE],
			'last exchange slot' => [300, SchemaDeclarationOrder::EXCHANGE],
			'first access slot' => [310, SchemaDeclarationOrder::ACCESS],
			'last access slot' => [380, SchemaDeclarationOrder::ACCESS],
		];
	}

	#[DataProvider('sectionCases')]
	public function testSectionOfASlot(int $position, array $section): void {
		$this->assertSame($section, SchemaDeclarationOrder::sectionOf($position));
	}

	public function testEverySlotLiesInASection(): void {
		foreach (SchemaDeclarationOrder::slots() as $name => $position) {
			$section = SchemaDeclarationOrder::sectionOf($position);
			$this->assertGreaterThanOrEqual($section[0], $position, $name);
			$this->assertLessThanOrEqual($section[1], $position, $name);
		}
	}

	public function testAPositionBetweenSectionsIsRefused(): void {
		foreach ([9, 105, 245, 305, 381] as $position) {
			try {
				SchemaDeclarationOrder::sectionOf($position);
				$this->fail('slot '.$position.' should have no section');
			} catch (LogicException $e) {
				$this->assertSame('No schema declaration section holds slot '.$position, $e->getMessage());
			}
		}
	}

	public function testATextRuleIsAnArrayWithMethodText(): void {
		$this->assertTrue(ObjectTextSimilarity::isTextRule(['method' => 'text']));
		$this->assertTrue(ObjectTextSimilarity::isTextRule(['method' => 'text', 'fields' => ['name']]));
		foreach ([['method' => 'Text'], ['method' => 'exact'], [], ['text'], 'text', null, (object) ['method' => 'text']] as $rule) {
			$this->assertFalse(ObjectTextSimilarity::isTextRule($rule), var_export($rule, true));
		}
	}

	public function testLegalBasisIsOneOfTheSixGdprGrounds(): void {
		foreach (['consent', 'contract', 'legal_obligation', 'vital_interests', 'public_task', 'legitimate_interest'] as $basis) {
			$this->assertTrue(Verwerkingsactiviteit::isValidLegalBasis($basis), $basis);
		}

		foreach ([null, '', 'Consent', 'consent ', 'legal obligation', 'other'] as $basis) {
			$this->assertFalse(Verwerkingsactiviteit::isValidLegalBasis($basis), var_export($basis, true));
		}
	}

	public function testOptOutCategoryIsNormalisedOrFallsBackToService(): void {
		$this->assertSame('besluit', OptOutAuthority::normaliseCategory('besluit'));
		$this->assertSame('marketing', OptOutAuthority::normaliseCategory('  Marketing '));
		$this->assertSame('case-update', OptOutAuthority::normaliseCategory('CASE-UPDATE'));
		foreach (['newsletter', '', 'case update', null, 3, ['marketing']] as $category) {
			$this->assertSame('service', OptOutAuthority::normaliseCategory($category), var_export($category, true));
		}
	}
}
