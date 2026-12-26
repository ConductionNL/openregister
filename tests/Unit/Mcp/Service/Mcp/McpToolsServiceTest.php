<?php

declare(strict_types=1);

/**
 * McpToolsService Unit Tests
 *
 * Tests the provider-aggregator behaviour introduced by the
 * ai-chat-companion-orchestrator change: McpToolsService no longer owns
 * the registers/schemas/objects logic itself — it enumerates the
 * registered IMcpToolProvider implementations, aggregates their tool
 * descriptors, enforces the `{appId}.` namespace prefix, and routes
 * callTool()/invokeTool() to the owning provider. The relocated CRUD
 * logic is exercised by the per-provider tests under tests/Unit/Mcp/BuiltIn.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Service\Mcp
 * @author   OpenRegister Team
 * @license  EUPL-1.2
 * @link     https://github.com/OpenRegister/OpenRegister
 */

namespace OCA\OpenRegister\Tests\Unit\Mcp\Service\Mcp;

use InvalidArgumentException;
use OCA\OpenRegister\Mcp\IMcpToolProvider;
use OCA\OpenRegister\Mcp\Service\Mcp\McpToolsService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for McpToolsService (provider aggregator).
 */
class McpToolsServiceTest extends TestCase {

	/** @var LoggerInterface&MockObject */
	private $logger;

	protected function setUp(): void {
		parent::setUp();
		$this->logger = $this->createMock(LoggerInterface::class);

	}//end setUp()

	/**
	 * Build a stub IMcpToolProvider.
	 *
	 * @param string $appId App id returned by getAppId()
	 * @param array<int, array<string, mixed>> $tools Descriptors returned by getTools()
	 * @param array<string, mixed>|\Throwable|null $invoke Result returned (or thrown) by invokeTool(); null = not configured
	 *
	 * @return IMcpToolProvider&MockObject
	 */
	private function stubProvider(string $appId, array $tools = [], $invoke = null): IMcpToolProvider {
		$provider = $this->createMock(IMcpToolProvider::class);
		$provider->method('getAppId')->willReturn($appId);
		$provider->method('getTools')->willReturn($tools);

		if ($invoke instanceof \Throwable) {
			$provider->method('invokeTool')->willThrowException($invoke);
		} elseif ($invoke !== null) {
			$provider->method('invokeTool')->willReturn($invoke);
		}

		return $provider;
	}//end stubProvider()

	/**
	 * Build a single tool descriptor.
	 *
	 * @param string $id Tool id
	 *
	 * @return array<string, mixed>
	 */
	private function descriptor(string $id): array {
		return [
			'id' => $id,
			'name' => $id,
			'description' => 'desc for ' . $id,
			'inputSchema' => ['type' => 'object', 'properties' => [], 'required' => []],
		];

	}//end descriptor()

	// ── listTools() ────────────────────────────────────────────────

	public function testListToolsAggregatesAcrossProviders(): void {
		$a = $this->stubProvider('foo', [$this->descriptor('foo.one'), $this->descriptor('foo.two')]);
		$b = $this->stubProvider('bar', [$this->descriptor('bar.alpha')]);

		$service = new McpToolsService([$a, $b], $this->logger);
		$result = $service->listTools();

		$this->assertArrayHasKey('tools', $result);
		$ids = array_column($result['tools'], 'id');
		$this->assertSame(['foo.one', 'foo.two', 'bar.alpha'], $ids);

	}//end testListToolsAggregatesAcrossProviders()

	public function testListToolsEmptyWhenNoProviders(): void {
		$service = new McpToolsService([], $this->logger);
		$this->assertSame(['tools' => []], $service->listTools());

	}//end testListToolsEmptyWhenNoProviders()

	public function testListToolsDropsDescriptorWithNonConformingNamespacePrefix(): void {
		$provider = $this->stubProvider(
			'foo',
			[$this->descriptor('foo.good'), $this->descriptor('bar.bad'), $this->descriptor('')]
		);

		// Two malformed descriptors → two warnings.
		$this->logger->expects($this->exactly(2))->method('warning');

		$service = new McpToolsService([$provider], $this->logger);
		$result = $service->listTools();

		$this->assertSame(['foo.good'], array_column($result['tools'], 'id'));

	}//end testListToolsDropsDescriptorWithNonConformingNamespacePrefix()

