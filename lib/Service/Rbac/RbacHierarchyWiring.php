<?php

/**
 * The object-hierarchy grant registrations of OpenRegister.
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

use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * The shared object-hierarchy descent, the hierarchy-grant expander and the
 * object-grant resolver that reads it.
 *
 * RbacWiring::register() builds it with new and calls each register method once, in this order.
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */
final class RbacHierarchyWiring {

	/**
	 * Register the shared object-hierarchy descent.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	public function registerHierarchyDescender(IRegistrationContext $context): void {
		// The object-hierarchy descent MUST be shared, for the reason the three
		// registrations below it give and one that is sharper here: both of
		// these memoise FOR THE LIFETIME OF ONE REQUEST, and a container that
		// builds an auto-wired class fresh at every injection point would turn
		// a per-request memo into a per-injection one. That is not merely slow.
		// `HierarchyDescender` reads every schema and every register to find
		// the declarations, so an unshared instance pays that on each of the
		// several paths that consult a grant, on every request that holds one.
		//
		// Registered EXPLICITLY rather than left to autowiring for a second
		// reason: `ObjectGrantResolver` takes the expander as a NULLABLE
		// argument, so a wiring failure there would not raise, it would simply
		// stop inheriting grants and say nothing. A named registration is what
		// makes that failure loud (ledger row Q13.23).
		$context->registerService(
			HierarchyDescender::class,
			static function ($c) {
				return new HierarchyDescender(
					db: $c->get(\OCP\IDBConnection::class),
					schemaMapper: $c->get(\OCA\OpenRegister\Db\SchemaMapperInterface::class),
					registerMapper: $c->get(\OCA\OpenRegister\Db\RegisterMapperInterface::class),
					logger: $c->get(\Psr\Log\LoggerInterface::class),
				);
			}
		);
	}//end registerHierarchyDescender()
	/**
	 * Register the shared hierarchy-grant expander.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	public function registerHierarchyGrantExpander(IRegistrationContext $context): void {
		$context->registerService(
			HierarchyGrantExpander::class,
			static function ($c) {
				return new HierarchyGrantExpander(
					descender: $c->get(HierarchyDescender::class),
					logger: $c->get(\Psr\Log\LoggerInterface::class),
				);
			}
		);
	}//end registerHierarchyGrantExpander()
	/**
	 * Register the object-grant resolver with the hierarchy expander.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md
	 */
	public function registerObjectGrantResolver(IRegistrationContext $context): void {
		$context->registerService(
			ObjectGrantResolver::class,
			static function ($c) {
				return new ObjectGrantResolver(
					logger: $c->get(\Psr\Log\LoggerInterface::class),
					container: $c,
					hierarchy: $c->get(HierarchyGrantExpander::class),
				);
			}
		);
	}//end registerObjectGrantResolver()
}//end class
