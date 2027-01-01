<?php

/**
 * What one call of a sub-flow step hands its child and takes back from it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowRunConstants;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use OCA\OpenRegister\Service\Flow\FlowStepCounts;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\FlowToken;
use OCA\OpenRegister\Service\Flow\FlowWriteOutcomes;
use OCA\OpenRegister\Service\Flow\Nodes\SubFlowRun;
use OCA\OpenRegister\Service\Flow\Nodes\SubFlowTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\SubFlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepReport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowToken::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\SubFlowTarget::class)]
final class SubFlowRunTest extends TestCase {

	/**
	 * A call of the sub-flow `child` with the given step configuration and parent context.
	 *
	 * @param array $config  The step configuration.
	 * @param array $context The parent run's context.
	 *
	 * @return SubFlowRun
	 */
	private function call(array $config = [], array $context = []): SubFlowRun {
		return new SubFlowRun(
			target: new SubFlowTarget(flow: ['id' => 'child'], flowId: 'child', stack: ['parent']),
			config: $config,
			context: $context
		);
	}//end call()

	/**
	 * A finished child run with the given context and log.
	 *
	 * @param array|null $context The child's context.
	 * @param array|null $log     The child's log.
	 *
	 * @return FlowRun
	 */
	private function child(?array $context, ?array $log = []): FlowRun {
		$child = new FlowRun();
		$child->setContext($context);
		$child->setLog($log);

		return $child;
	}//end child()

	/**
	 * Fans out only when fan out is exactly true.
	 *
	 * @return void
	 */
	public function testFansOutOnlyWhenFanOutIsExactlyTrue(): void {
		$this->assertTrue(condition: $this->call(config: ['fanOut' => true])->fansOut());
		$this->assertFalse(condition: $this->call()->fansOut());
		$this->assertFalse(condition: $this->call(config: ['fanOut' => 'true'])->fansOut());
		$this->assertFalse(condition: $this->call(config: ['fanOut' => 1])->fansOut());
	}//end testFansOutOnlyWhenFanOutIsExactlyTrue()

	/**
	 * Child token is a plain copy of the parent token.
	 *
	 * @return void
	 */
	public function testChildTokenIsAPlainCopyOfTheParentToken(): void {
		$token = new FlowToken(values: ['caseId' => 'z-1']);
		$context = $this->call(context: [FlowToken::CONTEXT_KEY => $token])->withChildToken(context: ['other' => 'kept']);

		$this->assertSame(expected: ['caseId' => 'z-1'], actual: $context[FlowToken::CONTEXT_KEY]);
		$this->assertSame(expected: 'kept', actual: $context['other']);

		// The child holds values, not the parent's instance: a later change to the parent does not reach it.
		$token->set(key: 'caseId', value: 'z-2');
		$this->assertSame(expected: ['caseId' => 'z-1'], actual: $context[FlowToken::CONTEXT_KEY]);
	}//end testChildTokenIsAPlainCopyOfTheParentToken()

	/**
	 * Child token restores a stored parent token.
	 *
	 * @return void
	 */
	public function testChildTokenRestoresAStoredParentToken(): void {
		$context = $this->call(context: [FlowToken::CONTEXT_KEY => ['caseId' => 'z-1', 0 => 'dropped']])->withChildToken(context: []);

		$this->assertSame(expected: ['caseId' => 'z-1'], actual: $context[FlowToken::CONTEXT_KEY]);
	}//end testChildTokenRestoresAStoredParentToken()

	/**
	 * A waited child is held by the caller.
	 *
	 * @return void
	 */
	public function testAWaitedChildIsHeldByTheCaller(): void {
		$this->assertTrue(condition: $this->call()->withChildToken(context: [])[FlowRunQueueOptions::HELD_BY_CALLER]);
		$this->assertTrue(condition: $this->call(config: ['wait' => true])->withChildToken(context: [])[FlowRunQueueOptions::HELD_BY_CALLER]);
		$this->assertFalse(condition: $this->call(config: ['wait' => false])->withChildToken(context: [])[FlowRunQueueOptions::HELD_BY_CALLER]);
	}//end testAWaitedChildIsHeldByTheCaller()

	/**
	 * Seed items strip the run constants.
	 *
	 * @return void
	 */
	public function testSeedItemsStripTheRunConstants(): void {
		$token = new FlowToken(values: [FlowRunConstants::KEY => ['tenant' => 't-1']]);
		$items = [
			[FlowItems::JSON => ['tenant' => 't-1', 'name' => 'a']],
			[FlowItems::JSON => ['tenant' => 't-2', 'name' => 'b']],
		];

		$seeded = $this->call(context: [FlowToken::CONTEXT_KEY => $token])->seedItems(items: $items);

		$this->assertSame(expected: ['name' => 'a'], actual: $seeded[0][FlowItems::JSON]);
		// A field that differs from the constant is the record's own value and stays.
		$this->assertSame(expected: ['tenant' => 't-2', 'name' => 'b'], actual: $seeded[1][FlowItems::JSON]);
	}//end testSeedItemsStripTheRunConstants()

	/**
	 * Seed items are unchanged without constants.
	 *
	 * @return void
	 */
	public function testSeedItemsAreUnchangedWithoutConstants(): void {
		$items = [[FlowItems::JSON => ['tenant' => 't-1']]];

		$this->assertSame(expected: $items, actual: $this->call()->seedItems(items: $items));
	}//end testSeedItemsAreUnchangedWithoutConstants()

	/**
	 * Absorb merges the child token into the parent instance child wins.
	 *
	 * @return void
	 */
	public function testAbsorbMergesTheChildTokenIntoTheParentInstanceChildWins(): void {
		$token = new FlowToken(values: ['caseId' => 'z-1', 'status' => 'open']);
		$run = $this->call(context: [FlowToken::CONTEXT_KEY => $token]);

		$run->absorb(child: $this->child(context: [FlowToken::CONTEXT_KEY => ['status' => 'closed', 'decision' => 'yes']]));

		$this->assertSame(expected: ['caseId' => 'z-1', 'status' => 'closed', 'decision' => 'yes'], actual: $token->all());
	}//end testAbsorbMergesTheChildTokenIntoTheParentInstanceChildWins()

	/**
	 * Absorb of a child without context leaves the token alone.
	 *
	 * @return void
	 */
	public function testAbsorbOfAChildWithoutContextLeavesTheTokenAlone(): void {
		$token = new FlowToken(values: ['caseId' => 'z-1']);

		$this->call(context: [FlowToken::CONTEXT_KEY => $token])->absorb(child: $this->child(context: null, log: null));

		$this->assertSame(expected: ['caseId' => 'z-1'], actual: $token->all());
	}//end testAbsorbOfAChildWithoutContextLeavesTheTokenAlone()

	/**
	 * Absorb adds the child outcomes and counts to the step report.
	 *
	 * @return void
	 */
	public function testAbsorbAddsTheChildOutcomesAndCountsToTheStepReport(): void {
		$report = new FlowStepReport();
		$report->put(key: FlowWriteOutcomes::REPORT_KEY, value: [FlowWriteOutcomes::CREATED => 2]);
		$report->put(key: FlowStepCounts::REPORT_KEY, value: ['matched' => 1]);
		$run = $this->call(context: [FlowToken::CONTEXT_KEY => new FlowToken(), FlowStepReport::CONTEXT_KEY => $report]);

		$log = [
			[
				'transition' => 'save',
				'type' => 'save',
				'report' => ['outcomes' => [FlowWriteOutcomes::CREATED => 3, FlowWriteOutcomes::FAILED => 1], 'counts' => ['matched' => 4]],
			],
			['transition' => 'note', 'type' => 'log', 'report' => []],
		];
		$run->absorb(child: $this->child(context: [], log: $log));
		// A second child of the same step adds up with the first.
		$run->absorb(child: $this->child(context: [], log: [['transition' => 'save', 'report' => ['outcomes' => [FlowWriteOutcomes::UPDATED => 1]]]]));

		$outcomes = $report->value(key: FlowWriteOutcomes::REPORT_KEY);
		$this->assertSame(expected: 5, actual: $outcomes[FlowWriteOutcomes::CREATED]);
		$this->assertSame(expected: 1, actual: $outcomes[FlowWriteOutcomes::UPDATED]);
		$this->assertSame(expected: 1, actual: $outcomes[FlowWriteOutcomes::FAILED]);
		$this->assertSame(expected: 0, actual: $outcomes[FlowWriteOutcomes::DELETED]);
		$this->assertSame(expected: ['matched' => 5], actual: $report->value(key: FlowStepCounts::REPORT_KEY));
	}//end testAbsorbAddsTheChildOutcomesAndCountsToTheStepReport()

	/**
	 * Absorb without a step report only merges the token.
	 *
	 * @return void
	 */
	public function testAbsorbWithoutAStepReportOnlyMergesTheToken(): void {
		$token = new FlowToken();
		$run = $this->call(context: [FlowToken::CONTEXT_KEY => $token, FlowStepReport::CONTEXT_KEY => ['not' => 'a report']]);

		$log = [['report' => ['outcomes' => [FlowWriteOutcomes::CREATED => 1]]]];
		$run->absorb(child: $this->child(context: [FlowToken::CONTEXT_KEY => ['a' => 1]], log: $log));

		$this->assertSame(expected: ['a' => 1], actual: $token->all());
	}//end testAbsorbWithoutAStepReportOnlyMergesTheToken()
}//end class
