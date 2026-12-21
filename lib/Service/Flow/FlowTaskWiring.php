<?php

/**
 * The hand-built task services of OpenRegister.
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
use OCA\OpenRegister\Service\Portal\PortalPartyResolver;
use OCA\OpenRegister\Service\Task\TaskInboxService;
use OCA\OpenRegister\Service\TaskService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * The task half of FlowWiring.
 *
 * Registers the task inbox (built by FlowTaskInboxWiring), the portal party
 * resolver and the task service, which read the object store through a mapper
 * the autowirer cannot build.
 *
 * FlowWiring::register() builds it and calls register() once.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
 */
final class FlowTaskWiring {

	/**
	 * Register the task services that are built by hand.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public function register(IRegistrationContext $context): void {
		// The task inbox and the portal party resolver read the object store
		// through AbstractObjectMapper, which the autowirer cannot build (it is
		// abstract) and would silently default to null: an inbox row without
		// subject context, and a portal task that can match nobody. Both are
		// wired to the MagicMapper explicitly for that reason.
		$context->registerService(TaskInboxService::class, (new FlowTaskInboxWiring())->build(...));

		$context->registerService(
			PortalPartyResolver::class,
			function (ContainerInterface $container) {
				return new PortalPartyResolver(
					objects: $container->get(ObjectReaderInterface::class)
				);
			}
		);

		$context->registerService(TaskService::class, self::buildTaskService(...));
	}//end register()

	/**
	 * Build the TaskService service.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return TaskService
	 */
	private static function buildTaskService(ContainerInterface $container): TaskService {
		return new TaskService(
			calDavBackend: $container->get('OCA\DAV\CalDAV\CalDavBackend'),
			userSession: $container->get('OCP\IUserSession'),
			logger: $container->get('Psr\Log\LoggerInterface'),
			urlGenerator: $container->get('OCP\IURLGenerator'),
			gate: self::resolveWriteBackGate(container: $container),
			userManager: $container->get('OCP\IUserManager')
		);
	}//end buildTaskService()

	/**
	 * Resolve the VTODO write-back gate of the TaskService, best-effort.
	 *
	 * Without it a PROJECTED VTODO's update is refused (fail closed), and
	 * standalone VTODOs are unaffected either way.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return \OCA\OpenRegister\Service\Task\TaskVtodoWriteBackGate|null The gate, or null when it cannot be built.
	 */
	private static function resolveWriteBackGate(ContainerInterface $container): ?\OCA\OpenRegister\Service\Task\TaskVtodoWriteBackGate {
		try {
			return $container->get(\OCA\OpenRegister\Service\Task\TaskVtodoWriteBackGate::class);
		} catch (\Throwable $e) {
			$container->get('Psr\Log\LoggerInterface')->debug(
				'[Application] TaskVtodoWriteBackGate unavailable for TaskService: ' . $e->getMessage()
			);
			return null;
		}
	}//end resolveWriteBackGate()
}//end class
