<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Service\Flow\FlowTaskInboxWiring;
use OCA\OpenRegister\Service\Task\TaskInboxRowFlags;
use OCA\OpenRegister\Service\Task\TaskInboxService;
use OCA\OpenRegister\Service\Task\TaskInboxSubjectSources;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The wiring registers the inbox service and builds it from the container.
 */
#[CoversClass(FlowTaskInboxWiring::class)]
#[UsesClass(TaskInboxService::class)]
#[UsesClass(TaskInboxSubjectSources::class)]
#[UsesClass(TaskInboxRowFlags::class)]
class FlowTaskInboxWiringTest extends TestCase {

	public function testRegisterRegistersOnlyTheInboxService(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())
			->method('registerService')
			->with(TaskInboxService::class, $this->isInstanceOf(\Closure::class));

		FlowTaskInboxWiring::register($context);
	}

	public function testTheRegisteredFactoryBuildsTheInboxFromTheContainer(): void {
		$factory = null;
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			function (string $name, callable $callable) use (&$factory, $context): IRegistrationContext {
				$factory = $callable;
				return $context;
			}
		);
		FlowTaskInboxWiring::register($context);

		$asked     = [];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use (&$asked): object {
				$asked[] = $id;
				return $this->createMock($id);
			}
		);

		$inbox = $factory($container);

		$this->assertInstanceOf(TaskInboxService::class, $inbox);
		$this->assertContains(\OCA\OpenRegister\Db\TaskMapperInterface::class, $asked);
		$this->assertContains(\OCA\OpenRegister\Db\PortalTaskDeliveryMapper::class, $asked);
		$this->assertContains(\OCA\OpenRegister\Service\Task\TaskSubjectLocator::class, $asked);
		$this->assertContains(\OCA\OpenRegister\Db\TaskBlockerMapperInterface::class, $asked);
		$this->assertContains(\OCA\OpenRegister\Service\Task\TaskVerbList::class, $asked);
		$this->assertContains(\OCA\OpenRegister\Service\Task\TaskSubstitution::class, $asked);
	}
}
