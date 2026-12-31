<?php

/**
 * Unit tests for FlowGraphDocument.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\FlowGraphDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowGraphDocument::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class FlowGraphDocumentTest extends TestCase {

	/**
	 * A flow with the given graph.
	 *
	 * @param array<int, mixed> $nodes The nodes.
	 * @param array<int, mixed> $edges The edges.
	 *
	 * @return Flow
	 */
	private function flow(array $nodes = [], array $edges = []): Flow {
		$flow = new Flow();
		$flow->setNodes($nodes);
		$flow->setEdges($edges);

		return $flow;
	}//end flow()

	/**
	 * The document holds the nodes and the edges, empty when the flow has none.
	 *
	 * @return void
	 */
	public function testOfReturnsNodesAndEdges(): void {
		self::assertSame(
			['nodes' => [['id' => 'a']], 'edges' => [['from' => 'a', 'to' => 'b']]],
			FlowGraphDocument::of($this->flow([['id' => 'a']], [['from' => 'a', 'to' => 'b']]))
		);
		self::assertSame(['nodes' => [], 'edges' => []], FlowGraphDocument::of(new Flow()));
	}//end testOfReturnsNodesAndEdges()

	/**
	 * A typed node counts as a step.
	 *
	 * @return void
	 */
	public function testTypedNodeIsAStep(): void {
		self::assertTrue(FlowGraphDocument::hasSteps(['nodes' => [['id' => 'a', 'type' => 'http']], 'edges' => []]));
	}//end testTypedNodeIsAStep()

	/**
	 * A typed edge counts as a step too.
	 *
	 * @return void
	 */
	public function testTypedEdgeIsAStep(): void {
		self::assertTrue(FlowGraphDocument::hasSteps(['nodes' => [], 'edges' => [['type' => 'condition']]]));
	}//end testTypedEdgeIsAStep()

	/**
	 * Blank types, missing types and non-array entries are not steps.
	 *
	 * @return void
	 */
	public function testBlankMissingAndMalformedEntriesAreNotSteps(): void {
		self::assertFalse(FlowGraphDocument::hasSteps(['nodes' => [['id' => 'a', 'type' => '  '], ['id' => 'b'], 'x', null], 'edges' => [['type' => '']]]));
		self::assertFalse(FlowGraphDocument::hasSteps([]));
		self::assertFalse(FlowGraphDocument::hasSteps(['nodes' => null, 'edges' => 'edges']));
	}//end testBlankMissingAndMalformedEntriesAreNotSteps()

	/**
	 * Editing the graph, the limits or the execution mode changes the signature.
	 *
	 * @return void
	 */
	public function testSignatureChangesWithTheDefinition(): void {
		$base = FlowGraphDocument::signature($this->flow([['id' => 'a']]));

		self::assertSame($base, FlowGraphDocument::signature($this->flow([['id' => 'a']])));
		self::assertNotSame($base, FlowGraphDocument::signature($this->flow([['id' => 'b']])));
		self::assertNotSame($base, FlowGraphDocument::signature($this->flow([['id' => 'a']], [['from' => 'a', 'to' => 'b']])));

		$limited = $this->flow([['id' => 'a']]);
		$limited->setLimits(['maxSteps' => 5]);
		self::assertNotSame($base, FlowGraphDocument::signature($limited));

		$sync = $this->flow([['id' => 'a']]);
		$sync->setExecutionMode('sync');
		self::assertNotSame($base, FlowGraphDocument::signature($sync));
	}//end testSignatureChangesWithTheDefinition()

	/**
	 * Metadata edits do not read as definition edits.
	 *
	 * @return void
	 */
	public function testMetadataEditsKeepTheSignature(): void {
		$flow = $this->flow([['id' => 'a']]);
		$before = FlowGraphDocument::signature($flow);

		$flow->setName('renamed');
		$flow->setNotes('a note');
		$flow->setEnabled(true);

		self::assertSame($before, FlowGraphDocument::signature($flow));
	}//end testMetadataEditsKeepTheSignature()
}//end class
