<?php

/**
 * CoreListenerRegistrar: the event listeners of the Core area, one slot per position.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDeclarationChecksInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\UniqueConstraintListenerInterface;
use OCA\OpenRegister\Kernel\Compat\DirectServiceAliases;
use OCA\OpenRegister\Reference\ObjectTeamResourceProvider;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use InvalidArgumentException;

/**
 * Subscribes the Core area's listeners, one public slot per position.
 *
 * Listeners on one event run in the order they were registered, and that
 * order is pinned (ListenerRegistrationOrderGoldenTest). So Core does not
 * register its listeners in a block of its own: each slot holds the lines of
 * one position, and the registrar that owns the ordered list calls the slot
 * exactly where those lines stood. The sequence is unchanged; only the file
 * that names the Core listeners is Core's own. The lines of each slot are
 * in CoreListenerSlots, which only this registrar reads.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A registrar names every listener
 *   and every event it subscribes to; that coupling is what it is for.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class CoreListenerRegistrar {

	/**
	 * The interfaces callers outside the component type against, bound to their Core class.
	 *
	 * @var array<class-string, class-string>
	 */
	public const BINDINGS = [
		UniqueConstraintListenerInterface::class => UniqueConstraintListener::class,
	];

	/**
	 * Register the lines of one slot, in their order.
	 *
	 * @param IRegistrationContext $context The registration context.
	 * @param string               $slot    A key of {@see CoreListenerSlots}.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the slot is not declared.
	 *
	 * @spec exclude Container wiring; each listener carries its own spec.
	 */
	public static function slot(IRegistrationContext $context, string $slot): void {
		foreach ((new CoreListenerSlots())->linesOf(slot: $slot) as [$event, $listener]) {
			$context->registerEventListener($event, $listener);
		}
	}//end slot()

	/**
	 * Named uniqueness constraints: bind the listener's interface, then register the slot's lines.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listener carries its own spec.
	 */
	public static function uniqueConstraints(IRegistrationContext $context): void {
		(new DirectServiceAliases())->aliasAll(context: $context, bindings: self::BINDINGS);
		self::slot(context: $context, slot: 'uniqueConstraints');
	}//end uniqueConstraints()

	/**
	 * The facet cache follows a draft event the caller names.
	 *
	 * The draft events are chosen in ListenerRegistrar::registerDraftListeners(),
	 * the one place a listener may be registered on one; this slot only holds
	 * Core's line of that list.
	 *
	 * @param IRegistrationContext $context    The registration context.
	 * @param string               $draftEvent The draft event class.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listener carries its own spec.
	 */
	public static function draftFacetCache(IRegistrationContext $context, string $draftEvent): void {
		$context->registerEventListener($draftEvent, FacetCacheInvalidationListener::class);
	}//end draftFacetCache()

	/**
	 * What hangs on a draft goes with it: its notes, tasks and links, on the draft event the caller names.
	 *
	 * @param IRegistrationContext $context    The registration context.
	 * @param string               $draftEvent The draft event class.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listener carries its own spec.
	 */
	public static function draftCleanup(IRegistrationContext $context, string $draftEvent): void {
		$context->registerEventListener($draftEvent, ObjectCleanupListener::class);
	}//end draftCleanup()

	/**
	 * Objects of schemas declaring x-openregister-team-resources appear on their owning team's page;
	 * the declaration's check runs inside the schema save, in its slot of SchemaDeclarationOrder.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the provider and the listener carry their own spec.
	 */
	public static function teamResources(IRegistrationContext $context): void {
		$context->registerTeamResourceProvider(ObjectTeamResourceProvider::class);
		$context->registerEventListener(SchemaDeclarationChecksInterface::class, TeamResourcesDeclarationCheckListener::class);
	}//end teamResources()

	/**
	 * The semantic provider list the integrations capability advertises follows schemas, registers and apps.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec exclude Container wiring; the listener carries its own spec.
	 */
	public static function semanticProviders(IRegistrationContext $context): void {
		foreach (SemanticProviderCacheListener::EVENTS as $providerEvent) {
			$context->registerEventListener($providerEvent, SemanticProviderCacheListener::class);
		}
	}//end semanticProviders()
}//end class
