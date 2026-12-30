<?php

/**
 * Small MCP branches no other test reaches: a discovery run ignores another
 * app's providers when it checks collisions, an untyped or union-typed tool
 * parameter passes its value through uncast, and the two service bundles hand
 * back exactly the services they were built with.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Mcp\Db\ConversationMapper;
use OCA\OpenRegister\Mcp\IMcpToolProvider;
use OCA\OpenRegister\Mcp\Listener\ContextChatSubmissionServices;
use OCA\OpenRegister\Mcp\McpDiscoveryRun;
use OCA\OpenRegister\Mcp\Service\Chat\ConversationStores;
use OCA\OpenRegister\Mcp\Tool\ToolArgumentCoercer;
use OCA\OpenRegister\Notifications\Db\MessageMapperInterface;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * McpSmallBranchesCoverageTest.
 */
final class McpSmallBranchesCoverageTest extends TestCase {

	/**
	 * A tool method with an untyped and a union-typed parameter.
	 *
	 * @param mixed      $anything Untyped.
	 * @param int|string $either   A union.
	 *
	 * @return void
	 */
	public function looseTarget($anything, int|string $either): void {
	}//end looseTarget()

	private function provider(string $appId, array $toolIds): IMcpToolProvider {
		$provider = $this->createMock(IMcpToolProvider::class);
		$provider->method('getAppId')->willReturn($appId);
		$provider->method('getTools')->willReturn(array_map(static fn (string $id): array => ['id' => $id], $toolIds));

		return $provider;
	}

	public function testAnotherAppsToolIdsDoNotSuppressADescriptor(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');
		$run = new McpDiscoveryRun($this->createMock(ContainerInterface::class), $logger);
		$run->add($this->provider('otherapp', ['search']));
		$run->add($this->provider('myapp', ['list']));

		$kept = $run->withoutCollidingDescriptors('myapp', [['id' => 'search'], ['id' => 'list']]);

		// `search` belongs to another app and survives; `list` is myapp's own hand-written id.
		$this->assertSame([['id' => 'search']], $kept);
	}

	public function testUntypedAndUnionParametersPassTheirValueThroughUncast(): void {
		$arguments = (new ToolArgumentCoercer())->argumentsFor(
			method: new ReflectionMethod($this, 'looseTarget'),
			arguments: ['anything' => '5', 'either' => '7']
		);

		$this->assertSame(['5', '7'], $arguments);
	}

	public function testTheConversationStoresCarryTheirMappers(): void {
		$conversations = $this->createMock(ConversationMapper::class);
		$messages = $this->createMock(MessageMapperInterface::class);

		$stores = new ConversationStores($conversations, $messages);

		$this->assertSame($conversations, $stores->conversationMapper);
		$this->assertSame($messages, $stores->messageMapper);
	}

	public function testTheSubmissionServicesCarryTheirServicesAndRunInlineByDefault(): void {
		$container = $this->createMock(ContainerInterface::class);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$users = $this->createMock(IUserManager::class);
		$logger = $this->createMock(LoggerInterface::class);

		$services = new ContextChatSubmissionServices(new \OCA\OpenRegister\Mcp\Listener\ContextChatTargets($container, $users), $schemas, $logger);

		$this->assertSame($container, $services->targets->container);
		$this->assertSame($schemas, $services->schemaMapper);
		$this->assertSame($users, $services->targets->userManager);
		$this->assertSame($logger, $services->logger);
		$this->assertNull($services->deferral);
	}
}
