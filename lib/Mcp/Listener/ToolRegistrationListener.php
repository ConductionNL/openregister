<?php

/**
 * OpenRegister Tool Registration Listener
 *
 * Listens to ToolRegistrationEvent and registers OpenRegister's built-in tools.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Mcp\Listener;

use OCA\OpenRegister\Event\ToolRegistrationEvent;
use OCA\OpenRegister\Mcp\IMcpToolProvider;
use OCA\OpenRegister\Mcp\Service\Mcp\McpToolsService;
use OCA\OpenRegister\Mcp\Tool\McpProviderBridge;
use OCA\OpenRegister\Mcp\Tool\ToolInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Tool Registration Listener
 *
 * Registers OpenRegister's built-in tools when the ToolRegistrationEvent is dispatched.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @template-implements IEventListener<ToolRegistrationEvent>
 */
class ToolRegistrationListener implements IEventListener {

	/**
	 * The built-in MCP providers whose tools the hardcoded ToolRegistry entries
	 * already cover. Named as strings and checked with is_a(), so the listener
	 * does not depend on the three classes.
	 */
	private const COVERED_PROVIDERS = [
		'OCA\\OpenRegister\\Mcp\\BuiltIn\\RegistersToolProvider',
		'OCA\\OpenRegister\\Mcp\\BuiltIn\\SchemasToolProvider',
		'OCA\\OpenRegister\\Mcp\\BuiltIn\\ObjectsToolProvider',
	];

	/**
	 * Constructor
	 *
	 * @param BuiltinDataTools     $dataTools       The register, schema and objects tools.
	 * @param BuiltinPlatformTools $platformTools   The application and agent tools.
	 * @param McpToolsService      $mcpToolsService MCP tools service used to register MCP-sourced tools.
	 * @param LoggerInterface      $logger          PSR logger.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly BuiltinDataTools $dataTools,
		private readonly BuiltinPlatformTools $platformTools,
		private readonly McpToolsService $mcpToolsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle the event
	 *
	 * @param Event $event The event
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if (($event instanceof ToolRegistrationEvent) === false) {
			return;
		}

		$this->registerBuiltinTools(event: $event);
		$this->bridgeMcpProviderTools(event: $event);
	}//end handle()

	/**
	 * Register the five built-in OpenRegister tools into the ToolRegistrationEvent.
	 *
	 * @param ToolRegistrationEvent $event The tool registration event.
	 *
	 * @return void
	 */
	private function registerBuiltinTools(ToolRegistrationEvent $event): void {
		foreach ($this->builtinTools() as $id => [$tool, $icon]) {
			$event->registerTool(
				id: $id,
				tool: $tool,
				metadata: [
					'name' => $tool->getName(),
					'description' => $tool->getDescription(),
					'icon' => $icon,
					'app' => 'openregister',
				]
			);
		}
	}//end registerBuiltinTools()

	/**
	 * The built-in tools in registration order, keyed by registry id.
	 *
	 * @return array<string, array{0: ToolInterface, 1: string}> Tool and icon per id.
	 */
	private function builtinTools(): array {
		return [
			'openregister.register' => [$this->dataTools->registerTool, 'icon-category-office'],
			'openregister.schema' => [$this->dataTools->schemaTool, 'icon-category-customization'],
			'openregister.objects' => [$this->dataTools->objectsTool, 'icon-category-organization'],
			'openregister.application' => [$this->platformTools->applicationTool, 'icon-category-integration'],
			'openregister.agent' => [$this->platformTools->agentTool, 'icon-category-monitoring'],
		];
	}//end builtinTools()

	/**
	 * Bridge every per-app IMcpToolProvider's function into the ToolRegistrationEvent.
	 *
	 * ToolRegistry enforces the id format `app_name.tool_name` so we register ONE
	 * bridge instance per (provider, function) pair under its full MCP id (e.g.
	 * `openbuild.createApp`). The bridge is configured via setOnlyMcpId() so each
	 * entry's getFunctions() returns just that one descriptor — preventing the LLM
	 * from seeing the same provider's tool list duplicated across N registry entries.
	 *
	 * @param ToolRegistrationEvent $event The tool registration event.
	 *
	 * @return void
	 */
	private function bridgeMcpProviderTools(ToolRegistrationEvent $event): void {
		foreach ($this->mcpToolsService->getProviders() as $provider) {
			// Skip the built-in MCP providers for registers, schemas and objects:
			// the hardcoded ToolRegistry entries already cover them, and the LLM
			// must not see two parallel sets with subtly different shapes. The
			// OTHER built-ins (flows, integrations) have no hardcoded entry, so
			// they are bridged: skipping every `openregister` provider by app id
			// left `openregister.runFlow` unreachable through the ToolRegistry
			// (and the ToolRegistryFacade apps call), so an agent could not run
			// a flow at all (seen live from hermiq custom tools, 25 Nov 2026).
			if ($this->coveredByBuiltinEntries(provider: $provider, appId: $provider->getAppId()) === true) {
				continue;
			}

			$this->bridgeProviderSafely(event: $event, provider: $provider);
		}//end foreach
	}//end bridgeMcpProviderTools()

