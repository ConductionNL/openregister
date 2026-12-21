<?php

/**
 * The lifecycle's request state and field rules source of OpenRegister.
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

use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;
use OCA\OpenRegister\Kernel\Contracts\Core\FieldRulesSourceInterface;
use OCA\OpenRegister\Service\Lifecycle\AutoTransitionPass;
use OCA\OpenRegister\Service\Lifecycle\AutoTransitionRunner;
use OCA\OpenRegister\Service\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRuleResolver;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The lifecycle half of FlowWiring.
 *
 * Answers property-level access's field rules port with the lifecycle state
 * resolver, and registers the lifecycle's request state (the named-transition
 * context and the automatic-transition pass) as shared instances.
 *
 * FlowWiring::register() builds it and calls register() once.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
final class FlowLifecycleWiring {

	/**
	 * Register the lifecycle's request state.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public function register(IRegistrationContext $context): void {
		$this->registerLifecycleState(context: $context);
	}//end register()

	/**
	 * Answer property-level access's field rules port with the lifecycle state resolver.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function registerFieldRulesSource(IRegistrationContext $context): void {
		(new DirectServiceAliases())->alias(context: $context, alias: FieldRulesSourceInterface::class, target: StateFieldRuleResolver::class);
	}//end registerFieldRulesSource()

	/**
	 * Register the lifecycle's request state: the named-transition context and the automatic-transition pass.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	private function registerLifecycleState(IRegistrationContext $context): void {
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
}//end class
