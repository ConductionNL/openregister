<?php

/**
 * An agent is held to its tool grant over MCP (ai-agent-limits-screen, task 1).
 *
 * Drives the REAL McpServerController, McpProtocolService, McpToolsService,
 * ToolGrantResolver and McpAgentScope. Only the database (AgentMapper), the
 * cache backend and the tool provider are stand-ins: the provider records
 * which tool actually ran, so a refusal is proven by the tool NOT running.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Tests\Unit\Controller\Support\McpServerControllerFactory;
use OCA\OpenRegister\Mcp\Controller\McpServerController;
use OCA\OpenRegister\Mcp\Db\Agent;
use OCA\OpenRegister\Mcp\Db\AgentMapper;
use OCA\OpenRegister\Mcp\IMcpToolProvider;
use OCA\OpenRegister\Service\Mcp\McpAgentScope;
use OCA\OpenRegister\Service\Mcp\McpAgentScopeServices;
use OCA\OpenRegister\Mcp\Service\Mcp\McpProtocolService;
use OCA\OpenRegister\Mcp\Service\Mcp\McpResourcesService;
use OCA\OpenRegister\Mcp\Service\Mcp\McpToolsService;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRights;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A php:// stream wrapper that serves a fixed request body.
 */
class AgentLimitsInputStream {

	/**
	 * @var string
	 */
	public static string $body = '';

	/**
	 * @var int
	 */
	private int $pos = 0;

	/**
	 * @var resource|null
	 */
	public $context;

	public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool {
		$this->pos = 0;
		return true;
	}

	public function stream_read(int $count): string {
		$chunk = substr(self::$body, $this->pos, $count);
		$this->pos += strlen($chunk);
		return $chunk;
	}

	public function stream_eof(): bool {
		return $this->pos >= strlen(self::$body);
	}

	public function stream_stat(): array {
		return [];
	}
}

/**
 * An in-memory ICache, so a session written by initialize is read back by the next call.
 */
class AgentLimitsArrayCache implements ICache {

	/**
	 * @var array<string, mixed>
	 */
	private array $data = [];

	public function get($key) {
		return $this->data[$key] ?? null;
	}

	public function set($key, $value, $ttl = 0) {
		$this->data[$key] = $value;
		return true;
	}

	public function hasKey($key) {
		return isset($this->data[$key]);
	}

	public function remove($key) {
		unset($this->data[$key]);
		return true;
	}

	public function clear($prefix = '') {
		$this->data = [];
		return true;
	}

	public static function isAvailable(): bool {
		return true;
	}
}

class McpAgentLimitsTest extends TestCase {

	/**
	 * Tool ids the provider actually ran, in order.
	 *
	 * @var list<string>
	 */
	private array $ran = [];

	/**
	 * Tool ids the stand-in RBAC layer refuses at invoke time, for the signed-in user.
	 *
	 * @var list<string>
	 */
	private array $rbacDenied = [];

	/**
	 * @var array<string, Agent>
	 */
	private array $agents = [];

	/**
	 * @var array<string, string>
	 */
	private array $headers = [];

	private ?McpServerController $controller = null;

	/**
	 * What organisation `org-1`, which every agent belongs to, stores under agent_use; null leaves the key out.
	 *
	 * @var list<string>|null
	 */
	private ?array $agentUse = null;

	/**
	 * Whether alice is an administrator.
	 */
	private bool $aliceIsAdmin = false;

