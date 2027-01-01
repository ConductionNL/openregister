<?php

/**
 * MCP Agent Scope
 *
 * Holds an MCP session that declared an agent to that agent's tool grant.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Mcp;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectGrantsInterface;
use OCA\OpenRegister\Mcp\BuiltIn\ToolInvocationDigest;
use OCA\OpenRegister\Mcp\Db\Agent;
use OCA\OpenRegister\Service\Capability\ToolGrantResolver;
use OCP\ICache;
use Throwable;

/**
 * Binds an MCP session to an agent and holds every call on it to the agent's grant.
 *
 * A client that sends `agent: <uuid>` in `initialize` is that agent for the
 * rest of the session: `tools/list` shows only the tools `Agent.tools` grants
 * (resolved by the same ToolGrantResolver the chat uses), and `tools/call`
 * refuses any other tool, and any argument an argument-scoped grant pins,
 * BEFORE the tool runs. The grant is read from the agent on every call, so an
 * administrator who narrows an agent narrows its open sessions too.
 *
 * An agent that does not exist, is inactive or is not accessible to the
 * signed-in user is refused at `initialize`. It is never ignored: a caller that
 * asked to be narrowed must not silently get the user's full rights instead.
 *
 * A session that declares no agent keeps the signed-in user's rights, as before.
 *
 * Every refusal is written to the audit trail as a tool invocation that did not
 * run: the tool id, the argument digest, and for an argument-scoped refusal the
 * argument and the constraint it missed.
 *
 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
 */
class McpAgentScope {

	/**
	 * Same lifetime as the MCP session it belongs to.
	 */
	private const TTL = 3600;

	/**
	 * Cache of session id => agent uuid.
	 *
	 * @var ICache
	 */
	private ICache $cache;

	/**
	 * Constructor
	 *
	 * @param McpAgentScopeServices              $services      The agent lookup, grant grammar, tool catalogue, cache, logger and audit trail
	 * @param ObjectGrantsInterface              $specialRights Reads agent_use from the agent's organisation (Core's grants port)
	 */
	public function __construct(
		private readonly McpAgentScopeServices $services,
		private readonly ObjectGrantsInterface $specialRights,
	) {
		$this->cache = $services->cacheFactory->createDistributed(prefix: 'openregister_mcp_agent');
	}//end __construct()

	/**
	 * Check that a user may act as an agent over MCP, before any session exists.
	 *
	 * @param string $agentUuid The agent the client declared
	 * @param string $userId The signed-in user
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the agent is unknown, inactive or not the user's to use
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
	 */
	public function assertUsable(string $agentUuid, string $userId): void {
		$this->loadAgent(agentUuid: $agentUuid, userId: $userId);
	}//end assertUsable()

	/**
	 * Bind an initialised session to an agent.
	 *
	 * @param string $sessionId The session initialize created
	 * @param string $agentUuid The agent the client declared
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
	 */
	public function bind(string $sessionId, string $agentUuid): void {
		$this->cache->set(key: $sessionId, value: $agentUuid, ttl: self::TTL);
	}//end bind()

	/**
	 * The tools/list result, narrowed to the session agent's grant.
	 *
	 * @param McpSessionCaller    $caller  The MCP session and the signed-in user
	 * @param array{tools: array} $listing The full tools/list result
	 *
	 * @return array{tools: array} The listing the session may see
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
	 */
	public function filterListing(McpSessionCaller $caller, array $listing): array {
		$agent = $this->sessionAgent(sessionId: $caller->sessionId, userId: $caller->userId);
		if ($agent === null) {
			return $listing;
		}

		$granted = array_flip($this->grantedIds(agent: $agent, catalog: $listing['tools']));
		$tools   = array_values(
			array_filter(
				$listing['tools'],
				static fn (array $descriptor): bool => isset($granted[(string) ($descriptor['id'] ?? '')])
			)
		);

		return ['tools' => $tools];
	}//end filterListing()

