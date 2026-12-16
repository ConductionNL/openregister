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

use OCA\OpenRegister\Kernel\Contracts\McpEndpoint;
use OCA\OpenRegister\Kernel\Contracts\McpToolCall;
use OCA\OpenRegister\Kernel\Contracts\McpToolCallerInterface;
use OCA\OpenRegister\Kernel\Contracts\McpToolCallRefused;
use OCA\OpenRegister\Service\Flow\FlowCredentialIdentity;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use UnexpectedValueException;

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
		return in_array($scope, [IManager::SCOPE_ADMIN, IManager::SCOPE_USER], true);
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
			$this->field(field: new NodeFormField(key: 'credentialId', label: $this->l10n->t('Credential'), type: 'text',
				help: $this->l10n->t('The id of a stored credential that signs in to the server. Leave empty for a server that needs no sign-in.')
			)),
			$this->field(field: new NodeFormField(key: 'resultKey', label: $this->l10n->t('Result field'), type: 'text',
				help: $this->l10n->t('The field on the item that receives the answer. Defaults to mcp.')
			)),
			$this->field(field: new NodeFormField(
				key: 'continueOnToolError',
				label: $this->l10n->t('Keep going when the tool reports an error'),
				type: 'boolean',
				help: $this->l10n->t('When on, an error the tool reports is added to the item instead of failing it.')
			)),
		];
	}//end answerFields()

	/**
	 * Refuse a config without a usable server address or tool, or with malformed optional keys.
	 *
	 * @param array<string, mixed> $config The config.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the config cannot run.
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	#[\Override]
	public function validateConfig(array $config): void {
		$this->assertServerUrl(config: $config);

		if (is_string($config['toolName'] ?? null) === false || trim($config['toolName']) === '') {
			throw new UnexpectedValueException(message: $this->l10n->t('An MCP tool step needs the name of the tool it calls.'));
		}

		$this->arguments(config: $config);
		$this->assertOptionalKeys(config: $config);
	}//end validateConfig()

	/**
	 * Refuse a server address that is not an absolute http(s) URL.
	 *
	 * @param array<string, mixed> $config The config.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the address is not usable.
	 */
	private function assertServerUrl(array $config): void {
		$serverUrl = '';
		if (is_string($config['serverUrl'] ?? null) === true) {
			$serverUrl = trim($config['serverUrl']);
		}

		$scheme = strtolower((string)parse_url($serverUrl, PHP_URL_SCHEME));
		if (in_array($scheme, ['http', 'https'], true) === false || (string)parse_url($serverUrl, PHP_URL_HOST) === '') {
			throw new UnexpectedValueException(message: $this->l10n->t('An MCP tool step needs the server\'s address, starting with https://.'));
		}
	}//end assertServerUrl()

	/**
	 * Refuse a credential that is not an id, or a result key that is not a plain field name.
	 *
	 * @param array<string, mixed> $config The config.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When an optional key is malformed.
	 */
	private function assertOptionalKeys(array $config): void {
		$credentialId = ($config['credentialId'] ?? null);
		if ($credentialId !== null && is_string($credentialId) === false) {
			throw new UnexpectedValueException(message: $this->l10n->t('The credential of an MCP tool step is named by its id.'));
		}

		$resultKey = ($config['resultKey'] ?? '');
		if ($resultKey === '') {
			return;
		}

		if (is_string($resultKey) === false || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $resultKey) !== 1) {
			throw new UnexpectedValueException(message: $this->l10n->t('The result field of an MCP tool step must be a plain field name.'));
		}
	}//end assertOptionalKeys()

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
		$args     = FlowValueTemplate::render(value: $this->arguments(config: $config), json: $json);

		// A refusal propagates as is: it is a RuntimeException, so the step's onError policy applies.
		$endpoint = $this->endpoint(config: $config, context: $context);
		$result   = $this->caller->callTool(call: new McpToolCall(endpoint: $endpoint, toolName: $toolName, arguments: (array)$args));

		$text = $this->textOf(content: $result['content']);
		if ($result['isError'] === true && ($config['continueOnToolError'] ?? false) !== true) {
			throw $this->toolError(toolName: $toolName, text: $text);
		}

		$json[$this->resultKey(config: $config)] = [...$result, 'text' => $text];

		return $json;
	}//end answered()

	/**
	 * The server to call, signed in as the config and the run say.
	 *
	 * @param array<string, mixed> $config  The validated config.
	 * @param array<string, mixed> $context The run context.
	 *
	 * @return McpEndpoint
	 */
	private function endpoint(array $config, array $context): McpEndpoint {
		return new McpEndpoint(
			url: trim((string)$config['serverUrl']),
			credentialId: $this->credentialId(config: $config),
			actingUserId: $this->actingUser(context: $context)
		);
	}//end endpoint()

	/**
	 * The refusal for an error the tool reported.
	 *
	 * @param string $toolName The tool that was called.
	 * @param string $text     The text of the tool's answer, empty when it gave none.
	 *
	 * @return McpToolCallRefused
	 */
	private function toolError(string $toolName, string $text): McpToolCallRefused {
		$details = $text;
		if ($details === '') {
			$details = $this->l10n->t('no details given');
		}

		return new McpToolCallRefused(
			message: $this->l10n->t('The MCP tool %1$s reported an error: %2$s', [$toolName, $details])
		);
	}//end toolError()

	/**
	 * The field on the item that receives the answer.
	 *
	 * @param array<string, mixed> $config The validated config.
	 *
	 * @return string
	 */
	private function resultKey(array $config): string {
		$resultKey = trim((string)($config['resultKey'] ?? ''));
		if ($resultKey === '') {
			return self::DEFAULT_RESULT_KEY;
		}

		return $resultKey;
	}//end resultKey()

	/**
	 * The arguments object: an array, or a JSON object written in the form.
	 *
	 * @param array<string, mixed> $config The config.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws UnexpectedValueException When the arguments are not an object.
	 */
	private function arguments(array $config): array {
		$arguments = ($config['arguments'] ?? []);
		if (is_string($arguments) === true && trim($arguments) === '') {
			$arguments = [];
		}

		if (is_string($arguments) === true) {
			$arguments = json_decode($arguments, true);
		}

		if ($arguments === null || is_array($arguments) === false || ($arguments !== [] && array_is_list($arguments) === true)) {
			throw new UnexpectedValueException(message: $this->l10n->t('The arguments of an MCP tool step must be a JSON object.'));
		}

		return $arguments;
	}//end arguments()

	/**
	 * The configured credential id, or null for none.
	 *
	 * @param array<string, mixed> $config The config.
	 *
	 * @return string|null
	 */
	private function credentialId(array $config): ?string {
		$credentialId = trim((string)($config['credentialId'] ?? ''));
		if ($credentialId === '') {
			return null;
		}

		return $credentialId;
	}//end credentialId()

	/**
	 * The user the run's credentials resolve as: the stored credential identity, else the run's runAs.
	 *
	 * @param array<string, mixed> $context The run context.
	 *
	 * @return string|null
	 */
	private function actingUser(array $context): ?string {
		$uid = trim((string)($context[FlowCredentialIdentity::CONTEXT_KEY] ?? ($context[FlowRunServiceInterface::RUN_AS_CONTEXT_KEY] ?? '')));
		if ($uid === '') {
			return null;
		}

		return $uid;
	}//end actingUser()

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
