<?php

/**
 * A built-in tool provider reads its descriptors from a constant or from a JSON file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\BuiltIn
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\BuiltIn;

use OCA\OpenRegister\Mcp\BuiltIn\AbstractBuiltInToolProvider;
use OCA\OpenRegister\Mcp\BuiltIn\FlowMcpToolProvider;
use OCA\OpenRegister\Mcp\BuiltIn\IntegrationsToolProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The TOOLS constant and the TOOLS_FILE JSON file both give a provider its descriptors.
 */
#[CoversClass(AbstractBuiltInToolProvider::class)]
final class AbstractBuiltInToolProviderToolsFileTest extends TestCase {

	/**
	 * A provider without a file answers its TOOLS constant.
	 *
	 * @return void
	 */
	public function testAProviderWithoutAFileAnswersItsConstant(): void {
		$provider = new class extends AbstractBuiltInToolProvider {
			protected const TOOLS = [['id' => 'test.constant']];

			/**
			 * Not called.
			 *
			 * @param string $toolId    The tool.
			 * @param array  $arguments The arguments.
			 *
			 * @return array
			 */
			public function invokeTool(string $toolId, array $arguments): array {
				return [];
			}//end invokeTool()
		};

		$this->assertSame([['id' => 'test.constant']], $provider->getTools());
	}//end testAProviderWithoutAFileAnswersItsConstant()

	/**
	 * A provider with a file answers the file's descriptors, not its constant.
	 *
	 * @return void
	 */
	public function testAProviderWithAFileAnswersTheFile(): void {
		$provider = new class extends AbstractBuiltInToolProvider {
			protected const TOOLS = [['id' => 'test.constant']];
			protected const TOOLS_FILE = __DIR__ . '/../../../../lib/Mcp/BuiltIn/flow-mcp-tools.json';

			/**
			 * Not called.
			 *
			 * @param string $toolId    The tool.
			 * @param array  $arguments The arguments.
			 *
			 * @return array
			 */
			public function invokeTool(string $toolId, array $arguments): array {
				return [];
			}//end invokeTool()
		};

		$tools = $provider->getTools();
		$this->assertSame(['openregister.runFlow', 'openregister.saveFlow', 'openregister.flowRunStatus'], array_column($tools, 'id'));
		$this->assertSame($tools, $provider->getTools());
	}//end testAProviderWithAFileAnswersTheFile()

	/**
	 * The flow provider's descriptors keep their reach: instance for running and saving, user for the status poll.
	 *
	 * @return void
	 */
	public function testTheFlowToolsKeepTheirReach(): void {
		$provider = (new ReflectionClass(FlowMcpToolProvider::class))->newInstanceWithoutConstructor();

		$reach = array_column($provider->getTools(), 'reach', 'id');

		$this->assertSame(
			['openregister.runFlow' => 'instance', 'openregister.saveFlow' => 'instance', 'openregister.flowRunStatus' => 'user'],
			$reach
		);
	}//end testTheFlowToolsKeepTheirReach()

	/**
	 * The integrations provider's one tool carries the provider's TOOL_ID and its five actions.
	 *
	 * @return void
	 */
	public function testTheIntegrationsToolCarriesItsId(): void {
		$tools = (new ReflectionClass(IntegrationsToolProvider::class))->newInstanceWithoutConstructor()->getTools();

		$this->assertCount(1, $tools);
		$this->assertSame(IntegrationsToolProvider::TOOL_ID, $tools[0]['id']);
		$this->assertSame(
			['list-integrations', 'list', 'get', 'link', 'create'],
			$tools[0]['inputSchema']['properties']['action']['enum']
		);
	}//end testTheIntegrationsToolCarriesItsId()
}//end class
