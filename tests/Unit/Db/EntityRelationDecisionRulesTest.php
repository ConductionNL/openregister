<?php

/**
 * Tests for EntityRelationDecisionRules, the rules of a decision-metadata edit.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelationDecisionRules;
use OCA\OpenRegister\Exception\CustomValidationException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Db\EntityRelationDecisionRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityRelation::class)]
class EntityRelationDecisionRulesTest extends TestCase {

	public function testAnUnknownFieldIsRefusedByName(): void {
		try {
			(new EntityRelationDecisionRules())->assertDecisionFieldsValid(['status' => 'x']);
			$this->fail('an unknown field must be refused');
		} catch (CustomValidationException $e) {
			$this->assertSame('Field not editable: status', $e->getMessage());
		}
	}

	public function testBasesMustBeAListOfStrings(): void {
		$this->expectException(CustomValidationException::class);
		(new EntityRelationDecisionRules())->assertDecisionFieldsValid(['bases' => [1, 2]]);
	}

	public function testAWellFormedEditPasses(): void {
		(new EntityRelationDecisionRules())->assertDecisionFieldsValid(['bases' => ['5.1.2.e'], 'skipAnonymization' => true]);
		$this->addToAssertionCount(1);
	}

	public function testFlippingTheSkipFlagRecordsTheMatchingDecision(): void {
		$relation = new EntityRelation();
		$relation->setSkipAnonymization(false);

		$changed = (new EntityRelationDecisionRules())->applyDecisionChanges($relation, ['skipAnonymization' => true]);

		$this->assertSame(['previous' => false, 'new' => true], $changed['skipAnonymization']);
		$this->assertTrue($relation->getSkipAnonymization());
		$this->assertSame(EntityRelation::DECISION_RELEASE, $relation->getRedactionDecision());
	}

	public function testAnExplicitRedactDecisionClearsTheSkipFlag(): void {
		$relation = new EntityRelation();
		$relation->setSkipAnonymization(true);
		$relation->setRedactionDecision(EntityRelation::DECISION_RELEASE);

		$changed = (new EntityRelationDecisionRules())->applyDecisionChanges($relation, ['decision' => EntityRelation::DECISION_REDACT]);

		$this->assertFalse($relation->getSkipAnonymization());
		$this->assertSame(EntityRelation::DECISION_REDACT, $relation->getRedactionDecision());
		$this->assertArrayHasKey('skipAnonymization', $changed);
	}

	public function testUnchangedBasesChangeNothing(): void {
		$relation = new EntityRelation();
		$relation->setBases(['a', 'b']);

		$changed = (new EntityRelationDecisionRules())->applyDecisionChanges($relation, ['bases' => ['b', 'a']]);

		$this->assertSame([], $changed);
	}
}
