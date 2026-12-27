<?php

/**
 * OpenRegister McpClientNode
 *
 * The flow step that calls one tool on an external MCP server.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\McpToolCall;
use OCA\OpenRegister\Kernel\Contracts\McpToolCallerInterface;
use OCA\OpenRegister\Kernel\Contracts\McpToolCallRefused;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCP\IL10N;
use OCP\IURLGenerator;

/**
 * Calls one tool on an external MCP server for every item, so any MCP server
 * becomes a flow action without a connector of its own.
 *
 * The tool name and arguments are templates over the item (`{{ field }}`).
 * The result lands on the item under `resultKey` (default `mcp`): the tool's
 * `content`, its `structuredContent`, `isError`, and `text`, the text parts
 * joined. A tool that reports an error fails the item unless
 * `continueOnToolError` is set; a server that cannot be reached or refuses the
 * call always fails it, so the step's onError policy decides what happens next.
 * A credential is named by its broker id and resolves as the run's credential
 * identity, never as a value in the flow.
 *
 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowValueTemplate::render() and FlowItems::item() are the flow item helpers.
 */
class McpClientNode implements ICallFlowNode, IFlowNodeConfigKeys, IFlowNodeConfigForm, IFlowNodeTaxonomy, McpClientNodeInterface {
	use FormFieldsTrait;

	/**
	 * Reads and validates the step's config.
	 *
	 * @var McpStepConfig
	 */
	private readonly McpStepConfig $settings;

	/**
	 * The node type.
	 */
	public const TYPE = McpToolCallerInterface::NODE_TYPE;

	/**
	 * Where the result lands on the item when the config names no key.
	 */
	public const DEFAULT_RESULT_KEY = 'mcp';

	/**
	 * Constructor.
	 *
	 * @param McpToolCallerInterface $caller Calls the tool (Integrations).
	 * @param IL10N                  $l10n   Translations.
	 * @param IURLGenerator          $urls   Builds the icon URL.
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	public function __construct(
		private readonly McpToolCallerInterface $caller,
		private readonly IL10N $l10n,
		private readonly IURLGenerator $urls,
	) {
		$this->settings = new McpStepConfig(l10n: $l10n);
	}//end __construct()

	/**
	 * The node type.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	#[\Override]
	public function getId(): string {
		return self::TYPE;
	}//end getId()

	/**
	 * The palette name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->l10n->t('Call an MCP tool');
	}//end getDisplayName()

	/**
	 * The palette description.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->l10n->t('Call a tool on an external MCP server for each item and add its answer to the item.');
	}//end getDescription()

	/**
	 * The palette icon.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->urls->imagePath('core', 'actions/external.svg');
	}//end getIcon()

	/**
	 * Available to administrators and users alike; credentials stay behind the broker's guards.
	 *
	 * @param int $scope The workflow scope.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	#[\Override]
	public function isAvailableForScope(int $scope): bool {
		// Scope 0 is the administrators' workflow scope, 1 the users' (OCP\WorkflowEngine\IManager::SCOPE_ADMIN and SCOPE_USER).
		return in_array($scope, [0, 1], true);
	}//end isAvailableForScope()

	/**
	 * The config keys.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	#[\Override]
	public function configKeys(): array {
		return ['serverUrl', 'toolName', 'arguments', 'credentialId', 'resultKey', 'continueOnToolError'];
	}//end configKeys()

	/**
	 * The config form.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	#[\Override]
	public function configForm(): array {
		return [...$this->callFields(), ...$this->answerFields()];
	}//end configForm()

	/**
	 * The form fields that say which tool on which server is called, with what.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function callFields(): array {
		return [
			$this->requiredField(field: new NodeFormField(key: 'serverUrl', label: $this->l10n->t('MCP server address'), type: 'text',
				help: $this->l10n->t('The address of the server\'s MCP endpoint, starting with https://.')
			)),
			$this->requiredField(field: new NodeFormField(key: 'toolName', label: $this->l10n->t('Tool'), type: 'text',
				help: $this->l10n->t('The name of the tool to call. May use {{ field }} from the item.')
			)),
			$this->field(field: new NodeFormField(key: 'arguments', label: $this->l10n->t('Arguments'), type: 'textarea',
				help: $this->l10n->t('The tool\'s arguments as a JSON object. Values may use {{ field }} from the item.')
			)),
		];
	}//end callFields()

	/**
	 * The form fields for the sign-in and for what happens with the answer.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function answerFields(): array {
		return [
			$this->credentialField(),
			$this->resultKeyField(),
			$this->continueOnToolErrorField(),
		];
	}//end answerFields()

	/**
	 * The form field that names the credential signing in to the server.
	 *
	 * @return array{key: string, label: string, type: string, help: string}
	 */
	private function credentialField(): array {
		return $this->field(field: new NodeFormField(key: 'credentialId', label: $this->l10n->t('Credential'), type: 'text',
			help: $this->l10n->t('The id of a stored credential that signs in to the server. Leave empty for a server that needs no sign-in.')
		));
	}//end credentialField()

