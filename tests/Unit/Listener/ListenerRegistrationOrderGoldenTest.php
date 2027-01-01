<?php

/**
 * The listener registrar registers the same listeners, on the same events, in the same order.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\ListenerRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * Pins the exact registration sequence.
 *
 * Listener order on one event is behaviour: a preflight registered first refuses
 * before any other listener works, a withdrawal runs before a delivery. The
 * fingerprint below was taken from the registrar before its methods were split,
 * so any reordering, addition or removal shows up here as a changed sequence.
 */
class ListenerRegistrationOrderGoldenTest extends TestCase {

	/**
	 * The number of event listener registrations.
	 */
	private const LISTENER_COUNT = 307;

	/**
	 * The sha256 of every registration call, one `method|arg|arg...` line each, in order.
	 *
	 * Last changed when Search started contributing the widget declaration check: one
	 * SearchDeclarationChecksListener registration appended to the SchemaDeclarationChecksEvent
	 * listeners; every other registration is unchanged and in the same order. Then two
	 * TaskAbsenceListener registrations (OutOfOfficeStartedEvent, OutOfOfficeEndedEvent). The platform
	 * share provider then appended one PlatformShareRoutingListener registration on
	 * BeforeShareCreatedEvent in AccessListenerRegistrar. Then the ServiceAccountLoginListener
	 * (PostLoginEvent) was added (count 258 -> 259). The new-notes notification then added
	 * one AnnotationNotificationListener registration on ObjectNoteAddedEvent (count 259 -> 260).
	 * Then SlotOccupantAuditListener took the three person-link events in the Access slot
	 * (grants-that-follow-a-slot-a-relation-or-a-reason, count 260 -> 263).
	 * Then the Collaboration team resource provider registration (CoreListenerRegistrar::teamResources)
	 * (count 263 -> 264). The deadline warning then appended one TaskDueSoonListener
	 * registration on FlowTimerFiredEvent, after CaseItemTimerListener (264 -> 265).
	 * Then the cross-app semantic reference listeners (8 registrations, count 265 -> 273).
	 * Then three FlowCalendarIndexListener registrations after FlowTriggerListener on the object
	 * created, updated and deleted events (273 -> 276).
	 * The write validator then listens on ObjectCreatingEvent and ObjectUpdatingEvent (count 276 -> 278).
	 * Then ObjectFolderReshareGuard on BeforeShareCreatedEvent, right after
	 * PlatformShareRoutingListener in the same slot (count 278 -> 279).
	 * Then the ChangeGateListener took the decided approval sequences too,
	 * on TaskSequenceCompletedEvent after the ApprovalChainAdvanceListener and on the new
	 * TaskSequenceRejectedEvent (279 -> 281).
	 * Then one PersonalTokenGrantRevokedListener registration on TokenInvalidatedEvent in
	 * AccessListenerRegistrar (scoped-api-tokens, 281 -> 282).
	 * Then two JourneyValidationListener registrations (ObjectCreatingEvent, ObjectUpdatingEvent)
	 * (count 282 -> 284).
	 * Then EntityEditAuditListener also took the three organisation events
	 * (history-schema-and-settings-edits-audited), after the register events (count 284 -> 287).
	 * Then TalkAppScriptListener in FlowsListenerRegistrar (files-leaf-save-to-object, 287 -> 288).
	 * Then SearchIndexListener on ObjectCreated/Updated/DeletedEvent (unified-search-index-table, 282 -> 285 counted here).
	 * Then StateDeleteGuardListener on ObjectDeletingEvent, after ObjectStateDeleteGuardListener, and on
	 * ObjectLeavingEvent after the concept leaving guard (lifecycle-state-refuses-delete, 285 -> 287).
 * Then LifecycleMoveAnnounceListener on ObjectUpdatedEvent, after LifecycleActionRecordListener
 * (a-plain-lifecycle-move-fires-the-transitioned-event, 287 -> 288).
	 * Then FolderAccessDeniedAuditListener on FolderAccessDeniedEvent, after the entity edit audit
	 * listeners (functional-areas-depend-in-one-direction 3.2: Core announces, Compliance audits; 288 -> 289).
	 * Then RegisterFlowWriteThroughInterface on ObjectCreatedEvent and ObjectUpdatedEvent, after
	 * FlowCalendarIndexListener (#2905: a flow authored in the flows register reaches the flow table; 290 -> 292).
	 * Then RegisterFilesShareListener on RegisterUpdatedEvent (#4473: the register edit switch shares into
	 * Files at once; 292 -> 293).
	 * Then ContentProviderRegistrationListener on ContentProviderRegisterEvent left this sequence: the
	 * ContextChat component's own registrar registers it (Y08; 296 -> 295).
	 * Then TablesTableDeletedListener on OCA\Tables\Event\TableDeletedEvent is registered by event name
	 * without a class_exists() check (#15555), so it is in the sequence without the Tables app too
	 * (295 -> 296); every other registration is unchanged and in the same order.
	 * Then X61: the Integrations and MCP listeners (webhook delivery, leaf script, handoff checks and
	 * queue drain, MCP declaration checks, context chat) register under their Kernel contracts in
	 * Kernel\Contracts\Integrations instead of their concrete classes, in the same slots; the
	 * AppEventWebhookListenerInterface alias moved to IntegrationRegistrar with the other bindings
	 * (count unchanged).
	 * Then FlowTriggerListener on ObjectNoteAddedEvent, right after its ObjectTransitionedEvent
	 * registration (flow-engine-sync-readiness: the `object.noteAdded` trigger; 296 -> 297).
	 * Then FlowTriggerListener on ObjectNoteChangedEvent, right after its ObjectNoteAddedEvent
	 * registration (synced-notes: the `object.noteEdited` and `object.noteDeleted` triggers; 297 -> 298).
	 * Then one CredentialSecretPurgeListenerInterface registration on ObjectDeletedEvent, right after
	 * webhook delivery (credential-delete-purges-secret, 298 -> 299).
	 * Then the second FlowTimerSubjectTerminalListener registrations on TaskTerminalEvent and
	 * FlowRunTerminalEvent were removed: they duplicated the first pair, so the listener ran twice
	 * per event (#17885; 299 -> 297). Every other registration is unchanged and in the same order.
	 * Then the UniqueConstraintListenerInterface alias moved from ListenerRegistrar's bindings into
	 * CoreListenerRegistrar's unique-constraints slot, right before that listener's two registrations
	 * (#16986: only Core names the listener class; count unchanged).
	 * Then the schema declaration check listeners register on the Kernel port's name
	 * (SchemaDeclarationChecksInterface) instead of Core's SchemaDeclarationChecksEvent;
	 * the same listeners, in the same order (count unchanged).
	 * Then LifecycleScheduleListener on ObjectCreatedEvent and ObjectUpdatedEvent, right after
	 * AutoTransitionRecordListener (scheduled-lifecycle-transition: `firesAt` timers; 298 -> 300).
	 * Then GeoFenceCreateListener on ObjectCreatedEvent, right after the threshold evaluator
	 * (geo-fence-create-events, #17334: a new object fires an event per geo-fence; 300 -> 301),
	 * and webhook delivery on ObjectCreatedInGeoFenceEvent, right after its ObjectRevertedEvent
	 * registration (301 -> 302).
	 * Then GeoFenceMoveListener on ObjectUpdatedEvent, right after GeoFenceCreateListener, and webhook
	 * delivery on ObjectEnteredGeoFenceEvent and ObjectExitedGeoFenceEvent, right after the
	 * ObjectCreatedInGeoFenceEvent registration (geo-fence-enter-exit-events, #17335; 302 -> 305).
	 * Then LifecycleScheduleListener on ObjectDeletedEvent, right after the two lifecycle registrations on
	 * ObjectCreatedEvent and ObjectUpdatedEvent (cancels a deleted object's lifecycle timers; 305 -> 306).
	 * Then one ObjectNotificationDismissListener registration on ObjectDeletedEvent, right after the
	 * dedupe prune (a deleted object's notifications leave the bell, #20290; 306 -> 307).
	 * Then the unique-constraints binding names the contract by its Kernel Core name
	 * (UniqueConstraintListenerInterface moved to Kernel/Contracts/Core, #17011; count unchanged).
	 */
	private const SEQUENCE_SHA256 = '63662ef464dfb5e891b11ed76275cba4a1adbb76bd34b3e56455983ac2b50be5';

	/**
	 * The registration calls, in call order, with every argument.
	 *
	 * @return list<string>
	 */
	private function recordedSequence(): array {
		$calls   = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener, int $priority = 0) use (&$calls): void {
				$calls[] = 'registerEventListener|'.$event.'|'.$listener.'|'.$priority;
			}
		);
		$context->method('registerServiceAlias')->willReturnCallback(
			static function (string $alias, string $target) use (&$calls): void {
				$calls[] = 'registerServiceAlias|'.$alias.'|'.$target;
			}
		);

		ListenerRegistrar::register(context: $context);

		return $calls;
	}//end recordedSequence()

	/**
	 * Every registration happens, in the same order, with the same arguments.
	 *
	 * @return void
	 */
	public function testTheRegistrationSequenceIsUnchanged(): void {
		$calls     = $this->recordedSequence();
		$listeners = array_filter(
			$calls,
			static fn (string $call): bool => str_starts_with($call, 'registerEventListener|')
		);

		$this->assertCount(self::LISTENER_COUNT, $listeners);
		$this->assertSame(self::SEQUENCE_SHA256, hash('sha256', implode("\n", $calls)));
	}//end testTheRegistrationSequenceIsUnchanged()
}//end class