	/**
	 * Bridge one provider, logging instead of failing when it throws.
	 *
	 * @param ToolRegistrationEvent $event    The tool registration event.
	 * @param IMcpToolProvider      $provider The provider.
	 *
	 * @return void
	 */
	private function bridgeProviderSafely(ToolRegistrationEvent $event, IMcpToolProvider $provider): void {
		try {
			$this->bridgeProviderDescriptors(event: $event, provider: $provider);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'[ToolRegistrationListener] Failed to bridge MCP provider',
				['appId' => $provider->getAppId(), 'error' => $e->getMessage()]
			);
		}//end try
	}//end bridgeProviderSafely()

	/**
	 * Whether a provider's tools are already registered as hardcoded ToolRegistry entries.
	 *
	 * @param IMcpToolProvider $provider The provider.
	 * @param string           $appId    Its app id.
	 *
	 * @return bool True for the registers, schemas and objects providers.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	private function coveredByBuiltinEntries(IMcpToolProvider $provider, string $appId): bool {
		if (in_array($appId, ['registers', 'schemas', 'objects'], true) === true) {
			return true;
		}

		foreach (self::COVERED_PROVIDERS as $class) {
			if (is_a($provider, $class) === true) {
				return true;
			}
		}

		return false;
	}//end coveredByBuiltinEntries()

	/**
	 * Iterate a single provider's tool descriptors and register each as a bridge.
	 *
	 * @param ToolRegistrationEvent $event    The tool registration event.
	 * @param object                $provider The MCP tool provider; its getAppId() names the app.
	 *
	 * @return void
	 */
	private function bridgeProviderDescriptors(ToolRegistrationEvent $event, object $provider): void {
		foreach ($provider->getTools() as $descriptor) {
			$mcpId = (string)($descriptor['id'] ?? '');
			if ($this->isRegistryId(mcpId: $mcpId) === false) {
				// Tool id is non-conforming (camelCase or missing dot). Skip
				// — the LLM-visible id MUST match the ToolRegistry regex
				// (app_name.tool_name, or app_name.schema.verb for ADR-063
				// chain-2 schema-derived tools), and the agent's tools array
				// stores MCP ids verbatim.
				continue;
			}

			[$bridge, $metadata] = $this->bridgeFor(provider: $provider, descriptor: $descriptor);
			$event->registerTool(id: $mcpId, tool: $bridge, metadata: $metadata);
		}//end foreach
	}//end bridgeProviderDescriptors()

	/**
	 * Whether an MCP id matches the ToolRegistry id format.
	 *
	 * @param string $mcpId The MCP tool id.
	 *
	 * @return bool True for `app_name.tool_name` (and deeper dotted) ids.
	 */
	private function isRegistryId(string $mcpId): bool {
		return $mcpId !== '' && preg_match('/^[a-z0-9_]+(\.[a-zA-Z0-9_]+)+$/', $mcpId) === 1;
	}//end isRegistryId()

	/**
	 * The single-function bridge and registry metadata for one descriptor of a provider.
	 *
	 * @param object $provider   The MCP tool provider; its getAppId() names the app.
	 * @param array  $descriptor The tool descriptor; its id is a valid registry id.
	 *
	 * @return array{0: McpProviderBridge, 1: array<string, string>} The bridge and its metadata.
	 */
	private function bridgeFor(object $provider, array $descriptor): array {
		$mcpId  = (string)$descriptor['id'];
		$bridge = new McpProviderBridge(provider: $provider, logger: $this->logger);
		$bridge->setOnlyMcpId($mcpId);

		return [
			$bridge,
			[
				'name' => (string)($descriptor['name'] ?? $mcpId),
				'description' => (string)($descriptor['description'] ?? ''),
				'icon' => 'icon-category-integration',
				'app' => $provider->getAppId(),
			],
		];
	}//end bridgeFor()
}//end class
