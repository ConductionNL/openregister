<?php

/**
 * McpToolStepConfig - checks an MCP tool step's config before it runs
 *
 * Split out of McpClientNode: the server address, the tool name, the
 * arguments object and the optional credential and result keys.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCP\IL10N;
use UnexpectedValueException;

/**
 * The rules an MCP tool step's config must meet.
 *
 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
 */
final class McpToolStepConfig {
	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translator for the refusal messages.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Refuse a config the step cannot run.
	 *
	 * @param array<string, mixed> $config The config.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the config cannot run.
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	public function assertValid(array $config): void {
		$this->assertServerUrl(config: $config);

		if (is_string($config['toolName'] ?? null) === false || trim($config['toolName']) === '') {
			throw new UnexpectedValueException(message: $this->l10n->t('An MCP tool step needs the name of the tool it calls.'));
		}

		$this->arguments(config: $config);
		$this->assertOptionalKeys(config: $config);
	}//end assertValid()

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
	 * Refuse a result key that is not a plain field name; an empty one is the default.
	 *
	 * @param mixed $resultKey The configured result key.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the key is malformed.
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
		$arguments = $this->decoded(arguments: ($config['arguments'] ?? []));
		if ($arguments === null || is_array($arguments) === false || ($arguments !== [] && array_is_list($arguments) === true)) {
			throw new UnexpectedValueException(message: $this->l10n->t('The arguments of an MCP tool step must be a JSON object.'));
		}

		return $arguments;
	}//end arguments()

	/**
	 * The arguments as configured: an empty string is no arguments, other text is decoded as JSON.
	 *
	 * @param mixed $arguments The configured arguments.
	 *
	 * @return mixed The arguments, decoded when they were text.
	 */
	private function decoded(mixed $arguments): mixed {
		if (is_string($arguments) === false) {
			return $arguments;
		}

		if (trim($arguments) === '') {
			return [];
		}

		return json_decode($arguments, true);
	}//end decoded()
}//end class