	public function testListToolsKeepsExactPrefixMatchesOnly(): void {
		// "foobar.x" must NOT be accepted as belonging to app "foo" — the
		// separator dot is required, so "foo." is the prefix, not "foo".
		$provider = $this->stubProvider('foo', [$this->descriptor('foobar.x'), $this->descriptor('foo.y')]);
		$this->logger->expects($this->once())->method('warning');

		$service = new McpToolsService([$provider], $this->logger);
		$this->assertSame(['foo.y'], array_column($service->listTools()['tools'], 'id'));

	}//end testListToolsKeepsExactPrefixMatchesOnly()

	// ── callTool() ─────────────────────────────────────────────────

	public function testCallToolRoutesToOwningProviderAndWrapsSuccess(): void {
		$provider = $this->createMock(IMcpToolProvider::class);
		$provider->method('getAppId')->willReturn('foo');
		$provider->method('getTools')->willReturn([$this->descriptor('foo.do')]);
		$provider->expects($this->once())
			->method('invokeTool')
			->with('foo.do', ['k' => 'v'])
			->willReturn(['answer' => 42]);

		$service = new McpToolsService([$provider], $this->logger);
		$result = $service->callTool('foo.do', ['k' => 'v']);

		$this->assertFalse($result['isError']);
		$this->assertSame('text', $result['content'][0]['type']);
		$decoded = json_decode($result['content'][0]['text'], true);
		$this->assertSame(['answer' => 42], $decoded);

	}//end testCallToolRoutesToOwningProviderAndWrapsSuccess()

	public function testCallToolThrowsOnUnknownTool(): void {
		$service = new McpToolsService([$this->stubProvider('foo', [$this->descriptor('foo.x')])], $this->logger);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown tool: bar.nope');
		$service->callTool('bar.nope', []);

	}//end testCallToolThrowsOnUnknownTool()

	public function testCallToolThrowsWhenPrefixMatchesButToolNotListed(): void {
		// Provider owns the "foo." namespace but does not list "foo.ghost".
		$service = new McpToolsService([$this->stubProvider('foo', [$this->descriptor('foo.real')])], $this->logger);

		$this->expectException(InvalidArgumentException::class);
		$service->callTool('foo.ghost', []);

	}//end testCallToolThrowsWhenPrefixMatchesButToolNotListed()

	public function testCallToolWrapsProviderExceptionAsErrorEnvelope(): void {
		$provider = $this->stubProvider(
			'foo',
			[$this->descriptor('foo.boom')],
			new \RuntimeException('kaboom')
		);
		$this->logger->expects($this->once())->method('error');

		$service = new McpToolsService([$provider], $this->logger);
		$result = $service->callTool('foo.boom', []);

		$this->assertTrue($result['isError']);
		$decoded = json_decode($result['content'][0]['text'], true);
		$this->assertSame(['error' => 'kaboom'], $decoded);

	}//end testCallToolWrapsProviderExceptionAsErrorEnvelope()

	public function testCallToolLogsDebugOnEveryCall(): void {
		$provider = $this->stubProvider('foo', [$this->descriptor('foo.x')], ['ok' => true]);
		$this->logger->expects($this->once())
			->method('debug')
			->with($this->stringContains('Tool call'), ['tool' => 'foo.x', 'argumentNames' => ['bsn']]);

		$service = new McpToolsService([$provider], $this->logger);
		$service->callTool('foo.x', ['bsn' => '999993653']);

	}//end testCallToolLogsDebugOnEveryCall()

	public function testCallToolFirstMatchingProviderWins(): void {
		$first = $this->createMock(IMcpToolProvider::class);
		$first->method('getAppId')->willReturn('foo');
		$first->method('getTools')->willReturn([$this->descriptor('foo.x')]);
		$first->expects($this->once())->method('invokeTool')->willReturn(['from' => 'first']);

		$second = $this->createMock(IMcpToolProvider::class);
		$second->method('getAppId')->willReturn('foo');
		$second->method('getTools')->willReturn([$this->descriptor('foo.x')]);
		$second->expects($this->never())->method('invokeTool');

		$service = new McpToolsService([$first, $second], $this->logger);
		$result = $service->callTool('foo.x', []);

		$this->assertSame(['from' => 'first'], json_decode($result['content'][0]['text'], true));

	}//end testCallToolFirstMatchingProviderWins()

