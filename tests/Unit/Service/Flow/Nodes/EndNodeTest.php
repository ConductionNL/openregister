<?php

/**
 * An end node only ends the branch that was actually taken.
 *
 * These tests exist because the distinction is invisible in the graph. After a
 * route, `FlowEngine::advanceItems()` marks EVERY place on the transition's
 * `to` list and distributes items to them by output tag — so the branch the
 * router did not choose is marked and holds zero items, and its steps still
 * fire. Item-driven nodes shrug that off; the end node did not, and ended the
 * run on a guard that had not tripped.
 *
 * NAMING. The node is `EndNode` and the role is `end`; `FlowStop` keeps its
 * name because it is a different thing — the control-flow EXCEPTION the engine
 * throws to stop a run, not a node role. The three-names-for-one-idea problem
 * that 4eac3a3 and 7ba3c21 set out to fix was about the NODE (id `stop`, class
 * `StopNode`, interface `terminal`), and renaming the exception with it would
 * re-merge two ideas that are deliberately separate.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowStop;
use OCA\OpenRegister\Service\Flow\Nodes\EndNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\EndNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopAdvance::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopRouting::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopAttempts::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHopPlan::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStart::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkHop::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkLimit::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowWalkPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LogicNodeBase::class)]
final class EndNodeTest extends TestCase {

	/**
	 * The node under test.
	 *
	 * @var EndNode
	 */
	private EndNode $node;

	/**
	 * Build the node with stub collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->node = new EndNode($l10n, $this->createMock(IURLGenerator::class));

	}//end setUp()

	/**
	 * An end node that received items ends the run, as an error when configured so.
	 *
	 * The guard test below is only meaningful next to this one: a node that
	 * stopped ending anything at all would pass that test and be useless.
	 *
	 * @return void
	 */
	public function testAnEndWithItemsEndsTheRun(): void {
		$this->expectException(FlowStop::class);
		$this->expectExceptionMessage('the tip moved');

		$this->node->execute(new FlowNodeCall(items: [['json' => ['a' => 1]]], config: ['error' => true, 'message' => 'the tip moved'], context: []));

	}//end testAnEndWithItemsEndsTheRun()

	/**
	 * An end node on a branch the router did NOT choose passes through.
	 *
	 * Measured on hydra's commit-by-API flow before this: every step through
	 * `move-ref` completed and the branch ref genuinely moved on GitHub, while
	 * the run reported `failed` with "the branch tip moved while the commit was
	 * being built" — the opposite of what happened, and precisely the failure
	 * the rail exists to report. A caller reading the run status would roll back
	 * a commit that was correct.
	 *
	 * @return void
	 */
	public function testAnEndOnAnUntakenBranchDoesNotEndTheRun(): void {
		$out = $this->node->execute(new FlowNodeCall(items: [], config: ['error' => true, 'message' => 'the tip moved'], context: []));

		$this->assertSame([], $out);

	}//end testAnEndOnAnUntakenBranchDoesNotEndTheRun()

	/**
	 * The same holds for a clean (non-error) end.
	 *
	 * A clean end on an untaken branch is quieter but no less wrong: it ends
	 * the run early, so every step after the router never runs.
	 *
	 * @return void
	 */
	public function testACleanEndOnAnUntakenBranchAlsoPassesThrough(): void {
		$out = $this->node->execute(new FlowNodeCall(items: [], config: ['error' => false, 'message' => 'nothing to do'], context: []));

		$this->assertSame([], $out);

	}//end testACleanEndOnAnUntakenBranchAlsoPassesThrough()
	/**
	 * A clean end with `scope: "path"` closes its own path and lets the run go on (F18).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/end-node-path-scope/specs/flow-engine/spec.md
	 */
	public function testAPathScopedEndClosesOnlyItsPath(): void {
		$out = $this->node->execute(new FlowNodeCall(items: [['json' => ['a' => 1]]], config: ['scope' => 'path', 'message' => 'done here'], context: []));

		$this->assertSame([], $out);

	}//end testAPathScopedEndClosesOnlyItsPath()

	/**
	 * An error end fails the run even with `scope: "path"`: a failure is never local to a path.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/end-node-path-scope/specs/flow-engine/spec.md
	 */
	public function testAPathScopedErrorEndStillFailsTheRun(): void {
		$this->expectException(FlowStop::class);
		$this->expectExceptionMessage('broken');

		$this->node->execute(new FlowNodeCall(items: [['json' => ['a' => 1]]], config: ['scope' => 'path', 'error' => true, 'message' => 'broken'], context: []));

	}//end testAPathScopedErrorEndStillFailsTheRun()

	/**
	 * Without a scope, or with any other value, an end with items ends the whole run, as before.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/end-node-path-scope/specs/flow-engine/spec.md
	 */
	public function testAnEndWithoutPathScopeEndsTheRun(): void {
		$this->expectException(FlowStop::class);

		$this->node->execute(new FlowNodeCall(items: [['json' => ['a' => 1]]], config: ['scope' => 'everything'], context: []));

	}//end testAnEndWithoutPathScopeEndsTheRun()
}//end class
