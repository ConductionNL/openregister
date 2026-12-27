<?php

/**
 * FlowTaskWiringTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Search\FlowTasksProvider;
use OCA\OpenRegister\Service\Flow\FlowTaskWiring;
use OCA\OpenRegister\Service\Flow\TaskInboxFactory;
use OCA\OpenRegister\Service\Portal\PortalPartyResolver;
use OCA\OpenRegister\Service\Task\TaskInboxService;
use OCA\OpenRegister\Service\TaskService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The task services of the flow domain are registered, each with an explicit factory.
 *
 * @spec openspec/specs/flow-tasks/spec.md
 */
final class FlowTaskWiringTest extends TestCase {

	/** @var array<string, callable> */
	private array $factories = [];

	/** @var list<string> */
	private array $providers = [];

	private function register(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(function (string $name, callable $factory): void {
			$this->factories[$name] = $factory;
		});
		$context->method('registerSearchProvider')->willReturnCallback(function (string $class): void {
			$this->providers[] = $class;
		});
		(new FlowTaskWiring())->register(context: $context);
	}

	public function testTheInboxThePartyResolverTheTaskServiceAndTheSearchProviderAreRegistered(): void {
		$this->register();
		$this->assertSame([TaskInboxService::class, PortalPartyResolver::class, TaskService::class], array_keys($this->factories));
		$this->assertSame([FlowTasksProvider::class], $this->providers);
		$this->assertInstanceOf(TaskInboxFactory::class, $this->factories[TaskInboxService::class]);
	}

	public function testThePartyResolverReadsTheObjectStoreThroughTheReaderPort(): void {
		$this->register();
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(ObjectReaderInterface::class)
			->willReturn($this->createMock(ObjectReaderInterface::class));
		$this->assertInstanceOf(PortalPartyResolver::class, ($this->factories[PortalPartyResolver::class])($container));
	}
}
