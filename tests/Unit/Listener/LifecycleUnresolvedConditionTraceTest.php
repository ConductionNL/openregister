<?php

/**
 * The run-log trace of a lifecycle condition that names a condition which cannot be resolved
 * (unit-test-coverage, error branches): the run log names the condition and the refusal's
 * message, and never traces an expression that was not evaluated.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Listener\LifecycleEditReader;
use OCA\OpenRegister\Listener\LifecycleValidationListener;
use OCA\OpenRegister\Listener\Support\LifecycleTransitionAccess;
use OCA\OpenRegister\Listener\Support\LifecycleTransitionChecks;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\LifecycleConditionEvaluatorInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleGuardRegistryInterface;
use OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionResolver;
use OCA\OpenRegister\Service\Lifecycle\SchemaReading;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Rules\ConditionTracerInterface;
use OCA\OpenRegister\Service\Rules\RuleRunRecorderInterface;
use OCA\OpenRegister\Service\Rules\RuleRunSubject;
use OCA\OpenRegister\Service\Rules\RuleTrace;
use OCA\OpenRegister\Service\Rules\RuleVocabulary;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\OpenRegister\Listener\LifecycleValidationListener::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractPreWriteObjectEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatingEvent::class)]
#[UsesClass(\OCA\OpenRegister\Listener\LifecycleAttempt::class)]
#[UsesClass(\OCA\OpenRegister\Listener\LifecycleDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Listener\LifecycleEdit::class)]
#[UsesClass(\OCA\OpenRegister\Listener\LifecycleEditReader::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Support\LifecycleTransitionAccess::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Support\LifecycleTransitionChecks::class)]
#[UsesClass(\OCA\OpenRegister\Service\AnonymousEvaluationContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleOffEdgeMarks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleTransitionResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\LifecycleWrite::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\SchemaReading::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateMove::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionAttempt::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionMove::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ConditionJudgement::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\NamedConditionScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleDescriptor::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleRunSubject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\RuleTrace::class)]
#[UsesClass(\OCA\OpenRegister\Service\SystemOperationContext::class)]
class LifecycleUnresolvedConditionTraceTest extends TestCase {

	/**
	 * Move a `bezwaar` from in-behandeling to besloten under a condition the evaluator answers with $refusal.
	 *
	 * @param array<string, mixed>|null $refusal The evaluator's answer.
	 * @param ConditionTracerInterface  $tracer  The tracer the listener may consult.
	 *
	 * @return array{0: ObjectUpdatingEvent, 1: list<array{0: RuleRunSubject, 1: RuleTrace}>}
	 */
	private function move(?array $refusal, ConditionTracerInterface $tracer): array {
		$schema = new Schema();
		$schema->setSlug('bezwaar');
		$schema->setConfiguration(
			[
				'x-openregister-lifecycle' => [
					'field' => 'status',
					'initial' => 'in-behandeling',
					'transitions' => [
						'beslissen' => [
							'from' => ['in-behandeling'],
							'to' => 'besloten',
							'condition' => ['$condition' => 'heeft-motivering'],
						],
					],
				],
			]
		);
		$schemas = $this->createStub(SchemaMapper::class);
		$schemas->method('find')->willReturn($schema);

		$evaluator = $this->createStub(LifecycleConditionEvaluatorInterface::class);
		$evaluator->method('refusalOf')->willReturn($refusal);

		$recorded = [];
		$ruleRuns = $this->createMock(RuleRunRecorderInterface::class);
		$ruleRuns->method('record')->willReturnCallback(
			static function (RuleRunSubject $subject, RuleTrace $trace) use (&$recorded): void {
				$recorded[] = [$subject, $trace];
			}
		);

		$logger = new NullLogger();
		$listener = new LifecycleValidationListener(
			new LifecycleTransitionAccess(
				new LifecycleEditReader(new SchemaReading($schemas, $logger), new LifecycleTransitionResolver(new LifecycleActionContext())),
				$this->createStub(IUserSession::class),
				$this->createStub(PermissionHandler::class)
			),
			new LifecycleTransitionChecks($this->createStub(LifecycleGuardRegistryInterface::class), $evaluator, $tracer),
			$ruleRuns
		);

		$old = new ObjectEntity();
		$old->setSchema('bezwaar');
		$old->setObject(['status' => 'in-behandeling']);
		$new = new ObjectEntity();
		$new->setSchema('bezwaar');
		$new->setUuid('5b0e7c1d-3f2a-4e8b-9c6d-1a2b3c4d5e6f');
		$new->setObject(['status' => 'besloten']);

		$event = new ObjectUpdatingEvent(newObject: $new, oldObject: $old);
		$listener->handle($event);

		return [$event, $recorded];
	}//end move()

	public function testAnUnresolvedNamedConditionIsTracedByItsNameNotByAnExpression(): void {
		$tracer = $this->createMock(ConditionTracerInterface::class);
		$tracer->expects($this->never())->method('trace');

		[$event, $recorded] = $this->move(
			[
				'code' => 'lifecycle-condition-unmet',
				'field' => 'status',
				'action' => 'beslissen',
				'message' => 'De voorwaarde heeft-motivering kan niet worden bepaald.',
				'unresolved' => ['condition' => 'heeft-motivering', 'reason' => 'no condition by that name'],
			],
			$tracer
		);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertCount(1, $recorded);
		[$subject, $trace] = $recorded[0];
		$this->assertSame('bezwaar', $subject->schemaSlug);
		$this->assertSame('5b0e7c1d-3f2a-4e8b-9c6d-1a2b3c4d5e6f', $subject->objectUuid);
		$this->assertSame(RuleVocabulary::VERDICT_REFUSED, $trace->getVerdict());
		$this->assertSame('$condition:heeft-motivering', $trace->getOperand());
		$this->assertSame('De voorwaarde heeft-motivering kan niet worden bepaald.', $trace->getMessage());
	}//end testAnUnresolvedNamedConditionIsTracedByItsNameNotByAnExpression()

	public function testAnUnresolvedConditionWithoutANameIsStillTracedAsRefused(): void {
		$tracer = $this->createMock(ConditionTracerInterface::class);
		$tracer->expects($this->never())->method('trace');

		[, $recorded] = $this->move(
			['code' => 'lifecycle-condition-unmet', 'field' => 'status', 'action' => 'beslissen', 'unresolved' => []],
			$tracer
		);

		$this->assertCount(1, $recorded);
		$this->assertSame(RuleVocabulary::VERDICT_REFUSED, $recorded[0][1]->getVerdict());
		$this->assertSame('$condition:', $recorded[0][1]->getOperand());
		$this->assertSame('', $recorded[0][1]->getMessage());
	}//end testAnUnresolvedConditionWithoutANameIsStillTracedAsRefused()

	public function testAnEvaluatedConditionIsTracedByTheTracer(): void {
		$traced = new RuleTrace(verdict: RuleVocabulary::VERDICT_FIRED, operand: 'object.motivering');
		$tracer = $this->createMock(ConditionTracerInterface::class);
		$tracer->expects($this->once())->method('trace')->willReturn($traced);

		[$event, $recorded] = $this->move(
			['code' => 'lifecycle-condition-unmet', 'field' => 'status', 'action' => 'beslissen', 'message' => 'Motivering ontbreekt.'],
			$tracer
		);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertCount(1, $recorded);
		$this->assertSame($traced, $recorded[0][1]);
	}//end testAnEvaluatedConditionIsTracedByTheTracer()
}//end class