	protected function setUp(): void {
		parent::setUp();
		stream_wrapper_unregister('php');
		stream_wrapper_register('php', AgentLimitsInputStream::class);

		$provider = new class($this->ran, $this->rbacDenied) implements IMcpToolProvider {
			/**
			 * @param list<string> $ran
			 * @param list<string> $denied
			 */
			public function __construct(private array &$ran, private array &$denied) {
			}

			public function getAppId(): string {
				return 'openregister';
			}

			public function getTools(): array {
				$tool = static fn (string $id, bool $read) => [
					'id' => $id,
					'name' => str_replace('.', '_', $id),
					'description' => $id,
					'inputSchema' => ['type' => 'object', 'properties' => ['register' => ['type' => 'string']]],
					'annotations' => ['readOnlyHint' => $read, 'destructiveHint' => !$read],
				];
				return [
					$tool('openregister.objects.search', true),
					$tool('openregister.objects.delete', false),
					$tool('openregister.registers.search', true),
				];
			}

			public function invokeTool(string $toolId, array $arguments): array {
				$this->ran[] = $toolId;
				if (in_array($toolId, $this->denied, true) === true) {
					throw new \Exception('Access denied: You do not have permission to delete object entities.', 403);
				}
				return ['ok' => $toolId];
			}
		};

		// One cache per prefix, as Nextcloud's distributed cache keeps them apart.
		$caches = [];
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturnCallback(
			static function (string $prefix = '') use (&$caches): ICache {
				return $caches[$prefix] ??= new AgentLimitsArrayCache();
			}
		);
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturnCallback(static fn () => bin2hex(random_bytes(16)));

		$agentMapper = $this->createMock(AgentMapper::class);
		$agentMapper->method('findByUuid')->willReturnCallback(function (string $uuid): Agent {
			if (isset($this->agents[$uuid]) === false) {
				throw new DoesNotExistException('no agent ' . $uuid);
			}
			return $this->agents[$uuid];
		});
		$agentMapper->method('canUserAccessAgent')->willReturnCallback(
			static fn (Agent $a, string $userId) => ($a->getIsPrivate() !== true || $a->getOwner() === $userId)
		);

		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(fn (string $name) => $this->headers[$name] ?? '');

		$logger = new NullLogger();
		$tools = new McpToolsService([$provider], $logger);

		// The real reader of special rights (decision 239), over one organisation.
		$organisations = $this->createMock(OrganisationMapper::class);
		$organisations->method('findByUuid')->willReturnCallback(function (string $uuid): Organisation {
			$organisation = new Organisation();
			$organisation->setUuid($uuid);
			$authorization = ['object' => ['read' => []]];
			if ($this->agentUse !== null) {
				$authorization[OrganisationSpecialRights::AGENT_USE] = $this->agentUse;
			}
			$organisation->setAuthorization($authorization);
			return $organisation;
		});
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturnCallback(fn (string $uid): bool => $uid === 'alice' && $this->aliceIsAdmin);
		$groupManager->method('isInGroup')->willReturnCallback(static fn (string $uid, string $group): bool => $group === 'staff');
		$specialRights = new OrganisationSpecialRights(
			$organisations,
			$this->catalog(registers: $this->createMock(RegisterMapper::class), schemas: $this->createMock(SchemaMapper::class)),
			$logger,
			$groupManager
		);
		// McpAgentScope asks Core's grants port; it delegates mayUse to the real special rights.
		$grants = $this->createMock(ObjectGrantsInterface::class);
		$grants->method('mayUse')->willReturnCallback(
			static fn (string $right, string $userId, ?string $organisationUuid): bool => $specialRights->mayUse(right: $right, userId: $userId, organisationUuid: $organisationUuid)
		);
		$this->controller = McpServerControllerFactory::create(
			$request,
			new McpProtocolService($cacheFactory, $random, $logger),
			$tools,
			$this->createMock(McpResourcesService::class),
			$logger,
			$this->aliceSession(),
			new McpAgentScope(new McpAgentScopeServices($agentMapper, $tools, $cacheFactory, $logger, $this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\ToolCallAuditInterface::class)), $grants),
		);
	}

	/**
	 * A user session holding alice, the caller every test speaks as.
	 */
	private function aliceSession(): IUserSession {
		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($alice);

		return $session;
	}

	protected function tearDown(): void {
		stream_wrapper_restore('php');
		parent::tearDown();
	}

	private function agent(string $uuid, array $tools, bool $private = false, bool $active = true): void {
		$agent = new Agent();
		$agent->setUuid($uuid);
		$agent->setName('Agent ' . $uuid);
		$agent->setTools($tools);
		$agent->setIsPrivate($private);
		$agent->setOwner('bob');
		$agent->setActive($active);
		$agent->setOrganisation('org-1');
		$this->agents[$uuid] = $agent;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function rpc(string $method, array $params = []): array {
		AgentLimitsInputStream::$body = json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
		$response = $this->controller->handle();
		if ($method === 'initialize') {
			$session = $response->getHeaders()['Mcp-Session-Id'] ?? '';
			$this->headers['Mcp-Session-Id'] = $session;
		}
		return $response->getData();
	}

	public function testACallOutsideTheAgentGrantIsRefusedAndNamesTheTool(): void {
		$this->agent('a1', ['openregister.objects.search']);
		$this->rpc('initialize', ['agent' => 'a1']);

		$out = $this->rpc('tools/call', ['name' => 'openregister.objects.delete', 'arguments' => []]);

		$this->assertArrayHasKey('error', $out, 'a delete outside the grant must be refused');
		$this->assertStringContainsString('openregister.objects.delete', $out['error']['message']);
		$this->assertSame([], $this->ran, 'the refused tool must not run');
	}

	public function testACallInsideTheAgentGrantRuns(): void {
		$this->agent('a1', ['openregister.objects.search']);
		$this->rpc('initialize', ['agent' => 'a1']);

		$out = $this->rpc('tools/call', ['name' => 'openregister_objects_search', 'arguments' => []]);

		$this->assertArrayHasKey('result', $out);
		$this->assertSame(['openregister.objects.search'], $this->ran);
	}

	public function testToolsListShowsTheAgentOnlyItsGrant(): void {
		$this->agent('a1', ['openregister.objects.search']);
		$this->rpc('initialize', ['agent' => 'a1']);

		$out = $this->rpc('tools/list');

		$this->assertSame(['openregister.objects.search'], array_column($out['result']['tools'], 'id'));
	}

	public function testANarrowedGrantAppliesToAnOpenSession(): void {
		$this->agent('a1', ['openregister.objects.search', 'openregister.registers.search']);
		$this->rpc('initialize', ['agent' => 'a1']);
		$this->agents['a1']->setTools(['openregister.objects.search']);

		$out = $this->rpc('tools/call', ['name' => 'openregister.registers.search', 'arguments' => []]);

		$this->assertArrayHasKey('error', $out);
		$this->assertSame([], $this->ran);
	}

	public function testAnArgumentScopedGrantRefusesAnotherValue(): void {
		$this->agent('a1', ['openregister.objects.search?register=zaken']);
		$this->rpc('initialize', ['agent' => 'a1']);

		$refused = $this->rpc('tools/call', ['name' => 'openregister.objects.search', 'arguments' => ['register' => 'hr']]);
		$allowed = $this->rpc('tools/call', ['name' => 'openregister.objects.search', 'arguments' => ['register' => 'zaken']]);

		$this->assertArrayHasKey('error', $refused);
		$this->assertStringContainsString('register', $refused['error']['message']);
		$this->assertArrayHasKey('result', $allowed);
		$this->assertSame(['openregister.objects.search'], $this->ran);
	}

	/**
	 * A waived grant still lets the call through the grant check, so the RBAC test below is not vacuous.
	 *
	 * @spec openspec/specs/agent-capability-reach/spec.md#requirement-a-grant-may-carry-a-noapproval-waiver-fragment-parsed-before-any-other-grant-parsing
	 */
	public function testAWaivedGrantReachesTheToolWhenRbacAllowsIt(): void {
		$this->agent('a1', ['openregister.objects.delete#noapproval']);
		$this->rpc('initialize', ['agent' => 'a1']);

		$out = $this->rpc('tools/call', ['name' => 'openregister.objects.delete', 'arguments' => []]);

		$this->assertArrayHasKey('result', $out);
		$this->assertFalse($out['result']['isError']);
		$this->assertSame(['openregister.objects.delete'], $this->ran);
	}

	/**
	 * Scenario "A waiver does not bypass OpenRegister RBAC": the waiver only spares the
	 * approval, so a tool the RBAC layer refuses for the acting user still fails at invoke time.
	 *
	 * @spec openspec/specs/agent-capability-reach/spec.md#scenario-a-waiver-does-not-bypass-openregister-rbac
	 */
	public function testAWaiverDoesNotBypassRbacAtInvokeTime(): void {
		$this->agent('a1', ['openregister.objects.delete#noapproval']);
		$this->rbacDenied = ['openregister.objects.delete'];
		$this->rpc('initialize', ['agent' => 'a1']);

		$out = $this->rpc('tools/call', ['name' => 'openregister.objects.delete', 'arguments' => []]);

		$this->assertArrayHasKey('result', $out);
		$this->assertTrue($out['result']['isError'], 'an RBAC refusal must stay an error under a waived grant');
		$this->assertStringContainsString('Access denied', (string) $out['result']['content'][0]['text']);
		$this->assertStringNotContainsString('"ok"', (string) $out['result']['content'][0]['text'], 'no tool result may come back');
		$this->assertSame(['openregister.objects.delete'], $this->ran, 'the call reached the RBAC layer once, as the user, and stopped there');
	}

	public function testAnUnknownOrInaccessibleAgentIsRefusedAtInitialize(): void {
		$this->agent('private', ['openregister.objects.search'], private: true);
		$this->agent('off', ['openregister.objects.search'], active: false);

		foreach (['nope', 'private', 'off'] as $uuid) {
			$out = $this->rpc('initialize', ['agent' => $uuid]);
			$this->assertArrayHasKey('error', $out, 'initialize as ' . $uuid . ' must be refused, not silently unscoped');
		}
	}

	public function testAUserWithoutAgentUseIsRefusedAtInitialize(): void {
		$this->agent('a1', ['openregister.objects.search']);
		$this->agentUse = ['ai-users'];

		$out = $this->rpc('initialize', ['agent' => 'a1']);

		$this->assertArrayHasKey('error', $out);
		$this->assertStringContainsString('agent_use', $out['error']['message']);
		$this->assertSame('', $this->headers['Mcp-Session-Id'], 'a refused agent yields no session');
	}

	public function testAHolderOfAgentUseActsAsTheAgent(): void {
		$this->agent('a1', ['openregister.objects.search']);
		$this->agentUse = ['staff'];
		$this->rpc('initialize', ['agent' => 'a1']);

		$out = $this->rpc('tools/call', ['name' => 'openregister.objects.search', 'arguments' => []]);

		$this->assertArrayHasKey('result', $out);
		$this->assertSame(['openregister.objects.search'], $this->ran);
	}

	public function testAnAdministratorActsAsTheAgentWithoutBeingListed(): void {
		$this->agent('a1', ['openregister.objects.search']);
		$this->agentUse = [];
		$this->aliceIsAdmin = true;
		$this->rpc('initialize', ['agent' => 'a1']);

		$out = $this->rpc('tools/call', ['name' => 'openregister.objects.search', 'arguments' => []]);

		$this->assertArrayHasKey('result', $out);
	}

	public function testNarrowingAgentUseAppliesToAnOpenSession(): void {
		$this->agent('a1', ['openregister.objects.search']);
		$this->agentUse = ['*'];
		$this->rpc('initialize', ['agent' => 'a1']);
		$this->agentUse = ['ai-users'];

		$out = $this->rpc('tools/call', ['name' => 'openregister.objects.search', 'arguments' => []]);

		$this->assertArrayHasKey('error', $out);
		$this->assertSame([], $this->ran);
	}

	public function testASessionWithoutAnAgentKeepsTheUserRights(): void {
		$this->rpc('initialize', []);

		$out = $this->rpc('tools/call', ['name' => 'openregister.objects.delete', 'arguments' => []]);

		$this->assertArrayHasKey('result', $out);
		$this->assertSame(['openregister.objects.delete'], $this->ran);
	}

	/**
	 * A catalog handing out the given register and schema mappers.
	 *
	 * @param RegisterMapperInterface $registers The register mapper.
	 * @param SchemaMapperInterface   $schemas   The schema mapper.
	 *
	 * @return RegisterSchemaCatalogInterface
	 */
	private function catalog(RegisterMapperInterface $registers, SchemaMapperInterface $schemas): RegisterSchemaCatalogInterface {
		$catalog = $this->createStub(RegisterSchemaCatalogInterface::class);
		$catalog->method('registers')->willReturn($registers);
		$catalog->method('schemas')->willReturn($schemas);
		return $catalog;
	}
}
