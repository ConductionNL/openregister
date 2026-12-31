<?php

/**
 * Golden outcomes of McpAgentScope's tool-grant gate: which tools/list
 * entries a session sees and which tools/call it refuses, with the exact
 * refusal text.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Mcp
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Mcp;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Core\ToolInvocation;
use OCA\OpenRegister\Kernel\Contracts\Core\ToolCallAuditInterface;
use OCA\OpenRegister\Kernel\Contracts\AgentMapperInterface;
use OCA\OpenRegister\Mcp\Db\Agent;
use OCA\OpenRegister\Mcp\Service\Mcp\McpToolCatalogueInterface;
use OCA\OpenRegister\Service\Mcp\McpAgentScope;
use OCA\OpenRegister\Service\Mcp\McpAgentScopeServices;
use OCA\OpenRegister\Service\Mcp\McpSessionCaller;
use OCA\OpenRegister\Service\Mcp\ToolCall;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\ICache;
use OCP\ICacheFactory;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Pins allowed and refused outcomes of filterListing() and assertMayCall().
 */
class McpAgentScopeGoldenTest extends TestCase {

	/**
	 * @var array<string, Agent>
	 */
	private array $agents = [];

	/**
	 * @var array<string, mixed>
	 */
	private array $cached = [];

	private McpAgentScope $scope;

	/**
	 * Audit rows the scope wrote.
	 *
	 * @var array<int, ToolInvocation>
	 */
	private array $audited = [];

	/**
	 * Whether writing an audit row fails.
	 */
	private bool $auditFails = false;

	/**
	 * Organisation uuids the scope asked agent_use for, and whether the user holds it there.
	 *
	 * @var array<int, string|null>
	 */
	private array $agentUseAsked = [];

	/**
	 * Whether the user holds the special right agent_use.
	 */
	private bool $holdsAgentUse = true;

	/**
	 * Error messages the scope logged.
	 *
	 * @var array<int, string>
	 */
	private array $errors = [];

	protected function setUp(): void {
		parent::setUp();
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn (string $key): mixed => $this->cached[$key] ?? null);
		$cache->method('set')->willReturnCallback(function (string $key, mixed $value): bool {
			$this->cached[$key] = $value;
			return true;
		});
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($cache);

		$agentMapper = $this->createMock(AgentMapperInterface::class);
		$agentMapper->method('findByUuid')->willReturnCallback(function (string $uuid): Agent {
			if (isset($this->agents[$uuid]) === false) {
				throw new DoesNotExistException('no agent ' . $uuid);
			}
			return $this->agents[$uuid];
		});
		$agentMapper->method('canUserAccessAgent')->willReturnCallback(
			static fn (Agent $agent, string $userId): bool => ($agent->getIsPrivate() !== true || $agent->getOwner() === $userId)
		);

		$tools = $this->createMock(McpToolCatalogueInterface::class);
		$tools->method('listTools')->willReturn(['tools' => self::catalog()]);

		$specialRights = $this->createMock(ObjectGrantsInterface::class);
		$specialRights->method('mayUse')->willReturnCallback(function (string $right, string $userId, ?string $organisationUuid): bool {
			$this->agentUseAsked[] = $right . ' ' . $userId . ' ' . ($organisationUuid ?? '-');
			return $this->holdsAgentUse;
		});

		$audit = $this->createMock(ToolCallAuditInterface::class);
		$audit->method('recordToolCall')->willReturnCallback(function (string $toolId, string $paramsDigest, array $resultSummary): void {
			if ($this->auditFails === true) {
				throw new \RuntimeException('audit store is down');
			}
			$this->audited[] = new ToolInvocation($toolId, $paramsDigest, $resultSummary);
		});