	/**
	 * Refuse a tools/call the session agent's grant does not cover.
	 *
	 * @param McpSessionCaller $caller The MCP session and the signed-in user
	 * @param ToolCall         $call   The tool as the client named it, and its arguments
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException Naming the tool (and argument) the grant does not cover
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
	 */
	public function assertMayCall(McpSessionCaller $caller, ToolCall $call): void {
		$agent = $this->sessionAgent(sessionId: $caller->sessionId, userId: $caller->userId);
		if ($agent === null) {
			return;
		}

		$catalog  = $this->services->toolsService->listTools()['tools'];
		$resolved = new ToolCall(name: $this->toolIdOf(catalog: $catalog, name: $call->name), arguments: $call->arguments);
		if (in_array($resolved->name, $this->grantedIds(agent: $agent, catalog: $catalog), true) === false) {
			$this->refuseNotGranted(agent: $agent, call: $resolved);
		}

		$this->assertArguments(agent: $agent, call: $resolved);
	}//end assertMayCall()

	/**
	 * The catalogue id of the tool a client named by id or short name.
	 *
	 * @param array<int, array<string, mixed>> $catalog The tools/list descriptors
	 * @param string                           $name    The tool as the client named it
	 *
	 * @return string The catalogue id, or the name itself when no descriptor matches
	 */
	private function toolIdOf(array $catalog, string $name): string {
		foreach ($catalog as $descriptor) {
			if (($descriptor['id'] ?? null) === $name || ($descriptor['name'] ?? null) === $name) {
				return (string) $descriptor['id'];
			}
		}

		return $name;
	}//end toolIdOf()

	/**
	 * Refuse a call to a tool outside the agent's grant: log it, audit it and throw.
	 *
	 * @param Agent    $agent The session agent
	 * @param ToolCall $call  The call, named by its catalogue id
	 *
	 * @return never
	 *
	 * @throws InvalidArgumentException Naming the tool the grant does not cover
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
	 */
	private function refuseNotGranted(Agent $agent, ToolCall $call): never {
		$refusal = $this->notGranted(agent: $agent, toolId: $call->name);
		$summary = $this->refusalSummary(refusal: $refusal, detail: ['agent' => (string) $agent->getUuid(), 'refused' => 'not-granted']);
		$this->recordRefusal(call: $call, summary: $summary);

		throw $refusal;
	}//end refuseNotGranted()

	/**
	 * Log and build the refusal of a tool outside the agent's grant.
	 *
	 * @param Agent  $agent  The session agent
	 * @param string $toolId The catalogue id of the refused tool
	 *
	 * @return InvalidArgumentException The refusal to throw
	 */
	private function notGranted(Agent $agent, string $toolId): InvalidArgumentException {
		$this->services->logger->info(
			message: '[MCP] Tool call refused: not in the agent grant',
			context: ['tool' => $toolId, 'agent' => $agent->getUuid()]
		);

		return new InvalidArgumentException(
			message: 'Tool ' . $toolId . ' is not in the grant of agent ' . (string) $agent->getName()
		);
	}//end notGranted()

	/**
	 * Refuse a granted tool called with an argument its grant constraint excludes.
	 *
	 * @param Agent    $agent The session agent
	 * @param ToolCall $call  The call, named by its catalogue id
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException Naming the tool and the constrained argument
	 */
	private function assertArguments(Agent $agent, ToolCall $call): void {
		$violation = $this->argumentViolation(agent: $agent, call: $call);
		if ($violation === null) {
			return;
		}

		$refusal = $this->argumentRefusal(agent: $agent, call: $call, violation: $violation);
		$detail = $this->argumentDetail(agent: $agent, violation: $violation);
		$this->recordRefusal(call: $call, summary: $this->refusalSummary(refusal: $refusal, detail: $detail));

		throw $refusal;
	}//end assertArguments()

