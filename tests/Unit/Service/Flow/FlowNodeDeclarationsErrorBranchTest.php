<?php

/**
 * Unit test for FlowNodeDeclarations' error-branch refusal: a node with
 * onError "branch" is accepted only when an edge leaves its "error" output.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Flow\FlowNodeDeclarations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowNodeDeclarations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowErrorPolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowStepRetry::class)]
class FlowNodeDeclarationsErrorBranchTest extends TestCase {

	/**
	 * Whether extract() accepts a flow whose node "map" branches on error, with these edges.
	 *
	 * @param array<int, mixed> $edges The flow's edges.
	 *
	 * @return bool
	 */
	private function accepts(array $edges): bool {
		$flow = [
			'nodes' => [
				['id' => 'map', 'type' => 'openregister.map', 'onError' => 'branch'],
				['id' => 'notify', 'type' => 'openregister.notify'],
			],
			'edges' => $edges,
		];
		try {
			(new FlowNodeDeclarations())->extract(flow: $flow);
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('Flow node "map" sets onError to "branch"', $e->getMessage());
			return false;
		}

		return true;
	}//end accepts()

	/**
	 * An edge from the node's error output satisfies the branch.
	 *
	 * @return void
	 */
	public function testAnErrorEdgeFromTheNodeIsAccepted(): void {
		$this->assertTrue($this->accepts(edges: [['from' => 'map', 'fromExit' => 'error', 'to' => 'notify']]));
	}//end testAnErrorEdgeFromTheNodeIsAccepted()

	/**
	 * The edge may name the node in a list of sources, with whitespace around the exit and the id.
	 *
	 * @return void
	 */
	public function testAnErrorEdgeFromAListOfSourcesIsAccepted(): void {
		$this->assertTrue($this->accepts(edges: [['from' => ['other', ' map '], 'fromExit' => ' error ', 'to' => 'notify']]));
	}//end testAnErrorEdgeFromAListOfSourcesIsAccepted()

	/**
	 * Without edges the node is refused.
	 *
	 * @return void
	 */
	public function testNoEdgesIsRefused(): void {
		$this->assertFalse($this->accepts(edges: []));
	}//end testNoEdgesIsRefused()

	/**
	 * An edge from the node's normal output, an edge that is no object and an error edge
	 * from another node do not satisfy the branch.
	 *
	 * @return void
	 */
	public function testOtherEdgesAreRefused(): void {
		$this->assertFalse(
			$this->accepts(
				edges: [
					['from' => 'map', 'to' => 'notify'],
					'map',
					['from' => 'notify', 'fromExit' => 'error', 'to' => 'map'],
				]
			)
		);
	}//end testOtherEdgesAreRefused()

	/**
	 * A node that does not branch on error needs no error edge.
	 *
	 * @return void
	 */
	public function testANodeThatDoesNotBranchNeedsNoErrorEdge(): void {
		$flow = ['nodes' => [['id' => 'map', 'type' => 'openregister.map']], 'edges' => []];
		$this->assertIsArray((new FlowNodeDeclarations())->extract(flow: $flow));
	}//end testANodeThatDoesNotBranchNeedsNoErrorEdge()
}//end class
