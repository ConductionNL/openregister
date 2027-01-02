<?php

/**
 * The lifecycle request state and the task services built by hand.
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
use OCA\OpenRegister\Service\Lifecycle\AutoTransitionPass;
use OCA\OpenRegister\Service\Lifecycle\AutoTransitionRunner;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Portal\PortalPartyResolver;
use OCA\OpenRegister\Service\Task\TaskServiceCollaborators;
use OCA\OpenRegister\Service\TaskService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Registers the lifecycle's shared request state (the named-transition context
 * and the automatic-transition pass) and the task services the autowirer
 * cannot build (the task inbox through FlowTaskInboxWiring, the portal party resolver,
 * the task service).
 *
 * FlowWiring::register() calls register() once.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */
final class FlowTaskWiring {

	/**
	 * Register the lifecycle request state and the hand-built task services.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
	 */
	public static function register(IRegistrationContext $context): void {
		self::registerLifecycleState(context: $context);
		self::registerTaskServices(context: $context);
	}//end register()

	/**
	 * Register the lifecycle's request state: the named-transition context and the automatic-transition pass.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function registerLifecycleState(IRegistrationContext $context): void {
		// The named-transition context MUST be shared, like every piece of
		// request state: TransitionEngine declares the action on one instance and the
		// lifecycle listeners read it on another. Unshared, every named call
		// would silently fall back to matching by from/to value.
		$context->registerService(
			LifecycleActionContext::class,
			function () {
				return new LifecycleActionContext();
			}
		);

		// The automatic-transition pass MUST be shared, and for a sharper
		// reason: it IS the request's state. The listener records
		// into it, ObjectService and TransitionEngine open and close boundaries
		// on it, and the drain reads the lineage the boundary counted. Auto-
		// wired fresh at each injection point, every one of those would hold its
		// own counter: nothing would ever reach depth zero with a record in it,
		// so no automatic transition would ever fire, silently and with no
		// error anywhere.
		$context->registerService(AutoTransitionPass::class, self::buildAutoTransitionPass(...));
	}//end registerLifecycleState()

	/**
	 * Register the task services that are built by hand.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private static function registerTaskServices(IRegistrationContext $context): void {
		// The task inbox and the portal party resolver read the object store
		// through AbstractObjectMapper, which the autowirer cannot build (it is
		// abstract) and would silently default to null: an inbox row without
		// subject context, and a portal task that can match nobody. Both are
		// wired to the MagicMapper explicitly for that reason.
		FlowTaskInboxWiring::register(context: $context);

		$context->registerService(
			PortalPartyResolver::class,
			function (ContainerInterface $container) {
				return new PortalPartyResolver(
					objects: $container->get(ObjectReaderInterface::class)
				);
			}
		);

		$context->registerService(TaskService::class, self::buildTaskService(...));
	}//end registerTaskServices()

	/**
	 * Build the AutoTransitionPass service.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return AutoTransitionPass
	 */
	private static function buildAutoTransitionPass(ContainerInterface $container): AutoTransitionPass {
			return new AutoTransitionPass(
				runner: $container->get(AutoTransitionRunner::class),
				logger: $container->get(LoggerInterface::class)
			);
	}//end buildAutoTransitionPass()

	/**
	 * Build the TaskService service.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return TaskService
	 */
	private static function buildTaskService(ContainerInterface $container): TaskService {
			$gate = self::buildWriteBackGate(container: $container);

			return new TaskService(
				calDavBackend: $container->get('OCA\DAV\CalDAV\CalDavBackend'),
				userSession: $container->get('OCP\IUserSession'),
				logger: $container->get('Psr\Log\LoggerInterface'),
				collaborators: (new TaskServiceCollaborators(urlGenerator: $container->get('OCP\IURLGenerator')))
					->withGate(gate: $gate)
					->withUserManager(userManager: $container->get('OCP\IUserManager'))
			);
	}//end buildTaskService()

	/**
	 * Resolve the VTODO write-back gate for TaskService, or null when the container cannot build it.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return \OCA\OpenRegister\Service\Task\TaskVtodoWriteBackGate|null
	 */
	private static function buildWriteBackGate(ContainerInterface $container): ?\OCA\OpenRegister\Service\Task\TaskVtodoWriteBackGate {
		// Resolved lazily and best-effort: without the gate a PROJECTED
		// VTODO's update is refused (fail closed), and standalone VTODOs are
		// unaffected either way.
		try {
			return $container->get(\OCA\OpenRegister\Service\Task\TaskVtodoWriteBackGate::class);
		} catch (\Throwable $e) {
			$container->get('Psr\Log\LoggerInterface')->debug(
				'[Application] TaskVtodoWriteBackGate unavailable for TaskService: ' . $e->getMessage()
			);
			return null;
		}
	}//end buildWriteBackGate()
}//end class
