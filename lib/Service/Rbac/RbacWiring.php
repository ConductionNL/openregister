<?php

/**
 * The RBAC service registrations of OpenRegister.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Kernel\Contracts\ReadRuleResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\SystemOperationContextInterface;
use OCA\OpenRegister\Service\Audit\ReadRuleResolver;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;

/**
 * The wiring behind RbacRegistrar.
 *
 * RbacRegistrar keeps the public entry points and delegates each of them here.
 *
 * Registers the shared grant, hierarchy and reveal services that the permission path reads;
 * the three hierarchy registrations sit in RbacHierarchyWiring, built here with new.
 *
 * Application::register() calls register() once.
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */
final class RbacWiring {

	/**
	 * Register the shared token-grant, hierarchy-grant and reveal services.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-b2b-crossrefs-2026-04-28/tasks.md
	 */
	public static function register(IRegistrationContext $context): void {
		self::registerTokenGrants(context: $context);
		$hierarchy = new RbacHierarchyWiring();
		$hierarchy->registerHierarchyDescender(context: $context);
		$hierarchy->registerHierarchyGrantExpander(context: $context);
		$hierarchy->registerObjectGrantResolver(context: $context);
		self::registerReveals(context: $context);
		self::registerReadRuleResolver(context: $context);
	}//end register()

	/**
	 * Bind the read-rule contract the read audit entry asks, to its Core resolver.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-a-read-entry-names-the-access-rule-that-let-the-reader-see-the-object
	 */
	private static function registerReadRuleResolver(IRegistrationContext $context): void {
		(new DirectServiceAliases())->alias(context: $context, alias: ReadRuleResolverInterface::class, target: ReadRuleResolver::class);
	}//end registerReadRuleResolver()

	/**
	 * Register the shared token-grant source and its narrower.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private static function registerTokenGrants(IRegistrationContext $context): void {
		// 🔴 THE TOKEN GRANT SOURCE MUST BE SHARED, and this is not a
		// performance argument. It is BOUND in the authentication path, where a
		// Consumer is resolved, and READ in the permission handler, where the
		// decision is made. An unshared registration would give those two
		// different objects: the bind would land on one and the read would find
		// an empty other, so every scoped token would silently evaluate as
		// unscoped — a widening, arriving in total silence (row Q13.20).
		$context->registerService(
			TokenGrantSource::class,
			static function () {
				return new TokenGrantSource();
			}
		);

		$context->registerService(
			TokenGrantNarrower::class,
			static function () {
				return new TokenGrantNarrower();
			}
		);
	}//end registerTokenGrants()




	/**
	 * Register the shared reveal collector and explicit-reveal grant.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private static function registerReveals(IRegistrationContext $context): void {
		// The reveal collector MUST be shared, and for the sharpest reason on
		// this list: it collects during rendering and is flushed ONCE at the
		// end of the request (ledger row 5.6, D-2). A container that built an
		// auto-wired class fresh at every injection point would give the
		// renderer one instance and the flush another, so the flush would find
		// nothing and every reveal of a BSN would go unrecorded — with no
		// error, and with an audit page that looks like a quiet day.
		$context->registerService(
			RevealCollector::class,
			static function () {
				return new RevealCollector();
			}
		);

		// Shared for the same reason: the grant ObjectsController::show makes
		// must be the one the render path reads (property-explicit-reveal).
		$context->registerService(
			ExplicitReveal::class,
			static function ($c) {
				return new ExplicitReveal(systemScope: $c->get(SystemOperationContextInterface::class));
			}
		);
	}//end registerReveals()
}//end class
