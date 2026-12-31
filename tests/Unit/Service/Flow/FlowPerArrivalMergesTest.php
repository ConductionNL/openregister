<?php

/**
 * FlowPerArrivalMerges: a set-reading step downstream of a merge that fires per arrival is found and warned about,
 * up to the next step that waits for every branch.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit helpers use positional args.

use OCA\OpenRegister\Service\Flow\FlowNodePreflight;
use OCA\OpenRegister\Service\Flow\FlowPerArrivalMerges;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowGraph::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowMergeNodes::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowPerArrivalMerges::class)]
class FlowPerArrivalMergesTest extends TestCase {

	/**
	 * A flow where branches a and b meet in `meet`, followed by these steps.
	 *
	 * @param array<string, mixed>        $meet  The merge node.
	 * @param list<array<string, mixed>>  $after The steps after the merge, in order.
	 * @param list<array<string, mixed>>  $extra Extra edges.
	 *
	 * @return array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>} The flow.
	 */
	private static function flow(array $meet, array $after, array $extra=[]): array {
		$nodes = array_merge([['id' => 'start', 'type' => 'pass'], ['id' => 'a', 'type' => 'pass'], ['id' => 'b', 'type' => 'pass'], $meet], $after);
		$edges = [
			['from' => 'start', 'to' => ['a', 'b']],
			['from' => 'a', 'to' => 'meet'],
			['from' => 'b', 'to' => 'meet'],
		];
		$previous = 'meet';
		foreach ($after as $node) {
			$edges[]  = ['from' => $previous, 'to' => $node['id']];
			$previous = $node['id'];
		}

		return ['nodes' => $nodes, 'edges' => array_merge($edges, $extra)];
	}

	public function testEachSetReadingStepTypeAfterAPerArrivalMergeIsFound(): void {
		$flow = self::flow(
			meet: ['id' => 'meet', 'type' => 'pass', 'merge' => 'each'],
			after: [
				['id' => 'sum', 'type' => 'openregister.aggregate'],
				['id' => 'diff', 'type' => 'openregister.anti-join'],
				['id' => 'gather', 'type' => 'openregister.collect'],
				['id' => 'mail', 'type' => 'openregister.mail'],
			]
		);

		$this->assertSame(
			[
				['merge' => 'meet', 'consumer' => 'sum'],
				['merge' => 'meet', 'consumer' => 'diff'],
				['merge' => 'meet', 'consumer' => 'gather'],
			],
			(new FlowPerArrivalMerges())->perArrivalConsumers(flow: $flow)
		);
	}

	public function testTheWalkStopsAtAStepThatWaitsForEveryBranch(): void {
		// `again` is a second merge that waits (merge "all"), so what follows it sees the whole set.
		$flow = self::flow(
			meet: ['id' => 'meet', 'type' => 'pass', 'merge' => 'each'],
			after: [
				['id' => 'mid', 'type' => 'pass'],
				['id' => 'again', 'type' => 'pass'],
				['id' => 'sum', 'type' => 'openregister.aggregate'],
			],
			extra: [['from' => 'start', 'to' => 'again']]
		);

		$this->assertSame([], (new FlowPerArrivalMerges())->perArrivalConsumers(flow: $flow));
	}

	public function testAJoinStepAlsoEndsTheWalk(): void {
		$flow = self::flow(
			meet: ['id' => 'meet', 'type' => 'pass', 'merge' => 'each'],
			after: [['id' => 'join', 'type' => 'openregister.join'], ['id' => 'sum', 'type' => 'openregister.aggregate']]
		);

		$this->assertSame([], (new FlowPerArrivalMerges())->perArrivalConsumers(flow: $flow));
	}

	public function testAWaitingMergeOrASingleIncomingStepWarnsAboutNothing(): void {
		$waiting = self::flow(meet: ['id' => 'meet', 'type' => 'pass'], after: [['id' => 'sum', 'type' => 'openregister.aggregate']]);
		$single  = [
			'nodes' => [['id' => 'a', 'type' => 'pass', 'merge' => 'each'], ['id' => 'sum', 'type' => 'openregister.aggregate']],
			'edges' => [['from' => 'start', 'to' => 'a'], ['from' => 'a', 'to' => 'sum']],
		];
		$join    = self::flow(
			meet: ['id' => 'meet', 'type' => 'pass', 'merge' => 'each', 'join' => true],
			after: [['id' => 'sum', 'type' => 'openregister.aggregate']]
		);

		$merges = new FlowPerArrivalMerges();
		$this->assertSame([], $merges->perArrivalConsumers(flow: $waiting));
		$this->assertSame([], $merges->perArrivalConsumers(flow: $single), 'one incoming edge is no merge');
		$this->assertSame([], $merges->perArrivalConsumers(flow: $join), 'an explicit join is no merge');
	}

	public function testALoopBackIsWalkedOnceAndTheMergeItselfIsNoConsumer(): void {
		$flow = self::flow(
			meet: ['id' => 'meet', 'type' => 'openregister.collect', 'merge' => 'each'],
			after: [['id' => 'sum', 'type' => 'openregister.aggregate']],
			extra: [['from' => 'sum', 'to' => 'meet']]
		);

		$this->assertSame([['merge' => 'meet', 'consumer' => 'sum']], (new FlowPerArrivalMerges())->perArrivalConsumers(flow: $flow));
	}

	public function testBranchingAfterTheMergeReachesEveryConsumer(): void {
		$flow = [
			'nodes' => [
				['id' => 'a', 'type' => 'pass'],
				['id' => 'b', 'type' => 'pass'],
				['id' => 'meet', 'type' => 'pass', 'merge' => 'each'],
				['id' => 'left', 'type' => 'openregister.collect'],
				['id' => 'right', 'type' => 'openregister.aggregate'],
			],
			'edges' => [
				['from' => 'a', 'to' => 'meet'],
				['from' => 'b', 'to' => 'meet'],
				['from' => 'meet', 'to' => ['left', 'right']],
			],
		];

		$consumers = array_column((new FlowPerArrivalMerges())->perArrivalConsumers(flow: $flow), 'consumer');
		sort($consumers);
		$this->assertSame(['left', 'right'], $consumers);
	}

	public function testTheWarningNamesTheStepTheMergeAndTheFix(): void {
		$flow = self::flow(meet: ['id' => 'meet', 'type' => 'pass', 'merge' => 'each'], after: [['id' => 'sum', 'type' => 'openregister.aggregate']]);

		$warnings = (new FlowPerArrivalMerges())->perArrivalWarnings(flow: $flow);

		$this->assertCount(1, $warnings);
		$this->assertSame('sum', $warnings[0]['step']);
		$this->assertSame(FlowNodePreflight::REASON_PER_ARRIVAL_MERGE, $warnings[0]['reason']);
		$this->assertSame('', $warnings[0]['type']);
		$this->assertSame('', $warnings[0]['app']);
		$this->assertStringContainsString('Step "sum" reads its whole input as one set', $warnings[0]['detail']);
		$this->assertStringContainsString('Remove merge: "each" from "meet"', $warnings[0]['detail']);
	}

	public function testAnEmptyFlowHasNoWarnings(): void {
		$this->assertSame([], (new FlowPerArrivalMerges())->perArrivalWarnings(flow: []));
	}
}
