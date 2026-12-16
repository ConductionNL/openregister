<?php

/**
 * AgentTool
 *
 * LLphant function tool for AI agents to manage other agents.
 * Provides CRUD operations for agents with RBAC enforcement.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tool
 * @package  OCA\OpenRegister\Tool
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Tool;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Mcp\Db\Agent;
use OCA\OpenRegister\Mcp\Db\AgentMapper;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * AgentTool
 *
 * Provides function calling capabilities for AI agents to perform CRUD operations on other agents.
 * All operations respect the agent's configured views, RBAC permissions, and organisation boundaries.
 * Note: An agent can manage other agents but should be mindful of access control and privacy settings.
 *
 * @package OCA\OpenRegister\Tool
 */
class AgentTool extends AbstractTool implements ToolInterface {

	/**
	 * Constructor
	 *
	 * @param ToolCallTrail $trail The session that names the caller and the log of each call.
	 * @param AgentMapper $agentMapper Agent mapper instance
	 */
	public function __construct(
		ToolCallTrail $trail,
		private readonly AgentMapper $agentMapper,
	) {
		parent::__construct(trail: $trail);
	}//end __construct()

	/**
	 * Get the tool name
	 *
	 * @return string Tool name
	 *
	 * @psalm-return 'Agent Management'
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function getName(): string {
		return 'Agent Management';
	}//end getName()

	/**
	 * Get the tool description
	 *
	 * @return string The tool description
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function getDescription(): string {
		$desc = 'Manage AI agents: list, view, create, update, or delete agents ';
		return $desc . 'with RBAC permissions and organisation boundaries.';
	}//end getDescription()

	/**
	 * The function definitions, one row each: [name, subject, action,
	 * description, [parameter => [type, description]], required], expanded
	 * by {@see ToolFunctionTable::expand()}.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	protected const FUNCTIONS = [
		['list_agents', 'agent', 'list', 'List all agents accessible to current user. Returns name, type, status with privacy settings respected.', [
			'limit' => ['integer', 'Maximum number of results to return (default: 50)'],
			'offset' => ['integer', 'Number of results to skip for pagination (default: 0)'],
		], []],
		['get_agent', 'agent', 'get', 'Get detailed agent information by UUID. Returns configuration, system prompt, model settings, and tools.', [
			'uuid' => ['string', 'UUID of the agent to retrieve'],
		], ['uuid']],
		['create_agent', 'agent', 'create', 'Create a new AI agent. Requires name and system prompt. Configure model, temperature, tools, and privacy.', [
			'name' => ['string', 'Name of the agent (required)'],
			'description' => ['string', 'Description of what the agent does'],
			'type' => ['string', 'Type of agent (e.g., "assistant", "support", "analyzer")'],
			'systemPrompt' => ['string', 'System prompt that defines the agent\'s behavior and personality'],
		], ['name']],
		['update_agent', 'agent', 'update', 'Update an existing agent. Only the owner can modify agents. Provide the UUID and fields to update.', [
			'uuid' => ['string', 'UUID of the agent to update'],
			'name' => ['string', 'New name for the agent'],
			'description' => ['string', 'New description'],
			'systemPrompt' => ['string', 'New system prompt'],
		], ['uuid']],
		['delete_agent', 'agent', 'delete', 'Permanently delete agent (owner only). Deletes all associated conversations. Cannot be undone.', [
			'uuid' => ['string', 'UUID of the agent to delete'],
		], ['uuid']],
	];

	/**
	 * List agents
	 *
	 * @param int $limit Maximum number of results (default: 50)
	 * @param int $offset Offset for pagination (default: 0)
	 *
	 * @return (bool|mixed|string)[] Response with agents list
	 *
	 * @psalm-return array{success: bool, error?: string, details?: mixed, message?: string, data?: mixed}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function listAgents(int $limit = 50, int $offset = 0): array {
		try {
			$this->trace(message: 'Listing agents', context: ['limit' => $limit, 'offset' => $offset]);
			return $this->agentPage(limit: $limit, offset: $offset);
		} catch (\Exception $e) {
			return $this->failed(action: 'list agents', context: ['error' => $e->getMessage()]);
		}//end try
	}//end listAgents()

	/**
	 * One page of the agents the caller may see, with the total.
	 *
	 * @param int $limit  Maximum number of results.
	 * @param int $offset Offset for pagination.
	 *
	 * @return array The formatted success response.
	 *
	 * @throws \Exception When the mapper fails.
	 */
	private function agentPage(int $limit, int $offset): array {
		// Get agents via mapper (RBAC is enforced in mapper).
		$agents = $this->agentMapper->findAll(query: new ListQuery(limit: $limit, offset: $offset));
		$total = $this->agentMapper->count();

		return $this->formatSuccess(
			data: [
				'agents' => array_map(fn ($agent) => $agent->jsonSerialize(), $agents),
				'total' => $total,
				'limit' => $limit,
				'offset' => $offset,
			],
			message: "Found {$total} agents."
		);
	}//end agentPage()