	/**
	 * The refusal for a granted tool called with an excluded argument.
	 *
	 * @param Agent                $agent     The session agent
	 * @param ToolCall             $call      The call, named by its catalogue id
	 * @param array{argument: string, mode: string, values: array<int, string>} $violation The excluded argument and its constraint
	 *
	 * @return InvalidArgumentException Naming the tool and the constrained argument
	 */
	private function argumentRefusal(Agent $agent, ToolCall $call, array $violation): InvalidArgumentException {
		return new InvalidArgumentException(
			message: 'Tool ' . $call->name . ' is granted to agent ' . (string) $agent->getName()
				. ' only with argument ' . $this->constraintText(violation: $violation)
		);
	}//end argumentRefusal()

	/**
	 * The audit detail of an argument-scope refusal.
	 *
	 * @param Agent                $agent     The session agent
	 * @param array{argument: string, mode: string, values: array<int, string>} $violation The excluded argument and its constraint
	 *
	 * @return array<string, mixed> The detail recorded with the refusal
	 */
	private function argumentDetail(Agent $agent, array $violation): array {
		return [
			'agent'      => (string) $agent->getUuid(),
			'refused'    => 'argument-scope',
			'argument'   => $violation['argument'],
			'constraint' => $this->constraintText(violation: $violation),
		];
	}//end argumentDetail()

	/**
	 * The first argument of a call that the agent's argument-scoped grant of the tool excludes.
	 *
	 * @param Agent    $agent The session agent
	 * @param ToolCall $call  The call, named by its catalogue id
	 *
	 * @return array{argument: string, mode: string, values: array<int, string>}|null Null when the arguments are allowed
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
	 */
	private function argumentViolation(Agent $agent, ToolCall $call): ?array {
		$constraints = $this->services->grantResolver->argumentConstraints(grants: (array) $agent->getTools());

		return $this->services->grantResolver::violationFor(
			constraintSets: ($constraints[$call->name] ?? []),
			arguments: $call->arguments
		);
	}//end argumentViolation()

	/**
	 * What the audit trail keeps about a refused call: the refusal, the agent and why it was refused.
	 *
	 * @param InvalidArgumentException $refusal The refusal about to be thrown
	 * @param array<string, string>    $detail  The agent's uuid under `agent`, then why it was refused (and the argument and constraint)
	 *
	 * @return array<string, mixed> The result summary of the refused call
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
	 */
	private function refusalSummary(InvalidArgumentException $refusal, array $detail): array {
		return array_merge(ToolInvocationDigest::errorSummary(error: $refusal), $detail);
	}//end refusalSummary()

	/**
	 * Write a refused call to the audit trail; a failed write is logged, never thrown.
	 *
	 * The arguments are kept as a digest only, as for a call that ran.
	 *
	 * @param ToolCall             $call    The call, named by its catalogue id
	 * @param array<string, mixed> $summary The result summary, from refusalSummary()
	 *
	 * @return void
	 *
	 * @spec openspec/specs/agent-tool-governance/spec.md#requirement-an-agent-is-held-to-its-tool-grant-on-every-path
	 */
	private function recordRefusal(ToolCall $call, array $summary): void {
		try {
			$this->services->toolCallAudit->recordToolCall(
				toolId: $call->name,
				paramsDigest: ToolInvocationDigest::paramsDigest(arguments: $call->arguments),
				resultSummary: $summary
			);
		} catch (Throwable $e) {
			$this->services->logger->error(
				message: '[MCP] Failed to write the refused tool call to the audit trail',
				context: ['tool' => $call->name, 'error' => $e->getMessage()]
			);
		}
	}//end recordRefusal()

