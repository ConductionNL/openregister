<?php

/**
 * McpClientNode: config checks, per-item templating, the acting identity and tool errors.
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

use OCA\OpenRegister\Kernel\Contracts\McpToolCall;
use OCA\OpenRegister\Kernel\Contracts\McpToolCallerInterface;
use OCA\OpenRegister\Kernel\Contracts\McpToolCallRefused;
use OCA\OpenRegister\Service\Flow\FlowCredentialIdentity;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\Nodes\McpClientNode;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\McpClientNode::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowValueTemplate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowValueRenderer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\NodeFormField::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\McpEndpoint::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\McpToolCall::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\McpToolCallRefused::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\FlowFieldPath::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\McpStepConfig::class)]
class McpClientNodeTest extends TestCase {

	/**
	 * The tool caller.
	 *
	 * @var McpToolCallerInterface&MockObject
	 */
	private McpToolCallerInterface&MockObject $caller;

	/**
	 * The node under test.
	 *
	 * @var McpClientNode
	 */
	private McpClientNode $node;

	private const CONFIG = [
		'serverUrl' => 'https://mcp.example.org/mcp',
		'toolName' => 'lookup',
		'arguments' => ['query' => '{{ name }}', 'limit' => 3],
	];

	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $params = []): string => vsprintf($text, $params)
		);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('imagePath')->willReturn('/core/img/actions/external.svg');

		$this->caller = $this->createMock(McpToolCallerInterface::class);
		$this->node   = new McpClientNode($this->caller, $l10n, $urls);
	}//end setUp()

	private static function item(array $json): array {
		return ['json' => $json];
	}//end item()

	private static function toolAnswer(string $text, bool $isError = false): array {
		return ['content' => [['type' => 'text', 'text' => $text]], 'structuredContent' => null, 'isError' => $isError];
	}//end toolAnswer()

	public function testItIsTheMcpClientType(): void {
		$this->assertSame('openregister.mcp-client', $this->node->getId());
		$this->assertSame('Call an MCP tool', $this->node->getDisplayName());
		$this->assertSame('serviceTask', $this->node->getKind());
		$this->assertSame('integrations', $this->node->getCategory());
	}//end testItIsTheMcpClientType()

	public function testThePaletteDescribesTheStepAndUsesTheCoreExternalIcon(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->expects($this->once())->method('imagePath')
			->with('core', 'actions/external.svg')
			->willReturn('/core/img/actions/external.svg');
		$node = new McpClientNode($this->caller, $l10n, $urls);

		$this->assertSame(
			'Call a tool on an external MCP server for each item and add its answer to the item.',
			$node->getDescription()
		);
		$this->assertSame('/core/img/actions/external.svg', $node->getIcon());
	}//end testThePaletteDescribesTheStepAndUsesTheCoreExternalIcon()

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function badConfigs(): array {
		return [
			'no server' => [['toolName' => 'lookup']],
			'not http' => [['serverUrl' => 'file:///etc/passwd', 'toolName' => 'lookup']],
			'no host' => [['serverUrl' => 'https://', 'toolName' => 'lookup']],
			'no tool' => [['serverUrl' => 'https://mcp.example.org/mcp']],
			'blank tool' => [['serverUrl' => 'https://mcp.example.org/mcp', 'toolName' => ' ']],
			'arguments a list' => [[...self::CONFIG, 'arguments' => [1, 2]]],
			'arguments bad json' => [[...self::CONFIG, 'arguments' => '{nope']],
			'credential not a string' => [[...self::CONFIG, 'credentialId' => 12]],
			'result key with a dot' => [[...self::CONFIG, 'resultKey' => 'a.b']],
		];
	}//end badConfigs()

	/**
	 * @param array<string, mixed> $config The config.
	 *
	 * @return void
	 */
	#[DataProvider('badConfigs')]
	public function testABadConfigIsRefused(array $config): void {
		$this->expectException(UnexpectedValueException::class);
		$this->node->validateConfig($config);
	}//end testABadConfigIsRefused()

	public function testArgumentsWrittenAsJsonAreAccepted(): void {
		$this->node->validateConfig([...self::CONFIG, 'arguments' => '{"query": "x"}']);
		$this->node->validateConfig([...self::CONFIG, 'arguments' => '']);
		$this->addToAssertionCount(1);
	}//end testArgumentsWrittenAsJsonAreAccepted()

	public function testNoItemsCallsNothing(): void {
		$this->caller->expects($this->never())->method('callTool');
		$this->assertSame([], $this->node->execute(new FlowNodeCall(items: [], config: self::CONFIG)));
	}//end testNoItemsCallsNothing()

	/**
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	public function testEachItemCallsTheToolWithItsOwnArgumentsAndCarriesTheAnswer(): void {
		$calls = [];
		$this->caller->method('callTool')->willReturnCallback(
			function (McpToolCall $call) use (&$calls): array {
				$calls[] = [$call->endpoint->url, $call->toolName, $call->arguments, $call->endpoint->credentialId, $call->endpoint->actingUserId];
				return self::toolAnswer('found '.$call->arguments['query']);
			}
		);

		$out = $this->node->execute(new FlowNodeCall(
			items: [self::item(['name' => 'Ada']), self::item(['name' => 'Bob'])],
			config: self::CONFIG
		));

		$this->assertSame(
			[
				['https://mcp.example.org/mcp', 'lookup', ['query' => 'Ada', 'limit' => 3], null, null],
				['https://mcp.example.org/mcp', 'lookup', ['query' => 'Bob', 'limit' => 3], null, null],
			],
			$calls
		);
		$this->assertCount(2, $out);
		$this->assertSame('Ada', $out[0]['json']['name']);
		$this->assertSame('found Ada', $out[0]['json']['mcp']['text']);
		$this->assertFalse($out[0]['json']['mcp']['isError']);
		$this->assertSame([['type' => 'text', 'text' => 'found Bob']], $out[1]['json']['mcp']['content']);
		$this->assertSame(['item' => 1], $out[1][FlowItems::PAIRED_ITEM]);
	}//end testEachItemCallsTheToolWithItsOwnArgumentsAndCarriesTheAnswer()

	/**
	 * The step names its credential by id only; the call carries that id and the run's credential identity, and the broker resolves it.
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#scenario-the-credential-never-appears-in-the-flow
	 *
	 * @return void
	 */
	public function testTheCredentialResolvesAsTheRunsCredentialIdentity(): void {
		$this->caller->expects($this->once())->method('callTool')->with(
			$this->callTo(url: 'https://mcp.example.org/mcp', toolName: 'lookup', credentialId: 'cred-1', actingUserId: 'owner-uid')
		)->willReturn(self::toolAnswer('ok'));

		$this->node->execute(new FlowNodeCall(
			items: [self::item(['name' => 'Ada'])],
			config: [...self::CONFIG, 'credentialId' => ' cred-1 '],
			context: [FlowCredentialIdentity::CONTEXT_KEY => 'owner-uid', FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => 'runner-uid']
		));
	}//end testTheCredentialResolvesAsTheRunsCredentialIdentity()

	public function testWithoutACredentialIdentityTheRunAsUserIsUsed(): void {
		$this->caller->expects($this->once())->method('callTool')->with(
			$this->callTo(url: null, toolName: null, credentialId: null, actingUserId: 'runner-uid')
		)->willReturn(self::toolAnswer('ok'));

		$this->node->execute(new FlowNodeCall(
			items: [self::item([])],
			config: [...self::CONFIG, 'arguments' => []],
			context: [FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => 'runner-uid']
		));
	}//end testWithoutACredentialIdentityTheRunAsUserIsUsed()

	/**
	 * A tool call to this server and tool (null: any) with this credential and acting user.
	 *
	 * @param string|null $url          The server URL, or null for any.
	 * @param string|null $toolName     The tool, or null for any.
	 * @param string|null $credentialId The credential.
	 * @param string|null $actingUserId The acting user.
	 *
	 * @return \PHPUnit\Framework\Constraint\Callback<McpToolCall>
	 */
	private function callTo(?string $url, ?string $toolName, ?string $credentialId, ?string $actingUserId): \PHPUnit\Framework\Constraint\Callback {
		return $this->callback(
			static fn (McpToolCall $call): bool => ($url === null || $call->endpoint->url === $url)
				&& ($toolName === null || $call->toolName === $toolName)
				&& $call->endpoint->credentialId === $credentialId
				&& $call->endpoint->actingUserId === $actingUserId
		);
	}//end callTo()

	public function testAToolErrorFailsTheItem(): void {
		$this->caller->method('callTool')->willReturn(self::toolAnswer('quota exceeded', true));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The MCP tool lookup reported an error: quota exceeded');
		$this->node->execute(new FlowNodeCall(items: [self::item(['name' => 'Ada'])], config: self::CONFIG));
	}//end testAToolErrorFailsTheItem()

	public function testAToolErrorIsKeptWhenTheStepKeepsGoing(): void {
		$this->caller->method('callTool')->willReturn(self::toolAnswer('quota exceeded', true));

		$out = $this->node->execute(new FlowNodeCall(
			items: [self::item(['name' => 'Ada'])],
			config: [...self::CONFIG, 'continueOnToolError' => true, 'resultKey' => 'answer']
		));

		$this->assertTrue($out[0]['json']['answer']['isError']);
		$this->assertSame('quota exceeded', $out[0]['json']['answer']['text']);
		$this->assertArrayNotHasKey('mcp', $out[0]['json']);
	}//end testAToolErrorIsKeptWhenTheStepKeepsGoing()

	public function testARefusedCallFailsTheItemWithTheReason(): void {
		$this->caller->method('callTool')->willThrowException(new McpToolCallRefused('The MCP server could not be reached.'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The MCP server could not be reached.');
		$this->node->execute(new FlowNodeCall(items: [self::item(['name' => 'Ada'])], config: self::CONFIG));
	}//end testARefusedCallFailsTheItemWithTheReason()

	public function testTheFormDescribesEveryKeyItReads(): void {
		$keys = array_column($this->node->configForm(), 'key');
		$this->assertSame($this->node->configKeys(), $keys);
	}//end testTheFormDescribesEveryKeyItReads()

	public function testTheFormFieldsKeepTheirLabelsTypesHelpAndRequiredFlags(): void {
		$expected = [
			['key' => 'serverUrl', 'label' => 'MCP server address', 'type' => 'text', 'required' => true, 'help' => 'The address of the server\'s MCP endpoint, starting with https://.'],
			['key' => 'toolName', 'label' => 'Tool', 'type' => 'text', 'required' => true, 'help' => 'The name of the tool to call. May use {{ field }} from the item.'],
			['key' => 'arguments', 'label' => 'Arguments', 'type' => 'textarea', 'help' => 'The tool\'s arguments as a JSON object. Values may use {{ field }} from the item.'],
			['key' => 'credentialId', 'label' => 'Credential', 'type' => 'text', 'help' => 'The id of a stored credential that signs in to the server. Leave empty for a server that needs no sign-in.'],
			['key' => 'resultKey', 'label' => 'Result field', 'type' => 'text', 'help' => 'The field on the item that receives the answer. Defaults to mcp.'],
			['key' => 'continueOnToolError', 'label' => 'Keep going when the tool reports an error', 'type' => 'boolean', 'help' => 'When on, an error the tool reports is added to the item instead of failing it.'],
		];

		// Field order is the form's order; the order of the keys inside a field is not part of the contract.
		$this->assertEquals($expected, $this->node->configForm());
	}//end testTheFormFieldsKeepTheirLabelsTypesHelpAndRequiredFlags()
}//end class