	/**
	 * Get agent details
	 *
	 * @param string $uuid Agent UUID
	 *
	 * @return (bool|mixed|string)[] Response with agent details
	 *
	 * @psalm-return array{success: bool, error?: string, details?: mixed, message?: string, data?: mixed}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function getAgent(string $uuid): array {
		try {
			$this->trace(message: 'Getting agent', context: ['uuid' => $uuid]);

			// Find agent (RBAC enforced in mapper).
			$agent = $this->agentMapper->findByUuid(uuid: $uuid);

			return $this->formatSuccess(
				data: $agent->jsonSerialize(),
				message: "Agent '{$agent->getName()}' retrieved successfully."
			);
		} catch (DoesNotExistException $e) {
			return $this->notFound(uuid: $uuid);
		} catch (\Exception $e) {
			return $this->failed(action: 'get agent', context: ['uuid' => $uuid, 'error' => $e->getMessage()]);
		}//end try
	}//end getAgent()

	/**
	 * Create agent
	 *
	 * @param CreateAgentCommand $command The agent's name and optional description, type and system prompt
	 *
	 * @return (bool|mixed|string)[] Response with created agent
	 *
	 * @psalm-return array{success: bool, error?: string, details?: mixed, message?: string, data?: mixed}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function createAgent(CreateAgentCommand $command): array {
		return $this->insertAgent(
			name: $command->name,
			fields: ['setDescription' => $command->description, 'setType' => $command->type, 'setPrompt' => $command->systemPrompt]
		);
	}//end createAgent()

	/**
	 * Insert a new agent and report the outcome.
	 *
	 * @param string                     $name   Agent name
	 * @param array<string, string|null> $fields The optional fields, keyed by setter; null or empty is skipped.
	 *
	 * @return (bool|mixed|string)[] Response with created agent
	 *
	 * @psalm-return array{success: bool, error?: string, details?: mixed, message?: string, data?: mixed}
	 */
	private function insertAgent(string $name, array $fields): array {
		try {
			$this->trace(message: 'Creating agent', context: ['name' => $name]);

			// Save via mapper (RBAC and organisation are enforced in mapper).
			$agent = $this->agentMapper->insert($this->newAgent(name: $name, fields: $fields));

			return $this->formatSuccess(
				data: $agent->jsonSerialize(),
				message: "Agent '{$name}' created successfully with UUID {$agent->getUuid()}."
			);
		} catch (\Exception $e) {
			return $this->failed(action: 'create agent', context: ['name' => $name, 'error' => $e->getMessage()]);
		}//end try
	}//end insertAgent()

	/**
	 * A new agent entity with its name, the non-empty optional fields and the context's owner.
	 *
	 * @param string                     $name   Agent name
	 * @param array<string, string|null> $fields The optional fields, keyed by setter; null or empty is skipped.
	 *
	 * @return Agent The unsaved agent.
	 */
	private function newAgent(string $name, array $fields): Agent {
		$agent = new Agent();
		$agent->setName($name);

		foreach ($fields as $setter => $value) {
			if ($value !== null && $value !== '') {
				$agent->$setter($value);
			}
		}

		// Set current user as owner if we have agent context.
		if ($this->agent !== null) {
			$agent->setOwner($this->agent->getOwner());
		}

		return $agent;
	}//end newAgent()

