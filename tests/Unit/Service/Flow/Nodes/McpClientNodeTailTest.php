<?php

/**
 * McpClientNodeTailTest: the scopes the step is offered in, and a tool error with no text.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\McpToolCallRefused;
use OCA\OpenRegister\Kernel\Contracts\McpToolCallerInterface;
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowItemShape;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowValueRenderer;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use OCA\OpenRegister\Service\Flow\Nodes\McpClientNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(McpClientNode::class)]
#[UsesClass(FlowNodeCall::class)]
#[UsesClass(FlowItems::class)]
#[UsesClass(FlowItemOptions::class)]
#[UsesClass(FlowValueTemplate::class)]
#[UsesClass(FlowValueRenderer::class)]
#[UsesClass(FlowItemShape::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\McpEndpoint::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\McpToolCall::class)]
class McpClientNodeTailTest extends TestCase {

	private McpToolCallerInterface&MockObject $caller;

	private McpClientNode $node;

	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $params = []): string => vsprintf($text, $params)
		);

		$this->caller = $this->createMock(McpToolCallerInterface::class);
		$this->node   = new McpClientNode($this->caller, $l10n, $this->createMock(IURLGenerator::class));
	}//end setUp()

	public function testTheStepIsOfferedToAdminsAndUsersOnly(): void {
		$this->assertTrue($this->node->isAvailableForScope(IManager::SCOPE_ADMIN));
		$this->assertTrue($this->node->isAvailableForScope(IManager::SCOPE_USER));
		$this->assertFalse($this->node->isAvailableForScope(99));
	}//end testTheStepIsOfferedToAdminsAndUsersOnly()

	public function testAToolErrorWithoutTextSaysNoDetailsWereGiven(): void {
		$this->caller->method('callTool')->willReturn(['content' => [], 'structuredContent' => null, 'isError' => true]);

		$this->expectException(McpToolCallRefused::class);
		$this->expectExceptionMessage('The MCP tool lookup reported an error: no details given');
		$this->node->execute(new FlowNodeCall(
			items: [['json' => ['name' => 'Ada']]],
			config: ['serverUrl' => 'https://mcp.example.org/mcp', 'toolName' => 'lookup', 'arguments' => []]
		));
	}//end testAToolErrorWithoutTextSaysNoDetailsWereGiven()
}//end class