		$this->scope = new McpAgentScope(new McpAgentScopeServices($agentMapper, $tools, $cacheFactory, $this->recordingLogger(), $audit), $specialRights);
	}//end setUp()

	private function recordingLogger(): NullLogger {
		$errors = &$this->errors;
		return new class ($errors) extends NullLogger {
			/**
			 * @param array<int, string> $errors
			 */
			public function __construct(private array &$errors) {
			}

			public function error(\Stringable|string $message, array $context = []): void {
				$this->errors[] = $message . ' [' . ($context['tool'] ?? '') . '] ' . ($context['error'] ?? '');
			}
		};
	}//end recordingLogger()

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private static function catalog(): array {
		$tool = static fn (string $id): array => ['id' => $id, 'name' => str_replace('.', '_', $id), 'description' => $id];
		return [
			$tool('openregister.objects.search'),
			$tool('openregister.objects.delete'),
			$tool('openregister.registers.search'),
		];
	}//end catalog()

	private function agent(string $uuid, array $tools, bool $private = false, bool $active = true): void {
		$agent = new Agent();
		$agent->setUuid($uuid);
		$agent->setName('Agent ' . $uuid);
		$agent->setTools($tools);
		$agent->setIsPrivate($private);
		$agent->setOwner('bob');
		$agent->setActive($active);
		$this->agents[$uuid] = $agent;
	}//end agent()

	private function refusal(string $sessionId, string $userId, string $name, array $arguments): ?string {
		try {
			$this->scope->assertMayCall(new McpSessionCaller($sessionId, $userId), new ToolCall($name, $arguments));
		} catch (InvalidArgumentException $e) {
			return $e->getMessage();
		}

		return null;
	}//end refusal()

	public function testASessionWithoutAnAgentSeesAndCallsEverything(): void {
		$listing = ['tools' => self::catalog()];

		$this->assertSame($listing, $this->scope->filterListing(new McpSessionCaller('s0', 'alice'), $listing));
		$this->assertNull($this->refusal('s0', 'alice', 'openregister.objects.delete', []));
	}//end testASessionWithoutAnAgentSeesAndCallsEverything()

	public function testTheListingIsNarrowedToTheGrant(): void {
		$this->agent('a1', ['openregister.objects.search', 'openregister.registers.search']);
		$this->scope->bind('s1', 'a1');

		$listing = $this->scope->filterListing(new McpSessionCaller('s1', 'alice'), ['tools' => self::catalog()]);

		$this->assertSame(['openregister.objects.search', 'openregister.registers.search'], array_column($listing['tools'], 'id'));
		$this->assertSame([0, 1], array_keys($listing['tools']));
	}//end testTheListingIsNarrowedToTheGrant()

	/**
	 * @return array<string, array{0: array<int, string>, 1: string, 2: array<string, mixed>, 3: string|null}>
	 */
	public static function calls(): array {
		return [
			'granted by id' => [['openregister.objects.search'], 'openregister.objects.search', [], null],
			'granted by short name' => [['openregister.objects.search'], 'openregister_objects_search', [], null],
			'not granted' => [
				['openregister.objects.search'],
				'openregister.objects.delete',
				[],
				'Tool openregister.objects.delete is not in the grant of agent Agent a1',
			],
			'not granted by short name' => [
				['openregister.objects.search'],
				'openregister_objects_delete',
				[],
				'Tool openregister.objects.delete is not in the grant of agent Agent a1',
			],
			'unknown tool' => [
				['openregister.objects.search'],
				'nope.tool',
				[],
				'Tool nope.tool is not in the grant of agent Agent a1',
			],
			'pinned argument matches' => [['openregister.objects.search?register=zaken'], 'openregister.objects.search', ['register' => 'zaken'], null],
			'pinned argument differs' => [
				['openregister.objects.search?register=zaken'],
				'openregister.objects.search',
				['register' => 'hr'],
				'Tool openregister.objects.search is granted to agent Agent a1 only with argument register = zaken',
			],
			'pinned argument missing' => [
				['openregister.objects.search?register=zaken'],
				'openregister.objects.search',
				[],
				'Tool openregister.objects.search is granted to agent Agent a1 only with argument register = zaken',
			],
			'set argument member' => [['openregister.objects.search?register=in:zaken,hr'], 'openregister.objects.search', ['register' => 'hr'], null],
			'set argument outside' => [
				['openregister.objects.search?register=in:zaken,hr'],
				'openregister.objects.search',
				['register' => 'fin'],
				'Tool openregister.objects.search is granted to agent Agent a1 only with argument register in zaken, hr',
			],
			'non-string argument refused' => [
				['openregister.objects.search?register=zaken'],
				'openregister.objects.search',
				['register' => ['zaken']],
				'Tool openregister.objects.search is granted to agent Agent a1 only with argument register = zaken',
			],
		];
	}//end calls()

	/**
	 *
	 * @param array<int, string>   $grant
	 * @param array<string, mixed> $arguments
	 */
	#[DataProvider('calls')]
	public function testToolCallOutcome(array $grant, string $name, array $arguments, ?string $expected): void {
		$this->agent('a1', $grant);
		$this->scope->bind('s1', 'a1');

		$this->assertSame($expected, $this->refusal('s1', 'alice', $name, $arguments));
		$this->assertCount(($expected === null ? 0 : 1), $this->audited, 'one audit row per refusal, none for a call that may run');
	}//end testToolCallOutcome()

	/**
	 * A label outside the granted set is refused and the refusal lands in the audit trail.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md#scenario-an-injected-instruction-cannot-escape-the-vocabulary
	 */
	public function testAnArgumentScopeRefusalNamesToolArgumentAndConstraintInTheAuditTrail(): void {
		$this->agent('a1', ['openregister.objects.search?register=in:zaken,hr']);
		$this->scope->bind('s1', 'a1');

		$this->assertNotNull($this->refusal('s1', 'alice', 'openregister_objects_search', ['register' => 'fin', 'query' => 'Jansen']));

		$this->assertCount(1, $this->audited);
		$row = $this->audited[0];
		$this->assertSame('openregister.objects.search', $row->toolId);
		$this->assertSame(hash('sha256', '{"query":"Jansen","register":"fin"}'), $row->paramsDigest);
		$this->assertTrue($row->resultSummary['isError']);
		$this->assertSame('argument-scope', $row->resultSummary['refused']);
		$this->assertSame('register', $row->resultSummary['argument']);
		$this->assertSame('register in zaken, hr', $row->resultSummary['constraint']);
		$this->assertSame('a1', $row->resultSummary['agent']);
		$this->assertStringNotContainsString('Jansen', json_encode($row->resultSummary), 'argument values stay out of the row');
	}//end testAnArgumentScopeRefusalNamesToolArgumentAndConstraintInTheAuditTrail()

	/**
	 * Two agents of one owner are two grants, not one: the owner's rights are
	 * not pooled across the agents they own.
	 *
	 * @spec openspec/specs/declared-actions/spec.md#scenario-two-agents-under-one-owner-differ
	 *
	 * @return void
	 */
	public function testTwoAgentsOfOneOwnerKeepTheirOwnGrants(): void {
		$this->agent('granted', ['openregister.objects.search', 'openregister.objects.delete']);
		$this->agent('ungranted', ['openregister.objects.search']);
		$this->assertSame($this->agents['granted']->getOwner(), $this->agents['ungranted']->getOwner());
		$this->scope->bind('s-granted', 'granted');
		$this->scope->bind('s-ungranted', 'ungranted');

		$this->assertNull($this->refusal('s-granted', 'bob', 'openregister.objects.delete', ['id' => 'x']));
		$this->assertNotNull($this->refusal('s-ungranted', 'bob', 'openregister.objects.delete', ['id' => 'x']));
		$this->assertSame('not-granted', $this->audited[count($this->audited) - 1]->resultSummary['refused']);
	}//end testTwoAgentsOfOneOwnerKeepTheirOwnGrants()

	public function testAToolOutsideTheGrantIsAuditedAsNotGranted(): void {
		$this->agent('a1', ['openregister.objects.search']);
		$this->scope->bind('s1', 'a1');

		$this->assertNotNull($this->refusal('s1', 'alice', 'openregister.objects.delete', ['id' => 'x']));

		$this->assertCount(1, $this->audited);
		$this->assertSame('openregister.objects.delete', $this->audited[0]->toolId);
		$this->assertSame('not-granted', $this->audited[0]->resultSummary['refused']);
	}//end testAToolOutsideTheGrantIsAuditedAsNotGranted()

	public function testTheAuditSummaryOfARefusalKeepsItsKeysAndTheirOrder(): void {
		$this->agent('a1', ['openregister.objects.search?register=in:zaken,hr']);
		$this->scope->bind('s1', 'a1');

		$this->refusal('s1', 'alice', 'openregister.objects.delete', ['id' => 'x']);
		$this->refusal('s1', 'alice', 'openregister.objects.search', ['register' => 'fin']);

		$this->assertCount(2, $this->audited);
		$this->assertSame(
			[
				'isError' => true,
				'errorClass' => InvalidArgumentException::class,
				'message' => 'Tool openregister.objects.delete is not in the grant of agent Agent a1',
				'agent' => 'a1',
				'refused' => 'not-granted',
			],
			$this->audited[0]->resultSummary
		);
		$this->assertSame(
			['isError', 'errorClass', 'message', 'agent', 'refused', 'argument', 'constraint'],
			array_keys($this->audited[1]->resultSummary)
		);
	}//end testTheAuditSummaryOfARefusalKeepsItsKeysAndTheirOrder()

	public function testABoundAgentThatTurnedPrivateRefusesEveryPath(): void {
		$this->agent('p1', ['openregister.objects.search'], private: true);
		$this->scope->bind('s1', 'p1');

		$this->assertSame('Agent p1 is not available to this user', $this->refusal('s1', 'alice', 'openregister.objects.search', []));
		$this->expectException(InvalidArgumentException::class);
		$this->scope->filterListing(new McpSessionCaller('s1', 'alice'), ['tools' => self::catalog()]);
	}//end testABoundAgentThatTurnedPrivateRefusesEveryPath()

	public function testABoundAgentThatIsGoneOrInactiveRefuses(): void {
		$this->agent('off', ['openregister.objects.search'], active: false);
		$this->scope->bind('s1', 'off');
		$this->scope->bind('s2', 'gone');

		$this->assertSame('Agent off is not available to this user', $this->refusal('s1', 'alice', 'openregister.objects.search', []));
		$this->assertSame('Unknown agent: gone', $this->refusal('s2', 'alice', 'openregister.objects.search', []));
	}//end testABoundAgentThatIsGoneOrInactiveRefuses()

	public function testAnAgentNeedsAgentUseInItsOrganisationOnEveryCall(): void {
		$this->agent('a1', ['openregister.objects.search']);
		$this->agents['a1']->setOrganisation('org-1');
		$this->scope->assertUsable('a1', 'alice');
		$this->scope->bind('s1', 'a1');
		$this->holdsAgentUse = false;

		$this->assertSame(
			'Agent a1 needs the special right agent_use, which this user does not hold',
			$this->refusal('s1', 'alice', 'openregister.objects.search', [])
		);
		$this->assertSame(
			[ObjectGrantsInterface::AGENT_USE . ' alice org-1', ObjectGrantsInterface::AGENT_USE . ' alice org-1'],
			$this->agentUseAsked
		);
	}//end testAnAgentNeedsAgentUseInItsOrganisationOnEveryCall()

	public function testARefusalStillRefusesWhenTheAuditTrailCannotBeWritten(): void {
		$this->agent('a1', ['openregister.objects.search']);
		$this->scope->bind('s1', 'a1');
		$this->auditFails = true;

		$this->assertNotNull($this->refusal('s1', 'alice', 'openregister.objects.delete', ['id' => 'x']));

		$this->assertSame([], $this->audited);
		$this->assertSame(
			['[MCP] Failed to write the refused tool call to the audit trail [openregister.objects.delete] audit store is down'],
			$this->errors
		);
	}//end testARefusalStillRefusesWhenTheAuditTrailCannotBeWritten()
}//end class