	/**
	 * Update agent
	 *
	 * @param UpdateAgentCommand $command The agent's UUID and the fields to change; null keeps one
	 *
	 * @return (bool|mixed|string)[] Response with updated agent
	 *
	 * @psalm-return array{success: bool, error?: string, details?: mixed, message?: string, data?: mixed}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function updateAgent(UpdateAgentCommand $command): array {
		return $this->patchAgent(
			uuid: $command->uuid,
			fields: ['setName' => $command->name, 'setDescription' => $command->description, 'setPrompt' => $command->systemPrompt]
		);
	}//end updateAgent()

	/**
	 * Change the non-null fields of an agent and report the outcome.
	 *
	 * @param string                     $uuid   Agent UUID
	 * @param array<string, string|null> $fields The fields, keyed by setter; null keeps one.
	 *
	 * @return (bool|mixed|string)[] Response with updated agent
	 *
	 * @psalm-return array{success: bool, error?: string, details?: mixed, message?: string, data?: mixed}
	 */
	private function patchAgent(string $uuid, array $fields): array {
		try {
			return $this->saveAgentPatch(uuid: $uuid, fields: $fields);
		} catch (DoesNotExistException $e) {
			return $this->notFound(uuid: $uuid);
		} catch (\Exception $e) {
			return $this->failed(action: 'update agent', context: ['uuid' => $uuid, 'error' => $e->getMessage()]);
		}//end try
	}//end patchAgent()

	/**
	 * Load, patch and save one agent.
	 *
	 * @param string               $uuid   The agent UUID.
	 * @param array<string, mixed> $fields Setter name → value; null values are left alone.
	 *
	 * @return array The formatted success response.
	 *
	 * @throws DoesNotExistException When no agent has that UUID.
	 * @throws \Exception When loading or saving fails.
	 */
	private function saveAgentPatch(string $uuid, array $fields): array {
		$this->trace(message: 'Updating agent', context: ['uuid' => $uuid]);

		// Find agent (RBAC enforced in mapper).
		$agent = $this->agentMapper->findByUuid(uuid: $uuid);
		self::applySetters(entity: $agent, fields: $fields);

		// Save changes (RBAC enforced in mapper).
		$agent = $this->agentMapper->update($agent);

		return $this->formatSuccess(
			data: $agent->jsonSerialize(),
			message: 'Agent updated successfully.'
		);
	}//end saveAgentPatch()

	/**
	 * Delete agent
	 *
	 * @param string $uuid Agent UUID
	 *
	 * @return (bool|mixed|string)[] Response confirming deletion
	 *
	 * @psalm-return array{success: bool, error?: string, details?: mixed, message?: string, data?: mixed}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function deleteAgent(string $uuid): array {
		try {
			$this->trace(message: 'Deleting agent', context: ['uuid' => $uuid]);

			// Find agent (RBAC enforced in mapper).
			$agent = $this->agentMapper->findByUuid(uuid: $uuid);
			$name = $agent->getName();

			// Delete (RBAC enforced in mapper).
			$this->agentMapper->delete($agent);

			return $this->formatSuccess(data: ['uuid' => $uuid], message: "Agent '{$name}' deleted successfully.");
		} catch (DoesNotExistException $e) {
			return $this->notFound(uuid: $uuid);
		} catch (\Exception $e) {
			return $this->failed(action: 'delete agent', context: ['uuid' => $uuid, 'error' => $e->getMessage()]);
		}//end try
	}//end deleteAgent()

	/**
	 * Log one step of an agent operation at info level.
	 *
	 * @param string               $message What happens, without the tool prefix.
	 * @param array<string, mixed> $context The operation's arguments.
	 *
	 * @return void
	 */
	private function trace(string $message, array $context): void {
		$this->logger->info(
			message: '[AgentTool] '.$message,
			context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context)
		);
	}//end trace()

	/**
	 * Log a failed agent operation and answer with its error.
	 *
	 * @param string               $action  What failed, e.g. "get agent".
	 * @param array<string, mixed> $context The operation's arguments, ending with the failure's `error` message.
	 *
	 * @return array The formatted error response.
	 */
	private function failed(string $action, array $context): array {
		$this->logger->error(
			message: '[AgentTool] Failed to '.$action,
			context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context)
		);
		return $this->formatError(message: 'Failed to '.$action.': ' . $context['error']);
	}//end failed()

	/**
	 * The error for an agent UUID that does not exist or is not visible.
	 *
	 * @param string $uuid The agent UUID.
	 *
	 * @return array The formatted error response.
	 */
	private function notFound(string $uuid): array {
		return $this->formatError(message: "Agent with UUID '{$uuid}' not found.");
	}//end notFound()

	/**
	 * Execute a function by name
	 *
	 * @param string $functionName Name of the function to execute
	 * @param array $parameters Function parameters
	 * @param string|null $userId User ID for session context (optional)
	 *
	 * @return array Response
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) ToolInterface::executeFunction() passes the user
	 *     id; this tool runs as the request user.
	 */
	#[\Override]
	public function executeFunction(string $functionName, array $parameters, ?string $userId = null): array {
		return $this->invokeFunction(functionName: $functionName, parameters: $parameters);
	}//end executeFunction()
}//end class
