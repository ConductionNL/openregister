<?php

/**
 * Unit tests for LifecycleConditionCheck.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Listener\LifecycleAttempt;
use OCA\OpenRegister\Listener\LifecycleConditionCheck;
use OCA\OpenRegister\Listener\LifecycleDeclaration;
use OCA\OpenRegister\Listener\LifecycleEdit;
use OCA\OpenRegister\Listener\Support\LifecycleTransitionChecks;
use OCA\OpenRegister\Service\Lifecycle\LifecycleConditionEvaluatorInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGuardRegistryInterface;
use OCA\OpenRegister\Service\Lifecycle\TransitionAttempt;
use OCA\OpenRegister\Service\Rules\ConditionJudgement;
use OCA\OpenRegister\Service\Rules\ConditionTracerInterface;
use OCA\OpenRegister\Service\Rules\RuleRunRecorderInterface;
use OCA\OpenRegister\Service\Rules\RuleRunSubject;
use OCA\OpenRegister\Service\Rules\RuleTrace;
use OCA\OpenRegister\Service\Rules\RuleVocabulary;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A transition's condition is judged on the object's data, and its verdict is
 * recorded in the rule run log when it fires and when it refuses.
 *
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Listener\LifecycleConditionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractPreWriteObjectEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatingEvent::class)]
#[UsesClass(\OCA\OpenRegister\Listener\LifecycleAttempt::class)]
#[UsesClass(\OCA\OpenRegister\Listener\LifecycleDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Listener\LifecycleEdit::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Support\LifecycleTransitionChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionAttempt::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionMove::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ConditionJudgement::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleDescriptor::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleRunSubject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleTrace::class)]
class LifecycleConditionCheckTest extends TestCase {

	private const CONDITION = ['==' => [['var' => 'motivering'], 'ja']];

	/**
	 * The rule runs recorded by the check under test.
	 *
	 * @var list<array{0: RuleRunSubject, 1: RuleTrace}>
	 */
	private array $recorded = [];

	/**
	 * The judgements the tracer was asked to trace.
	 *
	 * @var list<ConditionJudgement>
	 */
	private array $judged = [];

	/**
	 * Judge a `bezwaar` moving from in-behandeling to besloten under $spec, with the evaluator answering $refusal.
	 *
	 * @param array<string, mixed>      $spec    The transition's spec.
	 * @param array<string, mixed>|null $refusal The evaluator's answer.
	 * @param string                    $slug    The schema slug.
	 *
	 * @return array<string, mixed>|null The check's refusal.
	 */
	private function judge(array $spec, ?array $refusal, string $slug='bezwaar'): ?array {
		$schema = new Schema();
		$schema->setSlug($slug);
		$schema->setConfiguration([]);

		$old = new ObjectEntity();
		$old->setSchema('bezwaar');
		$old->setObject(['status' => 'in-behandeling']);
		$new = new ObjectEntity();
		$new->setSchema('bezwaar');
		$new->setUuid('5b0e7c1d-3f2a-4e8b-9c6d-1a2b3c4d5e6f');
		$new->setObject(['status' => 'besloten', 'motivering' => 'ja']);

		$edit = new LifecycleEdit(
			new ObjectUpdatingEvent(newObject: $new, oldObject: $old),
			$old,
			new LifecycleDeclaration($schema, ['field' => 'status'])
		);

		$evaluator = $this->createStub(LifecycleConditionEvaluatorInterface::class);
		$evaluator->method('refusalOf')->willReturnCallback(
			static function (array $given, TransitionAttempt $attempt) use ($refusal): ?array {
				return $refusal;
			}
		);
		$evaluator->method('documentOf')->willReturn(['motivering' => 'ja']);

		$tracer = $this->createStub(ConditionTracerInterface::class);
		$tracer->method('trace')->willReturnCallback(
			function (ConditionJudgement $judgement): RuleTrace {
				$this->judged[] = $judgement;
				return new RuleTrace(verdict: $judgement->verdict, message: $judgement->message);
			}
		);

		$ruleRuns = $this->createStub(RuleRunRecorderInterface::class);
		$ruleRuns->method('record')->willReturnCallback(
			function (RuleRunSubject $subject, RuleTrace $trace): void {
				$this->recorded[] = [$subject, $trace];
			}
		);

		$check = new LifecycleConditionCheck(
			checks: new LifecycleTransitionChecks($this->createStub(LifecycleGuardRegistryInterface::class), $evaluator, $tracer),
			ruleRuns: $ruleRuns
		);

		return $check->refusal(attempt: new LifecycleAttempt(edit: $edit, action: 'beslissen', spec: $spec));
	}//end judge()

	/**
	 * A condition that lets the write through is recorded as fired, judged on the object's document.
	 *
	 * @return void
	 */
	public function testAConditionThatLetsTheWriteThroughIsRecordedAsFired(): void {
		$refusal = $this->judge(spec: ['to' => 'besloten', 'condition' => self::CONDITION], refusal: null);

		$this->assertNull($refusal);
		$this->assertCount(1, $this->judged);
		$this->assertSame(self::CONDITION, $this->judged[0]->condition);
		$this->assertSame(['motivering' => 'ja'], $this->judged[0]->document);
		$this->assertSame(RuleVocabulary::VERDICT_FIRED, $this->judged[0]->verdict);
		$this->assertNull($this->judged[0]->message);

		$this->assertCount(1, $this->recorded);
		[$subject, $trace] = $this->recorded[0];
		$this->assertSame('bezwaar', $subject->schemaSlug);
		$this->assertSame('5b0e7c1d-3f2a-4e8b-9c6d-1a2b3c4d5e6f', $subject->objectUuid);
		$this->assertStringContainsString('beslissen', $subject->ruleId);
		$this->assertSame(RuleVocabulary::VERDICT_FIRED, $trace->getVerdict());
	}//end testAConditionThatLetsTheWriteThroughIsRecordedAsFired()

	/**
	 * A condition that holds refuses the write, and the refusal is recorded with its message.
	 *
	 * @return void
	 */
	public function testAConditionThatHoldsIsReturnedAndRecordedAsRefused(): void {
		$answer = ['code' => 'lifecycle-condition-unmet', 'field' => 'status', 'action' => 'beslissen', 'message' => 'Geen motivering.'];

		$refusal = $this->judge(spec: ['to' => 'besloten', 'condition' => self::CONDITION], refusal: $answer);

		$this->assertSame($answer, $refusal);
		$this->assertCount(1, $this->recorded);
		$this->assertSame(RuleVocabulary::VERDICT_REFUSED, $this->recorded[0][1]->getVerdict());
		$this->assertSame('Geen motivering.', $this->recorded[0][1]->getMessage());
	}//end testAConditionThatHoldsIsReturnedAndRecordedAsRefused()

	/**
	 * An unresolved named condition is recorded by its name, without asking the tracer.
	 *
	 * @return void
	 */
	public function testAnUnresolvedConditionIsRecordedByItsName(): void {
		$answer = ['message' => 'Onbekend.', 'unresolved' => ['condition' => 'heeft-motivering']];

		$this->judge(spec: ['to' => 'besloten', 'condition' => ['$condition' => 'heeft-motivering']], refusal: $answer);

		$this->assertSame([], $this->judged);
		$this->assertCount(1, $this->recorded);
		$this->assertSame('$condition:heeft-motivering', $this->recorded[0][1]->getOperand());
		$this->assertSame(RuleVocabulary::VERDICT_REFUSED, $this->recorded[0][1]->getVerdict());
	}//end testAnUnresolvedConditionIsRecordedByItsName()

	/**
	 * A switched-off condition, a transition without a condition and a schema without a slug record nothing.
	 *
	 * @return void
	 */
	public function testNothingIsRecordedWithoutARunningConditionOrASlug(): void {
		$this->judge(spec: ['to' => 'besloten', 'condition' => self::CONDITION, 'enabled' => false], refusal: null);
		$this->judge(spec: ['to' => 'besloten'], refusal: null);
		$this->judge(spec: ['to' => 'besloten', 'condition' => self::CONDITION], refusal: null, slug: '');

		$this->assertSame([], $this->recorded);
	}//end testNothingIsRecordedWithoutARunningConditionOrASlug()
}//end class
