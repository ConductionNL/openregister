<?php

/**
 * FlowWiring builds the lifecycle request state and the hand-built task services.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowWiring;
use OCA\OpenRegister\Service\Lifecycle\AutoTransitionPass;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Portal\PortalPartyResolver;
use OCA\OpenRegister\Db\TaskBlockerMapperInterface;
use OCA\OpenRegister\Service\Task\TaskInboxRowFlags;
use OCA\OpenRegister\Service\Task\TaskInboxService;
use OCA\OpenRegister\Service\Task\TaskSubstitution;
use OCA\OpenRegister\Service\Task\TaskVtodoWriteBackGate;
use OCA\OpenRegister\Service\TaskService;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCP\AppFramework\IAppContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowWiring::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunWiring::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowTaskWiring::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowTaskInboxWiring::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\AutoTransitionPass::class)]
#[UsesClass(\OCA\OpenRegister\Service\Portal\PortalPartyResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\TaskService::class)]
#[UsesClass(\OCA\OpenRegister\Service\TaskVtodoDocument::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskInboxService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskListDirectory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskTargetResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\VtodoCalendarLocator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskInboxRowFlags::class)]
#[UsesClass(\OCA\OpenRegister\Service\Task\TaskInboxSubjectSources::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
final class FlowWiringTaskServicesTest extends TestCase {

	/**
	 * Each lifecycle and task factory builds an instance of the name it is registered under.
	 *
	 * The container hands each factory a test double for every service it asks
	 * for; a final class it cannot double is handed over unconstructed.
	 *
	 * @return void
	 */
	public function testEachFactoryBuildsItsService(): void {
		$context = new RecordingRegistrationContext();
		FlowWiring::register(context: $context);

		$doubles   = [];
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use (&$doubles) {
				if (isset($doubles[$id]) === true) {
					return $doubles[$id];
				}

				$class = new ReflectionClass(objectOrClass: $id);
				if ($class->isFinal() === true) {
					$doubles[$id] = $class->newInstanceWithoutConstructor();
				} else {
					$doubles[$id] = $this->createMock($id);
				}

				return $doubles[$id];
			}
		);

		$names = [LifecycleActionContext::class, AutoTransitionPass::class, TaskInboxService::class, PortalPartyResolver::class, TaskService::class];
		foreach ($names as $name) {
			$this->assertInstanceOf($name, $context->factories[$name]($container), $name);
		}
	}//end testEachFactoryBuildsItsService()

	/**
	 * The task inbox is built with the substitution service, so inbox rows
	 * carry assigneeAbsent and absentUntil.
	 *
	 * @return void
	 */
	public function testTheTaskInboxIsBuiltWithTheSubstitutionService(): void {
		$context = new RecordingRegistrationContext();
		FlowWiring::register(context: $context);

		$asked     = [];
		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use (&$asked) {
				$asked[] = $id;
				$class   = new ReflectionClass(objectOrClass: $id);
				if ($class->isFinal() === true) {
					return $class->newInstanceWithoutConstructor();
				}

				return $this->createMock($id);
			}
		);

		$inbox = $context->factories[TaskInboxService::class]($container);

		$this->assertContains(TaskSubstitution::class, $asked);
		$flags    = (new \ReflectionProperty(TaskInboxService::class, 'flags'))->getValue($inbox);
		$this->assertInstanceOf(TaskInboxRowFlags::class, $flags);
		$this->assertInstanceOf(TaskSubstitution::class, $flags->substitution);
	}//end testTheTaskInboxIsBuiltWithTheSubstitutionService()

	/**
	 * The task inbox is built with the blocker mapper, so a row whose blocker
	 * is still open reads blocked: true. Without it the flag was always false.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
	 */
	public function testTheTaskInboxIsBuiltWithTheBlockerMapper(): void {
		$context = new RecordingRegistrationContext();
		FlowWiring::register(context: $context);

		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(
			function (string $id) {
				$class = new ReflectionClass(objectOrClass: $id);
				if ($class->isFinal() === true) {
					return $class->newInstanceWithoutConstructor();
				}

				return $this->createMock($id);
			}
		);

		$inbox    = $context->factories[TaskInboxService::class]($container);
		$flags    = (new \ReflectionProperty(TaskInboxService::class, 'flags'))->getValue($inbox);
		$this->assertInstanceOf(TaskInboxRowFlags::class, $flags);
		$this->assertInstanceOf(TaskBlockerMapperInterface::class, $flags->blockers);
	}//end testTheTaskInboxIsBuiltWithTheBlockerMapper()

	/**
	 * TaskService is still built when the container cannot build its write-back
	 * gate; it then refuses updates of projected VTODOs.
	 *
	 * @return void
	 */
	public function testTaskServiceIsBuiltWithoutTheWriteBackGate(): void {
		$context = new RecordingRegistrationContext();
		FlowWiring::register(context: $context);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug');

		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($logger) {
				if ($id === TaskVtodoWriteBackGate::class) {
					throw new RuntimeException(message: 'not buildable');
				}

				if ($id === 'Psr\Log\LoggerInterface') {
					return $logger;
				}

				return $this->createMock($id);
			}
		);

		$this->assertInstanceOf(
			TaskService::class,
			$context->factories[TaskService::class]($container)
		);
	}//end testTaskServiceIsBuiltWithoutTheWriteBackGate()
}//end class