	/**
	 * Build a descriptor whose namespaced `id` differs from its short `name`.
	 *
	 * The standard {@see descriptor()} helper sets `name === id` and so
	 * doesn't exercise the short-name resolution branch — this helper is
	 * for the spec-compliant case where the MCP client invokes the tool
	 * by its short `name` ("registers") rather than its namespaced `id`
	 * ("foo.registers").
	 *
	 * @param string $id Namespaced descriptor id (e.g. "foo.registers")
	 * @param string $shortName Short MCP name (e.g. "registers")
	 *
	 * @return array<string, mixed>
	 */
	private function namedDescriptor(string $id, string $shortName): array {
		return [
			'id' => $id,
			'name' => $shortName,
			'description' => 'desc for ' . $id,
			'inputSchema' => ['type' => 'object', 'properties' => [], 'required' => []],
		];

	}//end namedDescriptor()

	public function testCallToolResolvesByShortNameAndForwardsNamespacedIdToProvider(): void {
		// MCP-spec-compliant client sends the short `name` ("registers"),
		// but the provider's invokeTool() must still receive the namespaced
		// `id` ("foo.registers") so any provider that multiplexes on
		// $toolId sees the canonical form.
		$provider = $this->createMock(IMcpToolProvider::class);
		$provider->method('getAppId')->willReturn('foo');
		$provider->method('getTools')->willReturn([$this->namedDescriptor('foo.registers', 'registers')]);
		$provider->expects($this->once())
			->method('invokeTool')
			->with('foo.registers', ['action' => 'list'])
			->willReturn(['count' => 3]);

		$service = new McpToolsService([$provider], $this->logger);
		$result = $service->callTool('registers', ['action' => 'list']);

		$this->assertFalse($result['isError']);
		$this->assertSame(['count' => 3], json_decode($result['content'][0]['text'], true));

	}//end testCallToolResolvesByShortNameAndForwardsNamespacedIdToProvider()

	public function testCallToolLogsWarningOnShortNameCollisionAcrossProviders(): void {
		// Two providers each expose a tool with the same short name "registers".
		// First-wins: only $a->invokeTool() runs; $b->invokeTool() must not be
		// called. A single warning surfaces in the application log so the
		// ambiguity isn't silent.
		$a = $this->createMock(IMcpToolProvider::class);
		$a->method('getAppId')->willReturn('foo');
		$a->method('getTools')->willReturn([$this->namedDescriptor('foo.registers', 'registers')]);
		$a->expects($this->once())->method('invokeTool')->willReturn(['from' => 'foo']);

		$b = $this->createMock(IMcpToolProvider::class);
		$b->method('getAppId')->willReturn('bar');
		$b->method('getTools')->willReturn([$this->namedDescriptor('bar.registers', 'registers')]);
		$b->expects($this->never())->method('invokeTool');

		$this->logger->expects($this->once())
			->method('warning')
			->with(
				$this->stringContains('Short-name tool collision'),
				$this->callback(static function (array $context): bool {
					return $context['tool'] === 'registers'
						&& $context['winningAppId'] === 'foo'
						&& $context['collisionCount'] === 1;
				})
			);

		$service = new McpToolsService([$a, $b], $this->logger);
		$result = $service->callTool('registers', []);

		$this->assertSame(['from' => 'foo'], json_decode($result['content'][0]['text'], true));

	}//end testCallToolLogsWarningOnShortNameCollisionAcrossProviders()

	public function testCallToolNamespacedIdLookupSkipsCollisionScan(): void {
		// When the client uses the canonical "foo.registers" form, no
		// collision check is needed — listTools() already enforces
		// namespace-prefix uniqueness. No warning should fire even when
		// another provider exposes the same short name.
		$a = $this->stubProvider('foo', [$this->namedDescriptor('foo.registers', 'registers')], ['from' => 'foo']);
		$b = $this->stubProvider('bar', [$this->namedDescriptor('bar.registers', 'registers')]);

		$this->logger->expects($this->never())->method('warning');

		$service = new McpToolsService([$a, $b], $this->logger);
		$service->callTool('foo.registers', []);

	}//end testCallToolNamespacedIdLookupSkipsCollisionScan()

