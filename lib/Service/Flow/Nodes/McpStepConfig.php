<?php

/**
 * McpStepConfig: reads and validates the config of an MCP tool step.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\McpEndpoint;
use OCA\OpenRegister\Kernel\Contracts\McpToolCallRefused;
use OCA\OpenRegister\Service\Flow\FlowCredentialIdentity;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCP\IL10N;
use UnexpectedValueException;

/**
 * What an MCP tool step's config says: its server, tool, arguments, credential and result field.
 *
 * Split out of {@see McpClientNode}.
 *
 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
 */
class McpStepConfig {

	/**
	 * Where the result lands on the item when the config names no key.
	 */
	public const DEFAULT_RESULT_KEY = 'mcp';

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations for the refusals.
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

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
	public function validate(array $config): void {
		$this->assertServerUrl(config: $config);

		if (is_string($config['toolName'] ?? null) === false || trim($config['toolName']) === '') {
			throw new UnexpectedValueException(message: $this->l10n->t('An MCP tool step needs the name of the tool it calls.'));
		}

		$this->arguments(config: $config);
		$this->assertOptionalKeys(config: $config);
	}//end validate()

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

		$this->assertResultKey(resultKey: ($config['resultKey'] ?? ''));
	}//end assertOptionalKeys()

	/**
	 * Refuse a result key that is set but is not a plain field name.
	 *
	 * @param mixed $resultKey The configured result key; an empty string means none.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the result key is malformed.
	 */
	private function assertResultKey(mixed $resultKey): void {
		if ($resultKey === '') {
			return;
		}

		if (is_string($resultKey) === false || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $resultKey) !== 1) {
			throw new UnexpectedValueException(message: $this->l10n->t('The result field of an MCP tool step must be a plain field name.'));
		}
	}//end assertResultKey()

	/**
	 * The arguments object: an array, or a JSON object written in the form.
	 *
	 * @param array<string, mixed> $config The config.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws UnexpectedValueException When the arguments are not an object.
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	public function arguments(array $config): array {
		$arguments = self::decodedArguments(arguments: ($config['arguments'] ?? []));
		if (is_array($arguments) === false || ($arguments !== [] && array_is_list($arguments) === true)) {
			throw new UnexpectedValueException(message: $this->l10n->t('The arguments of an MCP tool step must be a JSON object.'));
		}

		return $arguments;
	}//end arguments()

	/**
	 * The arguments as configured, with a JSON string decoded and a blank string read as none.
	 *
	 * @param mixed $arguments The configured arguments.
	 *
	 * @return mixed The decoded arguments; null for a string that is not valid JSON.
	 */
	private static function decodedArguments(mixed $arguments): mixed {
		if (is_string($arguments) === false) {
			return $arguments;
		}

		if (trim($arguments) === '') {
			return [];
		}

		return json_decode($arguments, true);
	}//end decodedArguments()

	/**
	 * The configured credential id, or null for none.
	 *
	 * @param array<string, mixed> $config The config.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	public function credentialId(array $config): ?string {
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
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	public function actingUser(array $context): ?string {
		$uid = trim((string)($context[FlowCredentialIdentity::CONTEXT_KEY] ?? ($context[FlowRunServiceInterface::RUN_AS_CONTEXT_KEY] ?? '')));
		if ($uid === '') {
			return null;
		}

		return $uid;
	}//end actingUser()

	/**
	 * The server to call, signed in as the config and the run say.
	 *
	 * @param array<string, mixed> $config  The validated config.
	 * @param array<string, mixed> $context The run context.
	 *
	 * @return McpEndpoint
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	public function endpoint(array $config, array $context): McpEndpoint {
		return new McpEndpoint(
			url: trim((string)$config['serverUrl']),
			credentialId: $this->credentialId(config: $config),
			actingUserId: $this->actingUser(context: $context)
		);
	}//end endpoint()

	/**
	 * The field on the item that receives the answer.
	 *
	 * @param array<string, mixed> $config The validated config.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	public function resultKey(array $config): string {
		$resultKey = trim((string)($config['resultKey'] ?? ''));
		if ($resultKey === '') {
			return self::DEFAULT_RESULT_KEY;
		}

		return $resultKey;
	}//end resultKey()

	/**
	 * The refusal for an error the tool reported.
	 *
	 * @param string $toolName The tool that was called.
	 * @param string $text     The text of the tool's answer, empty when it gave none.
	 *
	 * @return McpToolCallRefused
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	public function toolError(string $toolName, string $text): McpToolCallRefused {
		$details = $text;
		if ($details === '') {
			$details = $this->l10n->t('no details given');
		}

		return new McpToolCallRefused(
			message: $this->l10n->t('The MCP tool %1$s reported an error: %2$s', [$toolName, $details])
		);
	}//end toolError()
}//end class
