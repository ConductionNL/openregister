<?php

/**
 * Unit tests for OptionalFlowNodes and OutboundFlowNodes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener\FlowNodes;

use OCA\OpenRegister\Listener\FlowNodes\OptionalFlowNodes;
use OCA\OpenRegister\Listener\FlowNodes\OutboundFlowNodes;
use OCA\OpenRegister\Service\Flow\Nodes\CodeNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\McpClientNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\WriteFileNodeInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The optional built-ins register in the order code, write-file, MCP client, and an absent one registers nothing.
 *
 *
 * @spec openspec/specs/flow-nodes/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\OptionalFlowNodes::class)]
#[CoversClass(\OCA\OpenRegister\Listener\FlowNodes\OutboundFlowNodes::class)]
class OptionalFlowNodesTest extends TestCase {

	/**
	 * With every optional node present they come in the order code, write-file, MCP client.
	 *
	 * @return void
	 */
	public function testAllPresentRegisterCodeThenWriteFileThenMcpClient(): void {
		$code      = $this->createMock(CodeNodeInterface::class);
		$writeFile = $this->createMock(WriteFileNodeInterface::class);
		$mcpClient = $this->createMock(McpClientNodeInterface::class);

		$nodes = (new OptionalFlowNodes(new OutboundFlowNodes($writeFile, $mcpClient), $code))->nodes();

		$this->assertSame([$code, $writeFile, $mcpClient], $nodes);
	}//end testAllPresentRegisterCodeThenWriteFileThenMcpClient()

	/**
	 * Without any optional node nothing registers.
	 *
	 * @return void
	 */
	public function testNoneRegisterNothing(): void {
		$this->assertSame([], (new OptionalFlowNodes(new OutboundFlowNodes()))->nodes());
	}//end testNoneRegisterNothing()

	/**
	 * An absent node leaves no gap: the list stays a list.
	 *
	 * @return void
	 */
	public function testAnAbsentNodeLeavesNoGap(): void {
		$mcpClient = $this->createMock(McpClientNodeInterface::class);

		$this->assertSame([$mcpClient], (new OptionalFlowNodes(new OutboundFlowNodes(null, $mcpClient)))->nodes());
		$this->assertSame([$mcpClient], (new OutboundFlowNodes(mcpClient: $mcpClient))->nodes());
	}//end testAnAbsentNodeLeavesNoGap()

	/**
	 * The code step alone registers alone.
	 *
	 * @return void
	 */
	public function testTheCodeStepAlone(): void {
		$code = $this->createMock(CodeNodeInterface::class);

		$this->assertSame([$code], (new OptionalFlowNodes(new OutboundFlowNodes(), $code))->nodes());
	}//end testTheCodeStepAlone()
}//end class
