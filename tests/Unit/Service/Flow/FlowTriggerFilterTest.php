<?php

/**
 * Which firings a flow's object triggers accept once the index has matched.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowFiringOrigin;
use OCA\OpenRegister\Service\Flow\FlowLocator;
use OCA\OpenRegister\Service\Flow\FlowTrigger;
use OCA\OpenRegister\Service\Flow\FlowTriggerFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowTriggerFilter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowTrigger::class)]
final class FlowTriggerFilterTest extends TestCase {

	private FlowTriggerFilter $filter;

	protected function setUp(): void {
		parent::setUp();
		$this->filter = new FlowTriggerFilter();
	}//end setUp()

	/**
	 * A graph with one object trigger with this config.
	 *
	 * @param array<string, mixed> $config The trigger config.
	 *
	 * @return array<string, mixed>
	 */
	private function graph(array $config): array {
		return [
			'nodes' => [
				['id' => 't', 'type' => 'openregister.trigger-object', 'config' => $config + ['register' => 'zaken', 'schema' => 'aanvraag']],
				['id' => 'n', 'type' => 'openregister.noop', 'config' => []],
			],
			'edges' => [],
		];
	}//end graph()

	/**
	 * A flow without an object trigger for the event (a legacy column flow), or without a graph, is accepted.
	 *
	 * @return void
	 */
	public function testAFlowWithoutAMatchingTriggerIsAccepted(): void {
		$this->assertTrue($this->filter->accepts(graph: null, trigger: new FlowTrigger(event: 'object.updated', context: [])));
		$this->assertTrue($this->filter->accepts(graph: ['nodes' => [], 'edges' => []], trigger: new FlowTrigger(event: 'object.updated', context: [])));
		$this->assertTrue(
			$this->filter->accepts(graph: $this->graph(['event' => 'object.created', 'changedFields' => ['a']]), trigger: new FlowTrigger(event: 'object.updated', context: ['changedFields' => []]))
		);
	}//end testAFlowWithoutAMatchingTriggerIsAccepted()

	/**
	 * A visibility filter starts the flow only for a firing whose visibility it lists.
	 *
	 * @return void
	 */
	public function testTheVisibilityFilterMatchesOnlyListedVisibilities(): void {
		$graph = $this->graph(['event' => 'object.updated', 'visibility' => ['public']]);

		$this->assertTrue($this->filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.updated', context: ['visibility' => 'public'])));
		$this->assertFalse($this->filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.updated', context: ['visibility' => 'internal'])));
		$this->assertFalse($this->filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.updated', context: [])));
		$this->assertTrue(
			$this->filter->accepts(graph: $this->graph(['event' => 'object.updated']), trigger: new FlowTrigger(event: 'object.updated', context: ['visibility' => 'internal']))
		);
	}//end testTheVisibilityFilterMatchesOnlyListedVisibilities()

	/**
	 * A transition filter starts the flow only when every list it holds contains the transition's value.
	 *
	 * @return void
	 */
	public function testTheTransitionFilterMatchesEveryListItHolds(): void {
		$closing = ['action' => 'close', 'from' => 'open', 'to' => 'closed'];
		$reopening = ['action' => 'reopen', 'from' => 'closed', 'to' => 'open'];

		$toClosed = $this->graph(['event' => 'object.transitioned', 'transition' => ['to' => ['closed']]]);
		$this->assertTrue($this->filter->accepts(graph: $toClosed, trigger: new FlowTrigger(event: 'object.transitioned', context: $closing)));
		$this->assertFalse($this->filter->accepts(graph: $toClosed, trigger: new FlowTrigger(event: 'object.transitioned', context: $reopening)));

		$all = $this->graph(['event' => 'object.transitioned', 'transition' => ['actions' => ['close'], 'from' => ['open'], 'to' => ['closed', 'rejected']]]);
		$this->assertTrue($this->filter->accepts(graph: $all, trigger: new FlowTrigger(event: 'object.transitioned', context: $closing)));
		$this->assertFalse($this->filter->accepts(graph: $all, trigger: new FlowTrigger(event: 'object.transitioned', context: ['from' => 'draft'] + $closing)));

		$any = $this->graph(['event' => 'object.transitioned', 'transition' => []]);
		$this->assertTrue($this->filter->accepts(graph: $any, trigger: new FlowTrigger(event: 'object.transitioned', context: $reopening)));
	}//end testTheTransitionFilterMatchesEveryListItHolds()

	/**
	 * changedFields starts the flow when at least one watched field changed, and never without the list.
	 *
	 * @return void
	 */
	public function testChangedFieldsNeedsAWatchedFieldToHaveChanged(): void {
		$watching = $this->graph(['event' => 'object.updated', 'changedFields' => ['omschrijving']]);
		$this->assertTrue($this->filter->accepts(graph: $watching, trigger: new FlowTrigger(event: 'object.updated', context: ['changedFields' => ['status', 'omschrijving']])));
		$this->assertFalse($this->filter->accepts(graph: $watching, trigger: new FlowTrigger(event: 'object.updated', context: ['changedFields' => ['categorie']])));
		$this->assertFalse($this->filter->accepts(graph: $watching, trigger: new FlowTrigger(event: 'object.updated', context: ['changedFields' => []])));
		$this->assertFalse($this->filter->accepts(graph: $watching, trigger: new FlowTrigger(event: 'object.updated', context: [])));
		$this->assertFalse($this->filter->accepts(graph: $watching, trigger: new FlowTrigger(event: 'object.updated', context: ['changedFields' => 'omschrijving'])));
	}//end testChangedFieldsNeedsAWatchedFieldToHaveChanged()

	/**
	 * An unfiltered trigger on the event accepts every firing.
	 *
	 * @return void
	 */
	public function testAnUnfilteredTriggerAcceptsEverything(): void {
		$this->assertTrue($this->filter->accepts(graph: $this->graph(['event' => 'object.updated']), trigger: new FlowTrigger(event: 'object.updated', context: [])));
	}//end testAnUnfilteredTriggerAcceptsEverything()

	/**
	 * With two triggers on the event, one accepting is enough.
	 *
	 * @return void
	 */
	public function testOneAcceptingTriggerOfSeveralIsEnough(): void {
		$graph = $this->graph(['event' => 'object.updated', 'changedFields' => ['a']]);
		$graph['nodes'][] = ['id' => 't2', 'type' => 'openregister.trigger-object', 'config' => ['event' => 'object.updated', 'changedFields' => ['b']]];

		$this->assertTrue($this->filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.updated', context: ['changedFields' => ['b']])));
		$this->assertFalse($this->filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.updated', context: ['changedFields' => ['c']])));
	}//end testOneAcceptingTriggerOfSeveralIsEnough()

	/**
	 * `ignoreWritesFrom` matches the writing flow by uuid, case-insensitively, without a lookup.
	 *
	 * @return void
	 */
	public function testIgnoreWritesFromMatchesTheWriterByUuid(): void {
		$writer = 'aaaaaaaa-1111-4111-8111-111111111111';
		$graph = $this->graph(['event' => 'object.created', 'ignoreWritesFrom' => [strtoupper($writer)]]);

		$this->assertFalse($this->filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.created', context: [FlowFiringOrigin::FLOW => $writer])));
		$this->assertTrue($this->filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.created', context: [FlowFiringOrigin::FLOW => 'bbbbbbbb-2222-4222-8222-222222222222'])));
		$this->assertTrue($this->filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.created', context: [])));
	}//end testIgnoreWritesFromMatchesTheWriterByUuid()

	/**
	 * A slug in `ignoreWritesFrom` is resolved in the holder flow's organisation, so a flow ignores its sibling's writes by slug.
	 *
	 * @return void
	 */
	public function testIgnoreWritesFromResolvesASlugFromTheHolderFlow(): void {
		$writer = 'aaaaaaaa-1111-4111-8111-111111111111';
		$locator = $this->createMock(FlowLocator::class);
		$locator->method('resolveFlowReference')->willReturnCallback(
			static fn (string $reference, ?string $fromFlowId): ?string => ($reference === 'issue-sync' && $fromFlowId === 'holder-flow') ? $writer : null
		);
		$filter = new FlowTriggerFilter(locator: $locator);
		$graph  = $this->graph(['event' => 'object.updated', 'ignoreWritesFrom' => ['issue-sync']]);

		$fromHolder = [FlowFiringOrigin::FLOW => $writer, FlowTriggerFilter::HOLDER => 'holder-flow'];
		$this->assertFalse($filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.updated', context: $fromHolder)));
		$this->assertTrue($filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.updated', context: [FlowFiringOrigin::FLOW => $writer, FlowTriggerFilter::HOLDER => 'other-flow'])));
		$this->assertTrue($filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.updated', context: [FlowFiringOrigin::FLOW => $writer])));
		$this->assertTrue($this->filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.updated', context: $fromHolder)));
	}//end testIgnoreWritesFromResolvesASlugFromTheHolderFlow()

	/**
	 * A malformed node is skipped, a trigger for another event is not consulted, and an empty `ignoreWritesFrom` entry names no writer.
	 *
	 * @return void
	 */
	public function testMalformedNodesAndOtherEventsAreSkippedAndAnEmptyEntryNamesNoWriter(): void {
		$graph             = $this->graph(['event' => 'object.updated', 'visibility' => ['public']]);
		$graph['nodes'][]  = 'not-a-node';
		$graph['nodes'][]  = ['type' => 'openregister.trigger-object', 'config' => ['event' => 'object.created', 'visibility' => ['never']]];
		$context           = ['visibility' => 'public'];

		$this->assertTrue($this->filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.updated', context: $context)));
		$this->assertFalse($this->filter->accepts(graph: $graph, trigger: new FlowTrigger(event: 'object.updated', context: ['visibility' => 'private'])));

		$ignoring = $this->graph(['event' => 'object.updated', 'ignoreWritesFrom' => ['']]);
		$this->assertTrue($this->filter->accepts(graph: $ignoring, trigger: new FlowTrigger(event: 'object.updated', context: [FlowFiringOrigin::FLOW => ''])));
	}//end testMalformedNodesAndOtherEventsAreSkippedAndAnEmptyEntryNamesNoWriter()

	/**
	 * Only a filtered event, or a change a flow run wrote, needs the graph.
	 *
	 * @return void
	 */
	public function testOnlyAFilteredEventOrAFlowWrittenChangeNeedsTheGraph(): void {
		$this->assertTrue($this->filter->needsGraph(event: 'object.updated', context: []));
		$this->assertTrue($this->filter->needsGraph(event: 'object.noteAdded', context: []));
		$this->assertTrue($this->filter->needsGraph(event: 'object.created', context: [FlowFiringOrigin::FLOW => 'flow-a']));
		$this->assertFalse($this->filter->needsGraph(event: 'object.created', context: []));
		$this->assertFalse($this->filter->needsGraph(event: 'object.created', context: [FlowFiringOrigin::FLOW => '  ']));
	}//end testOnlyAFilteredEventOrAFlowWrittenChangeNeedsTheGraph()
}//end class
