<?php

/**
 * The flow service registrations of OpenRegister.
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
use OCA\OpenRegister\Search\FlowTasksProvider;
use OCA\OpenRegister\Service\Portal\PortalPartyResolver;
use OCA\OpenRegister\Service\Task\TaskInboxService;
use OCA\OpenRegister\Service\TaskService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;

/**
 * Registers the task services of the flow domain: the task inbox, the portal
 * party resolver, the task service and the flow task search provider.
 *
 * Split out of FlowWiring, which calls register() as its last step.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/flow-tasks/spec.md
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
		$context->registerService(TaskInboxService::class, new TaskInboxFactory());

		$context->registerService(
			PortalPartyResolver::class,
			function (ContainerInterface $container) {
				return new PortalPartyResolver(
					objects: $container->get(ObjectReaderInterface::class)
				);
			}
		);

		$context->registerService(TaskService::class, $this->buildTaskService(...));

		// The flow tasks the searcher would see in their inbox (flow-task-search-provider).
		$context->registerSearchProvider(FlowTasksProvider::class);
	}//end register()

	/**
	 * Build the TaskService service.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return TaskService
	 */
	private function buildTaskService(ContainerInterface $container): TaskService {
			// The write-back gate is resolved lazily and best-effort: without
			// it a PROJECTED VTODO's update is refused (fail closed), and
			// standalone VTODOs are unaffected either way.
			$gate = null;
			try {
				$gate = $container->get(\OCA\OpenRegister\Service\Task\TaskVtodoWriteBackGate::class);
			} catch (\Throwable $e) {
				$container->get('Psr\Log\LoggerInterface')->debug(
					'[Application] TaskVtodoWriteBackGate unavailable for TaskService: ' . $e->getMessage()
				);
			}

			return new TaskService(
				calDavBackend: $container->get('OCA\DAV\CalDAV\CalDavBackend'),
				userSession: $container->get('OCP\IUserSession'),
				logger: $container->get('Psr\Log\LoggerInterface'),
				urlGenerator: $container->get('OCP\IURLGenerator'),
				gate: $gate,
				userManager: $container->get('OCP\IUserManager')
			);
	}//end buildTaskService()
}//end class
