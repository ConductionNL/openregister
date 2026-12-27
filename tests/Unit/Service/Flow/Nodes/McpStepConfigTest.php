<?php

/**
 * The MCP tool step's configuration is validated with a plain reason, and read into an endpoint, arguments and a result key.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\FlowCredentialIdentity;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Flow\Nodes\McpStepConfig;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * @covers \OCA\OpenRegister\Service\Flow\Nodes\McpStepConfig
 * @uses   \OCA\OpenRegister\Kernel\Contracts\McpEndpoint
 * @uses   \OCA\OpenRegister\Kernel\Contracts\McpToolCallRefused
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class McpStepConfigTest extends TestCase {

	private function config(): McpStepConfig {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, $parameters = []): string => vsprintf($text, (array)$parameters)
		);

		return new McpStepConfig($l10n);
	}

	private static function valid(array $extra = []): array {
		return ['serverUrl' => 'https://mcp.example.org/rpc', 'toolName' => 'search'] + $extra;
	}

	public function testAWellFormedStepIsAccepted(): void {
		$this->config()->validate(self::valid(['arguments' => '{"q":"x"}', 'credentialId' => 'cred-1', 'resultKey' => 'found_1']));
		$this->addToAssertionCount(1);
	}

	/**
	 * @return array<string, array{array<string, mixed>, string}>
	 */
	public static function refusals(): array {
		return [
			'no server' => [['toolName' => 'search'], "server's address"],
			'not http' => [['serverUrl' => 'ftp://mcp.example.org', 'toolName' => 'search'], "server's address"],
			'no host' => [['serverUrl' => 'https://', 'toolName' => 'search'], "server's address"],
			'no tool' => [['serverUrl' => 'https://mcp.example.org'], 'name of the tool'],
			'blank tool' => [['serverUrl' => 'https://mcp.example.org', 'toolName' => '  '], 'name of the tool'],
			'array arguments list' => [self::validWith(['arguments' => [1, 2]]), 'must be a JSON object'],
			'bad json arguments' => [self::validWith(['arguments' => '{nope']), 'must be a JSON object'],
			'numeric credential' => [self::validWith(['credentialId' => 7]), 'named by its id'],
			'bad result key' => [self::validWith(['resultKey' => '1bad key']), 'plain field name'],
			'non string result key' => [self::validWith(['resultKey' => ['a']]), 'plain field name'],
		];
	}

	private static function validWith(array $extra): array {
		return self::valid($extra);
	}

	#[DataProvider('refusals')]
	public function testAMalformedStepIsRefusedWithItsReason(array $config, string $reason): void {
		try {
			$this->config()->validate($config);
			$this->fail('The step should be refused');
		} catch (UnexpectedValueException $e) {
			$this->assertStringContainsString($reason, $e->getMessage());
		}
	}

	public function testArgumentsAreAnObjectGivenAsArrayJsonOrNothing(): void {
		$config = $this->config();

		$this->assertSame([], $config->arguments([]));
		$this->assertSame([], $config->arguments(['arguments' => '  ']));
		$this->assertSame(['q' => 'x'], $config->arguments(['arguments' => '{"q":"x"}']));
		$this->assertSame(['q' => 'x'], $config->arguments(['arguments' => ['q' => 'x']]));
		$this->assertSame([], $config->arguments(['arguments' => '{}']));
	}

	public function testACredentialIdIsTrimmedAndBlankIsNone(): void {
		$config = $this->config();

		$this->assertSame('cred-1', $config->credentialId(['credentialId' => ' cred-1 ']));
		$this->assertNull($config->credentialId(['credentialId' => '  ']));
		$this->assertNull($config->credentialId([]));
	}

	public function testTheActingUserIsTheCredentialIdentityThenTheRunAs(): void {
		$config = $this->config();

		$this->assertSame('ident', $config->actingUser([FlowCredentialIdentity::CONTEXT_KEY => 'ident', FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => 'runner']));
		$this->assertSame('runner', $config->actingUser([FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => ' runner ']));
		$this->assertNull($config->actingUser([]));
	}

	public function testTheEndpointCarriesTheTrimmedUrlCredentialAndActingUser(): void {
		$endpoint = $this->config()->endpoint(
			self::valid(['serverUrl' => ' https://mcp.example.org/rpc ', 'credentialId' => 'cred-1']),
			[FlowRunServiceInterface::RUN_AS_CONTEXT_KEY => 'runner']
		);

		$this->assertSame('https://mcp.example.org/rpc', $endpoint->url);
		$this->assertSame('cred-1', $endpoint->credentialId);
		$this->assertSame('runner', $endpoint->actingUserId);
	}

	public function testTheResultKeyDefaultsToMcp(): void {
		$config = $this->config();

		$this->assertSame('mcp', $config->resultKey([]));
		$this->assertSame('mcp', $config->resultKey(['resultKey' => ' ']));
		$this->assertSame('found', $config->resultKey(['resultKey' => ' found ']));
	}

	public function testAToolErrorNamesTheToolAndTheDetails(): void {
		$this->assertSame('The MCP tool search reported an error: rate limited', $this->config()->toolError('search', 'rate limited')->getMessage());
		$this->assertSame('The MCP tool search reported an error: no details given', $this->config()->toolError('search', '')->getMessage());
	}
}