	/**
	 * The constraint a violating argument missed, as the refusal names it.
	 *
	 * @param array{argument: string, mode: string, values: array<int, string>} $violation The violation
	 *
	 * @return string For example `register = zaken` or `register in zaken, hr`
	 */
	private function constraintText(array $violation): string {
		$relation = '= ';
		if ($violation['mode'] === ToolGrantResolver::CONSTRAINT_MODE_SET) {
			$relation = 'in ';
		}

		return $violation['argument'] . ' ' . $relation . implode(', ', $violation['values']);
	}//end constraintText()

	/**
	 * The agent a session is bound to, re-read so grant edits apply at once.
	 *
	 * @param string $sessionId The MCP session
	 * @param string $userId The signed-in user
	 *
	 * @return Agent|null Null when the session declared no agent
	 *
	 * @throws InvalidArgumentException When the bound agent is gone, inactive or no longer the user's
	 */
	private function sessionAgent(string $sessionId, string $userId): ?Agent {
		$agentUuid = $this->cache->get(key: $sessionId);
		if (is_string($agentUuid) === false || $agentUuid === '') {
			return null;
		}

		return $this->loadAgent(agentUuid: $agentUuid, userId: $userId);
	}//end sessionAgent()

	/**
	 * Load an agent the user may act as.
	 *
	 * @param string $agentUuid The agent uuid
	 * @param string $userId The signed-in user
	 *
	 * @return Agent The agent
	 *
	 * @throws InvalidArgumentException When the agent is unknown, inactive or not accessible
	 */
	private function loadAgent(string $agentUuid, string $userId): Agent {
		$agent = $this->findAgent(agentUuid: $agentUuid);
		if ($agent->getActive() === false
			|| $this->services->agentMapper->canUserAccessAgent(agent: $agent, userId: $userId) === false
		) {
			throw new InvalidArgumentException(message: 'Agent ' . $agentUuid . ' is not available to this user');
		}

		if ($this->holdsAgentUse(agent: $agent, userId: $userId) === false) {
			throw new InvalidArgumentException(
				message: 'Agent ' . $agentUuid . ' needs the special right agent_use, which this user does not hold'
			);
		}

		return $agent;
	}//end loadAgent()

	/**
	 * Find an agent by uuid.
	 *
	 * @param string $agentUuid The agent uuid
	 *
	 * @return Agent The agent
	 *
	 * @throws InvalidArgumentException When no agent has that uuid
	 */
	private function findAgent(string $agentUuid): Agent {
		try {
			return $this->services->agentMapper->findByUuid(uuid: $agentUuid);
		} catch (Throwable $e) {
			throw new InvalidArgumentException(message: 'Unknown agent: ' . $agentUuid);
		}
	}//end findAgent()

	/**
	 * Whether a user holds the special right agent_use in the agent's organisation.
	 *
	 * Acting as an agent is running it (decision 239). Read on every call,
	 * like the grant, so narrowing agent_use narrows open sessions too.
	 *
	 * @param Agent  $agent  The agent
	 * @param string $userId The signed-in user
	 *
	 * @return bool
	 */
	private function holdsAgentUse(Agent $agent, string $userId): bool {
		return $this->specialRights->mayUse(
			right: ObjectGrantsInterface::AGENT_USE,
			userId: $userId,
			organisationUuid: $agent->getOrganisation()
		);
	}//end holdsAgentUse()

	/**
	 * The catalogue ids an agent's grant resolves to.
	 *
	 * @param Agent $agent The agent
	 * @param array<int, array<string, mixed>> $catalog The tools/list descriptors
	 *
	 * @return array<int, string> Granted tool ids
	 */
	private function grantedIds(Agent $agent, array $catalog): array {
		// The MCP descriptor carries its dotted id as `id`; the resolver reads it as `mcpId`.
		$forResolver = array_map(
			static fn (array $descriptor): array => $descriptor + ['mcpId' => ($descriptor['id'] ?? null)],
			$catalog
		);

		return $this->services->grantResolver->resolve(grants: (array) ($agent->getTools() ?? []), catalog: $forResolver);
	}//end grantedIds()
}//end class
