<?php

/**
 * FlowTaskInboxWiring: the task inbox service is registered and built from the container.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\PortalTaskDeliveryMapper;
use OCA\OpenRegister\Db\TaskBlockerMapperInterface;
use OCA\OpenRegister\Db\TaskMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\Flow\FlowTaskInboxWiring;
use OCA\OpenRegister\Service\Task\TaskInboxService;
use OCA\OpenRegister\Service\Task\TaskSubjectLocator;
use OCA\OpenRegister\Service\Task\TaskSubstitution;
use OCA\OpenRegister\Service\Task\TaskVerbList;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for FlowTaskInboxWiring.
 */
class FlowTaskInboxWiringTest extends TestCase {

	/**
	 * The registered factory builds a TaskInboxService from the services the container holds.
	 *
	 * @return void
	 */
	public function testTheRegisteredFactoryBuildsTheTaskInboxService(): void {
		$registered = [];
		$context    = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())->method('registerService')->willReturnCallback(
			static function (string $name, callable $factory) use (&$registered): void {
				$registered[$name] = $factory;
			}
		);

		FlowTaskInboxWiring::register(context: $context);
		$this->assertSame(expected: [TaskInboxService::class], actual: array_keys($registered));

		$services  = [
			TaskMapperInterface::class        => $this->createMock(TaskMapperInterface::class),
			'Psr\Log\LoggerInterface'         => $this->createMock(LoggerInterface::class),
			ObjectReaderInterface::class      => $this->createMock(ObjectReaderInterface::class),
			PortalTaskDeliveryMapper::class   => $this->createMock(PortalTaskDeliveryMapper::class),
			TaskSubjectLocator::class         => $this->createMock(TaskSubjectLocator::class),
			TaskBlockerMapperInterface::class => $this->createMock(TaskBlockerMapperInterface::class),
			TaskVerbList::class               => $this->createMock(TaskVerbList::class),
			TaskSubstitution::class           => $this->createMock(TaskSubstitution::class),
		];
		$asked     = [];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($services, &$asked): object {
				$asked[] = $id;
				return $services[$id];
			}
		);

		$built = ($registered[TaskInboxService::class])($container);
		$this->assertInstanceOf(expected: TaskInboxService::class, actual: $built);
		sort($asked);
		$expected = array_keys($services);
		sort($expected);
		$this->assertSame(expected: $expected, actual: $asked);
	}//end testTheRegisteredFactoryBuildsTheTaskInboxService()

}//end class
