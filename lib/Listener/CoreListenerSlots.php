<?php

/**
 * CoreListenerSlots: the event listener lines of each Core listener slot.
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

use InvalidArgumentException;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Event\ObjectLeavingEvent;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Event\PersonLinkUpdatedEvent;
use OCA\OpenRegister\Event\PersonLinkedEvent;
use OCA\OpenRegister\Event\PersonUnlinkedEvent;
use OCA\OpenRegister\Event\RegisterDeletedEvent;
use OCA\OpenRegister\Event\RegisterUpdatedEvent;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaDeletedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCP\Authentication\Events\TokenInvalidatedEvent;
use OCP\Share\Events\BeforeShareCreatedEvent;
use OCP\User\Events\PostLoginEvent;
use OCP\User\Events\UserLoggedInEvent;

/**
 * The Core area's slot table: which (event, listener) lines each slot registers, in their order.
 *
 * Only CoreListenerRegistrar reads it. The registrar is the entry the other
 * components call at each slot's position; the table stays inside Core, so a
 * new Core listener changes no file another component depends on.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The table names every Core listener
 *   and every event it subscribes to; that coupling is what it is for.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class CoreListenerSlots {

	/**
	 * Slot => the (event, listener) lines it registers, in their order.
	 *
	 * @var array<string, list<array{0: class-string, 1: class-string}>>
	 */
	private const SLOTS = [
		// Access derived from what an identity provider asserted, once per sign-in.
		'identityClaims' => [[UserLoggedInEvent::class, IdentityClaimsLoginListener::class]],
		// A revoked personal token takes its grant with it (scoped-api-tokens 1.1c).
		'personalTokenGrantRevoked' => [[TokenInvalidatedEvent::class, PersonalTokenGrantRevokedListener::class]],
		// A service account signs in with its tokens only: any other sign-in is cancelled (REQ-SAT-004).
		// PostLoginEvent is the one event every sign-in path dispatches, with whether a token was used.
		'serviceAccountLogin' => [[PostLoginEvent::class, ServiceAccountLoginListener::class]],
		// A share made from the platform's own sharing surface on an object's folder passes the schema's
		// opt-in and the permission mapping; a share of an OpenRegister folder by another user never carries re-share.
		'platformShareRouting' => [
			[BeforeShareCreatedEvent::class, PlatformShareRoutingListener::class],
			[BeforeShareCreatedEvent::class, ObjectFolderReshareGuard::class],
		],
		// A grant to a slot follows whoever holds the role, so the change of occupant, not the grant,
		// is what goes on the trail (REQ-GSR-001).
		'slotOccupants' => [
			[PersonLinkedEvent::class, SlotOccupantAuditListener::class],
			[PersonLinkUpdatedEvent::class, SlotOccupantAuditListener::class],
			[PersonUnlinkedEvent::class, SlotOccupantAuditListener::class],
		],
		// The generated identifier: issued on create, frozen on update.
		'generatedIdentifier' => [
			[ObjectCreatingEvent::class, GeneratedIdentifierListener::class],
			[ObjectUpdatingEvent::class, GeneratedIdentifierListener::class],
		],
		// The survivorship annotation: a declared golden record and its provenance, before persistence.
		'survivorship' => [
			[ObjectCreatingEvent::class, SurvivorshipRecomputeListener::class],
			[ObjectUpdatingEvent::class, SurvivorshipRecomputeListener::class],
		],
		// Code-list lifecycle: validity window, leaf-only and exclusive groups, refused at write time.
		'codedValueValidation' => [
			[ObjectCreatingEvent::class, CodedValueValidationListener::class],
			[ObjectUpdatingEvent::class, CodedValueValidationListener::class],
		],
		// A code-list value the product defines, or one objects still hold, refuses its delete.
		'conceptDeleteGuard' => [[ObjectDeletingEvent::class, ConceptDeleteGuardListener::class]],
		// An object in a state that forbids it refuses its delete.
		'objectStateDeleteGuard' => [[ObjectDeletingEvent::class, ObjectStateDeleteGuardListener::class]],
		// An object in a lifecycle state that declares `refusesDelete: true` refuses its delete.
		'stateDeleteGuard' => [[ObjectDeletingEvent::class, StateDeleteGuardListener::class]],
		// A move takes the row away without a delete: a state that refuses delete refuses it there as well.
		'stateLeavingGuard' => [[ObjectLeavingEvent::class, StateDeleteGuardListener::class]],
		// A move takes the row away without a delete: a code-list value others hold is refused there as well.
		'conceptLeavingGuard' => [[ObjectLeavingEvent::class, ConceptDeleteGuardListener::class]],
		// Named uniqueness constraints: a `refuse` constraint stops the write, a `report` one records the breach.
		// The listener's interface is bound in uniqueConstraints(), so only Core names the listener class.
		'uniqueConstraints' => [
			[ObjectCreatingEvent::class, UniqueConstraintListener::class],
			[ObjectUpdatingEvent::class, UniqueConstraintListener::class],
		],
		// A register's share into Files follows its filesShare switch at once, not only at the daily reconcile.
		'registerFilesShare' => [[RegisterUpdatedEvent::class, RegisterFilesShareListener::class]],
		// A schema's identity values do not change once an object exists.
		'identityGuard' => [[ObjectUpdatingEvent::class, IdentityGuardListener::class]],
		// The cached menu of grantable rights is dropped on any schema write.
		'grantableRights' => [
			[SchemaCreatedEvent::class, GrantableRightsInvalidationListener::class],
			[SchemaUpdatedEvent::class, GrantableRightsInvalidationListener::class],
			[SchemaDeletedEvent::class, GrantableRightsInvalidationListener::class],
		],
		// Facet freshness on every object write (openregister#3560).
		'facetCache' => [
			[ObjectCreatedEvent::class, FacetCacheInvalidationListener::class],
			[ObjectUpdatedEvent::class, FacetCacheInvalidationListener::class],
			[ObjectDeletedEvent::class, FacetCacheInvalidationListener::class],
			[ObjectTransitionedEvent::class, FacetCacheInvalidationListener::class],
		],
		// Keep the unified search index current on every object write (unified-search-index-table 1.2).
		'searchIndex' => [
			[ObjectCreatedEvent::class, SearchIndexListener::class],
			[ObjectUpdatedEvent::class, SearchIndexListener::class],
			[ObjectDeletedEvent::class, SearchIndexListener::class],
		],
		// A transition becomes an interval a history filter can join.
		'stateHistory' => [[ObjectTransitionedEvent::class, StateHistoryProjectionListener::class]],
		// The notes and tasks of a deleted object are cleaned up.
		'objectCleanup' => [[ObjectDeletedEvent::class, ObjectCleanupListener::class]],
	];

	/**
	 * The lines of a declared slot.
	 *
	 * @param string $slot A key of {@see self::SLOTS}.
	 *
	 * @return list<array{0: class-string, 1: class-string}>
	 *
	 * @throws InvalidArgumentException When the slot is not declared.
	 *
	 * @spec exclude Container wiring; each listener carries its own spec.
	 */
	public function linesOf(string $slot): array {
		if (isset(self::SLOTS[$slot]) === false) {
			throw new InvalidArgumentException('Unknown Core listener slot "' . $slot . '"');
		}

		return self::SLOTS[$slot];
	}//end linesOf()
}//end class