	// ── invokeTool() (flat envelope used by ChatStreamController) ───

	public function testInvokeToolReturnsFlatSuccessEnvelope(): void {
		$provider = $this->stubProvider('foo', [$this->descriptor('foo.do')], ['value' => 'x']);

		$service = new McpToolsService([$provider], $this->logger);
		$result = $service->invokeTool('foo.do', ['a' => 1]);

		$this->assertSame(['result' => ['value' => 'x'], 'isError' => false], $result);

	}//end testInvokeToolReturnsFlatSuccessEnvelope()

	public function testInvokeToolUnknownToolReturnsErrorEnvelopeWithoutThrowing(): void {
		$service = new McpToolsService([$this->stubProvider('foo', [$this->descriptor('foo.x')])], $this->logger);

		$result = $service->invokeTool('bar.nope', []);

		$this->assertTrue($result['isError']);
		$this->assertSame('Unknown tool: bar.nope', $result['result']['error']);

	}//end testInvokeToolUnknownToolReturnsErrorEnvelopeWithoutThrowing()

	public function testInvokeToolWrapsProviderExceptionAsErrorEnvelope(): void {
		$provider = $this->stubProvider('foo', [$this->descriptor('foo.boom')], new \RuntimeException('nope'));
		$this->logger->expects($this->once())->method('error');

		$service = new McpToolsService([$provider], $this->logger);
		$result = $service->invokeTool('foo.boom', []);

		$this->assertTrue($result['isError']);
		$this->assertSame('nope', $result['result']['error']);

	}//end testInvokeToolWrapsProviderExceptionAsErrorEnvelope()

	// ── addProvider() ──────────────────────────────────────────────

	public function testAddProviderRegistersAtRuntime(): void {
		$service = new McpToolsService([], $this->logger);
		$this->assertSame([], $service->listTools()['tools']);

		$service->addProvider($this->stubProvider('late', [$this->descriptor('late.tool')]));

		$this->assertSame(['late.tool'], array_column($service->listTools()['tools'], 'id'));

	}//end testAddProviderRegistersAtRuntime()

	public function testAddProviderToolBecomesCallable(): void {
		$service = new McpToolsService([], $this->logger);
		$provider = $this->stubProvider('late', [$this->descriptor('late.do')], ['ran' => true]);
		$service->addProvider($provider);

		$result = $service->invokeTool('late.do', []);
		$this->assertFalse($result['isError']);
		$this->assertSame(['ran' => true], $result['result']);

	}//end testAddProviderToolBecomesCallable()

	/**
	 * A second provider class of the same app is kept next to the first.
	 *
	 * @spec openspec/changes/mcp-provider-per-class/specs/mcp-discovery/spec.md
	 */
	public function testAddProviderKeepsASecondProviderClassOfTheSameApp(): void {
		$workspace = $this->stubProvider('pipelinq', [$this->descriptor('pipelinq.workspace_find')]);
		$service = new McpToolsService([$workspace], $this->logger);

		$crm = new class implements IMcpToolProvider {
			public function getAppId(): string {
				return 'pipelinq';
			}

			public function getTools(): array {
				return [['id' => 'pipelinq.leads_find', 'name' => 'leads_find', 'description' => 'Find leads', 'inputSchema' => ['type' => 'object']]];
			}

			public function invokeTool(string $toolId, array $arguments): array {
				return ['ran' => $toolId];
			}
		};
		$service->addProvider($crm);

		$this->assertCount(2, $service->getProviders());
		$this->assertSame(
			['pipelinq.workspace_find', 'pipelinq.leads_find'],
			array_column($service->listTools()['tools'], 'id')
		);
	}//end testAddProviderKeepsASecondProviderClassOfTheSameApp()

	/**
	 * The same provider registered twice (event and the app's own boot) is kept once.
	 *
	 * @spec openspec/changes/mcp-provider-per-class/specs/mcp-discovery/spec.md
	 */
	public function testAddProviderKeepsTheSameProviderOnce(): void {
		$provider = $this->stubProvider('pipelinq', [$this->descriptor('pipelinq.leads_find')]);
		$service = new McpToolsService([$provider], $this->logger);

		$service->addProvider($provider);

		$this->assertCount(1, $service->getProviders());
	}//end testAddProviderKeepsTheSameProviderOnce()
}//end class
