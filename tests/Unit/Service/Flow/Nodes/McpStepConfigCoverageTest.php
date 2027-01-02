<?php

/**
 * The configuration of an MCP tool flow step: what it refuses at save time, and the endpoint, arguments, result key and error it derives.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\McpEndpoint;
use OCA\OpenRegister\Service\Flow\Nodes\McpStepConfig;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
 */
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\McpEndpoint::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\McpToolCallRefused::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\McpStepConfig::class)]
final class McpStepConfigCoverageTest extends TestCase {

	private const VALID = ['serverUrl' => 'https://mcp.example.org/rpc', 'toolName' => 'lookup'];

	private McpStepConfig $config;

	/**
	 * Build the subject with a translator that fills in its parameters.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));

		$this->config = new McpStepConfig(l10n: $l10n);
	}//end setUp()

	/**
	 * Valid configurations pass.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function validConfigs(): array {
		return [
			'minimal' => [self::VALID],
			'http and json args' => [['serverUrl' => ' http://localhost:8000 ', 'toolName' => 'x', 'arguments' => '{"a": 1}']],
			'blank argument text' => [self::VALID + ['arguments' => '  ']],
			'credential and key' => [self::VALID + ['credentialId' => 'c-1', 'resultKey' => '_out2']],
			'empty result key' => [self::VALID + ['resultKey' => '']],
		];
	}//end validConfigs()

	/**
	 * A valid configuration is accepted.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return void
	 */
	#[DataProvider('validConfigs')]
	public function testValidConfigPasses(array $config): void {
		$this->config->validate(config: $config);
		$this->addToAssertionCount(1);
	}//end testValidConfigPasses()

	/**
	 * Invalid configurations and the message each is refused with.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function invalidConfigs(): array {
		$address = 'An MCP tool step needs the server\'s address, starting with https://.';
		$arguments = 'The arguments of an MCP tool step must be a JSON object.';
		$resultKey = 'The result field of an MCP tool step must be a plain field name.';

		return [
			'no server' => [['toolName' => 'x'], $address],
			'server not a string' => [['serverUrl' => 5, 'toolName' => 'x'], $address],
			'ftp server' => [['serverUrl' => 'ftp://host/x', 'toolName' => 'x'], $address],
			'server without host' => [['serverUrl' => 'https:path', 'toolName' => 'x'], $address],
			'no tool' => [['serverUrl' => 'https://h'], 'An MCP tool step needs the name of the tool it calls.'],
			'blank tool' => [['serverUrl' => 'https://h', 'toolName' => '  '], 'An MCP tool step needs the name of the tool it calls.'],
			'arguments list' => [self::VALID + ['arguments' => [1, 2]], $arguments],
			'arguments bad json' => [self::VALID + ['arguments' => '{nope'], $arguments],
			'arguments scalar' => [self::VALID + ['arguments' => 7], $arguments],
			'credential not text' => [self::VALID + ['credentialId' => 12], 'The credential of an MCP tool step is named by its id.'],
			'result key spaced' => [self::VALID + ['resultKey' => 'my key'], $resultKey],
			'result key digit' => [self::VALID + ['resultKey' => '1st'], $resultKey],
			'result key array' => [self::VALID + ['resultKey' => ['a']], $resultKey],
		];
	}//end invalidConfigs()

	/**
	 * An invalid configuration is refused with its message.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 * @param string $message The expected refusal.
	 *
	 * @return void
	 */
	#[DataProvider('invalidConfigs')]
	public function testInvalidConfigIsRefused(array $config, string $message): void {
		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage($message);

		$this->config->validate(config: $config);
	}//end testInvalidConfigIsRefused()

	/**
	 * Arguments come from an array or a JSON object text; none or blank is an empty object.
	 *
	 * @return void
	 */
	public function testArgumentsComeFromAnArrayOrJsonText(): void {
		$this->assertSame(['a' => 1], $this->config->arguments(config: ['arguments' => ['a' => 1]]));
		$this->assertSame(['a' => [1, 2]], $this->config->arguments(config: ['arguments' => '{"a": [1, 2]}']));
		$this->assertSame([], $this->config->arguments(config: []));
		$this->assertSame([], $this->config->arguments(config: ['arguments' => '']));
		$this->assertSame([], $this->config->arguments(config: ['arguments' => '{}']));
	}//end testArgumentsComeFromAnArrayOrJsonText()

	/**
	 * The endpoint carries the trimmed url, the credential and the acting user.
	 *
	 * @return void
	 */
	public function testTheEndpointCarriesUrlCredentialAndUser(): void {
		$endpoint = $this->config->endpoint(
			config: ['serverUrl' => ' https://h/rpc ', 'credentialId' => ' c-1 '],
			context: ['credentialIdentity' => ' svc ', 'runAs' => 'alice']
		);

		$this->assertInstanceOf(McpEndpoint::class, $endpoint);
		$this->assertSame('https://h/rpc', $endpoint->url);
		$this->assertSame('c-1', $endpoint->credentialId);
		$this->assertSame('svc', $endpoint->actingUserId);
	}//end testTheEndpointCarriesUrlCredentialAndUser()

	/**
	 * A blank credential id is none.
	 *
	 * @return void
	 */
	public function testCredentialId(): void {
		$this->assertNull($this->config->credentialId(config: ['credentialId' => '  ']));
		$this->assertNull($this->config->credentialId(config: []));
		$this->assertSame('c', $this->config->credentialId(config: ['credentialId' => 'c']));
	}//end testCredentialId()

	/**
	 * The credential identity wins over the run-as user; neither gives none.
	 *
	 * @return void
	 */
	public function testActingUser(): void {
		$this->assertSame('alice', $this->config->actingUser(context: ['runAs' => ' alice ']));
		$this->assertSame('svc', $this->config->actingUser(context: ['credentialIdentity' => 'svc', 'runAs' => 'alice']));
		$this->assertNull($this->config->actingUser(context: ['runAs' => ' ']));
		$this->assertNull($this->config->actingUser(context: []));
	}//end testActingUser()

	/**
	 * The result key defaults to `mcp`.
	 *
	 * @return void
	 */
	public function testTheResultKeyDefaultsToMcp(): void {
		$this->assertSame('mcp', McpStepConfig::DEFAULT_RESULT_KEY);
		$this->assertSame('mcp', $this->config->resultKey(config: ['resultKey' => ' ']));
		$this->assertSame('mcp', $this->config->resultKey(config: []));
		$this->assertSame('out', $this->config->resultKey(config: ['resultKey' => ' out ']));
	}//end testTheResultKeyDefaultsToMcp()

	/**
	 * A tool error names the tool and its text, or says no details were given.
	 *
	 * @return void
	 */
	public function testAToolErrorNamesTheToolAndItsText(): void {
		$this->assertSame('The MCP tool lookup reported an error: rate limited', $this->config->toolError(toolName: 'lookup', text: 'rate limited')->getMessage());
		$this->assertSame('The MCP tool lookup reported an error: no details given', $this->config->toolError(toolName: 'lookup', text: '')->getMessage());
	}//end testAToolErrorNamesTheToolAndItsText()
}//end class