	/**
	 * The form field that names the item field receiving the answer.
	 *
	 * @return array{key: string, label: string, type: string, help: string}
	 */
	private function resultKeyField(): array {
		return $this->field(field: new NodeFormField(key: 'resultKey', label: $this->l10n->t('Result field'), type: 'text',
			help: $this->l10n->t('The field on the item that receives the answer. Defaults to mcp.')
		));
	}//end resultKeyField()

	/**
	 * The form switch for keeping an item going when the tool reports an error.
	 *
	 * @return array{key: string, label: string, type: string, help: string}
	 */
	private function continueOnToolErrorField(): array {
		return $this->field(field: new NodeFormField(
			key: 'continueOnToolError',
			label: $this->l10n->t('Keep going when the tool reports an error'),
			type: 'boolean',
			help: $this->l10n->t('When on, an error the tool reports is added to the item instead of failing it.')
		));
	}//end continueOnToolErrorField()

	/**
	 * Refuse a config without a usable server address or tool, or with malformed optional keys.
	 *
	 * @param array<string, mixed> $config The config.
	 *
	 * @return void
	 *
	 * @throws \UnexpectedValueException When the config cannot run.
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		$this->settings->validate(config: $config);
	}//end validateConfig()

	/**
	 * Call the tool once per item and add its answer to the item.
	 *
	 * @param FlowNodeCall $call The items, config and run context.
	 *
	 * @return list<array<string, mixed>> One item per item in, carrying the answer.
	 *
	 * @throws McpToolCallRefused When the call is refused or the tool reports an error the step does not keep going on.
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	#[\Override]
	public function execute(FlowNodeCall $call): array {
		if ($call->items === []) {
			return [];
		}

		$this->validateConfig(config: $call->config);

		$out = [];
		foreach ($call->items as $index => $item) {
			$json  = (array)($item[FlowItems::JSON] ?? []);
			$out[] = FlowItems::item(
				json: $this->answered(json: $json, config: $call->config, context: $call->context),
				fromItemIndex: $index
			);
		}

		return $out;
	}//end execute()

	/**
	 * One item with the tool's answer added.
	 *
	 * @param array<string, mixed> $json    The item's record.
	 * @param array<string, mixed> $config  The validated config.
	 * @param array<string, mixed> $context The run context.
	 *
	 * @return array<string, mixed> The record with the answer under the result key.
	 *
	 * @throws McpToolCallRefused When the call is refused or the tool reports an error the step does not keep going on.
	 */
	private function answered(array $json, array $config, array $context): array {
		$toolName = trim((string)FlowValueTemplate::render(value: $config['toolName'], json: $json));
		$args     = FlowValueTemplate::render(value: $this->settings->arguments(config: $config), json: $json);

		// A refusal propagates as is: it is a RuntimeException, so the step's onError policy applies.
		$endpoint = $this->settings->endpoint(config: $config, context: $context);
		$result   = $this->caller->callTool(call: new McpToolCall(endpoint: $endpoint, toolName: $toolName, arguments: (array)$args));

		$text = $this->textOf(content: $result['content']);
		if ($result['isError'] === true && ($config['continueOnToolError'] ?? false) !== true) {
			throw $this->settings->toolError(toolName: $toolName, text: $text);
		}

		$json[$this->settings->resultKey(config: $config)] = [...$result, 'text' => $text];

		return $json;
	}//end answered()

	/**
	 * The text parts of a tool's content, joined by blank lines.
	 *
	 * @param list<mixed> $content The content parts.
	 *
	 * @return string
	 */
	private function textOf(array $content): string {
		$texts = [];
		foreach ($content as $part) {
			if (is_array($part) === true && ($part['type'] ?? null) === 'text' && is_string($part['text'] ?? null) === true) {
				$texts[] = $part['text'];
			}
		}

		return implode("\n\n", $texts);
	}//end textOf()

	/**
	 * The BPMN kind: a service task.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	#[\Override]
	public function getKind(): string {
		return IFlowNodeTaxonomy::KIND_SERVICE_TASK;
	}//end getKind()

	/**
	 * The palette category.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	#[\Override]
	public function getCategory(): string {
		return IFlowNodeTaxonomy::CATEGORY_INTEGRATIONS;
	}//end getCategory()
}//end class
