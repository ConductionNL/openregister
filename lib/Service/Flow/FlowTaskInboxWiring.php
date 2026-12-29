<?php

/**
 * The task inbox service, built by hand.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\Task\TaskInboxRowFlags;
use OCA\OpenRegister\Service\Task\TaskInboxService;
use OCA\OpenRegister\Service\Task\TaskInboxSubjectSources;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Registers the task inbox service with its subject sources and row flags.
 *
 * The inbox reads the object store through AbstractObjectMapper, which the
 * autowirer cannot build, so it is built here by hand.
 *
 * FlowTaskWiring::register() calls register() once.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */
final class FlowTaskInboxWiring {

	/**
	 * Register the task inbox service.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public static function register(IRegistrationContext $context): void {
		$context->registerService(TaskInboxService::class, self::buildTaskInboxService(...));
	}//end register()

	/**
	 * Build the TaskInboxService service.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return TaskInboxService
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
	 *       (the blocker mapper answers the derived `blocked` flag of each row)
	 */
	private static function buildTaskInboxService(ContainerInterface $container): TaskInboxService {
			return new TaskInboxService(
				tasks: $container->get(\OCA\OpenRegister\Db\TaskMapperInterface::class),
				logger: $container->get('Psr\Log\LoggerInterface'),
				subjects: self::buildTaskInboxSubjects(container: $container),
				flags: self::buildTaskInboxRowFlags(container: $container)
			);
	}//end buildTaskInboxService()

	/**
	 * Build where the inbox reads a row's subject context and delivery state from.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return TaskInboxSubjectSources
	 */
	private static function buildTaskInboxSubjects(ContainerInterface $container): TaskInboxSubjectSources {
			return new TaskInboxSubjectSources(
				objects: $container->get(ObjectReaderInterface::class),
				deliveries: $container->get(\OCA\OpenRegister\Db\PortalTaskDeliveryMapper::class),
				// Reads a located task's subject from its own table instead
				// of searching every magic table for it.
				locator: $container->get(\OCA\OpenRegister\Service\Task\TaskSubjectLocator::class)
			);
	}//end buildTaskInboxSubjects()

	/**
	 * Build what answers the derived flags of an inbox row.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return TaskInboxRowFlags
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
	 *       (the blocker mapper answers the derived `blocked` flag of each row)
	 */
	private static function buildTaskInboxRowFlags(ContainerInterface $container): TaskInboxRowFlags {
			return new TaskInboxRowFlags(
				// Answers which blockers are still open, for the derived
				// `blocked` flag (a-task-may-wait-on-another-task 2.1).
				// Without it every row read blocked: false.
				blockers: $container->get(\OCA\OpenRegister\Db\TaskBlockerMapperInterface::class),
				// The per-row `can` list (record-tasks-tab D-4), asked of the
				// same authorization service every verb's endpoint asks.
				verbs: $container->get(\OCA\OpenRegister\Service\Task\TaskVerbList::class),
				// Marks rows whose user assignee is away (assigneeAbsent,
				// absentUntil), tasks-delegation-and-substitution task 3.4.
				substitution: $container->get(\OCA\OpenRegister\Service\Task\TaskSubstitution::class)
			);
	}//end buildTaskInboxRowFlags()
}//end class
