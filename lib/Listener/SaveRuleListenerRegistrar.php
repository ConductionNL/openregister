<?php

/**
 * The save-rule listener registrations of OpenRegister.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Event\ObjectLeavingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaDeletedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCA\OpenRegister\Event\TaskTerminalEvent;
use OCA\OpenRegister\Kernel\Contracts\ObjectWriteValidatorInterface;
use OCA\OpenRegister\Listener\Registrar\ComplianceListenerRegistrar;
use OCA\OpenRegister\Search\Listener\Registrar\SearchListenerRegistrar;
use OCA\OpenRegister\Service\ApprovalChainAnnotationInstaller;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * One positioned slot of ListenerRegistrar's ordered list: the rules a save
 * passes, from lifecycle annotations and field rules through validations,
 * calculations, guards, constraints, quotas and the schema-change listeners.
 *
 * ListenerRegistrar::register() calls saveRules() at the place these
 * registrations always had, so the registration order, which
 * ListenerOrderTest pins per event, is unchanged. It is a slot, not a
 * component registrar: these events are shared with other components.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A registrar names every listener
 *   and every event it subscribes to; that coupling is what it is for. The same
 *   note covered these registrations while they lived in ListenerRegistrar.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
final class SaveRuleListenerRegistrar {

	/**
	 * The rules a save passes: lifecycle annotations, identifiers, field rules, validations, calculations, constraints and quotas.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function saveRules(IRegistrationContext $context): void {
		$this->registerLifecycleAndFieldRuleListeners(context: $context);
		$this->registerSchemaAndCalculationListeners(context: $context);
		$this->registerScoringAndValidationListeners(context: $context);
		$this->registerGuardAndConstraintListeners(context: $context);
		$this->registerQuotaAndSourceListeners(context: $context);
		$this->registerSchemaChangeListeners(context: $context);
	}//end saveRules()

	/**
	 * Lifecycle annotations, generated identifiers, field rules, administered validations and the recalculations that follow an update.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private function registerLifecycleAndFieldRuleListeners(IRegistrationContext $context): void {
		// Lifecycle annotation listeners — see x-openregister-lifecycle.
		// Order matters: initial state runs on creating; validation runs on updating.
		$context->registerEventListener(ObjectCreatingEvent::class, LifecycleInitialStateListener::class);

		// The generated identifier (`generated-identifier`). Registered beside the
		// lifecycle initial state and for the same reason: the value has to be in
		// the object's body BEFORE it is written, or the object's first version is
		// the one without a number. The same listener freezes it on update, because
		// a frozen identifier that is not frozen fails in the quietest way there
		// is: the number in the letter stops matching the record, and nothing errors.
		CoreListenerRegistrar::slot(context: $context, slot: 'generatedIdentifier');
		$context->registerEventListener(ObjectUpdatingEvent::class, LifecycleValidationListener::class);

		// Per-state field rules — see x-openregister-lifecycle.states.<state>.fields.
		// Registered AFTER LifecycleInitialStateListener, which stamps the
		// initial state onto a create: reading the state before that listener
		// has run would resolve a create against no state at all and let a
		// required field through. On an update it runs after
		// LifecycleValidationListener for the same reason the approval gate
		// does — a transition nobody declared is not worth asking field
		// questions about.
		$context->registerEventListener(ObjectCreatingEvent::class, StateFieldRuleListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, StateFieldRuleListener::class);

		// The administrator's own checks, on the SAME two events, which is the
		// whole of REQ-RCT-005: every write funnels through the two mapper
		// methods that dispatch these, so a validation cannot be skipped by a
		// path added later, and RuleEvaluationPointTest names that path if one
		// tries (row 11.53).
		$context->registerEventListener(ObjectCreatingEvent::class, AdministeredValidationListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, AdministeredValidationListener::class);

		// A working calendar was saved, so the deadlines it governs are
		// re-projected — off the write, as one queued job per calendar version
		// (row Q8.17, ADR-078). On the UPDATED event rather than the UPDATING
		// one: nothing should be recomputed against a calendar whose save might
		// still be refused.
		$context->registerEventListener(ObjectUpdatedEvent::class, WorkingCalendarChangedListener::class);

		// A materialised calculation that reads `@ref.<name>.<field>` is refreshed
		// on the objects that point at an updated object when that field changed.
		$context->registerEventListener(ObjectUpdatedEvent::class, ReferencedCalculationListener::class);

		// A changed date that other records' destruction date reads through a
		// relation queues their recalculation, off the save.
		ComplianceListenerRegistrar::retentionRecalculation(context: $context);
	}//end registerLifecycleAndFieldRuleListeners()

	/**
	 * Schema-shipped flows and annotations, the save gate and lifecycle actions, calculations and the consent envelope.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private function registerSchemaAndCalculationListeners(IRegistrationContext $context): void {
		// Approval-chains declarative wiring — see x-openregister-approval-chains.
		// The annotation is validated at schema save; the gate compiles it into
		// a task template on demand and blocks any lifecycle transition it
		// names until the object's approval SEQUENCE completes with an
		// approving outcome (flow-approval-consolidation). Registered
		// immediately after LifecycleValidationListener: transition legality
		// must be established before approval gating runs against it.
		// Declared flows (`x-openregister-flows`) are MATERIALISED into the flow
		// store on schema save, because a flow lives in its own table rather
		// than being read off the schema at runtime like every other
		// x-openregister-* extension. Importing on save (not only on register
		// import) means a declared flow and a builder-authored one land in the
		// same place, and a re-import updates rather than duplicates.
		$context->registerEventListener(SchemaCreatedEvent::class, SchemaFlowImportListener::class);
		$context->registerEventListener(SchemaUpdatedEvent::class, SchemaFlowImportListener::class);

		$context->registerEventListener(SchemaCreatedEvent::class, ApprovalChainAnnotationInstaller::class);
		$context->registerEventListener(SchemaUpdatedEvent::class, ApprovalChainAnnotationInstaller::class);

		// A schema written by anything but the schema API (the configuration
		// importer, the import endpoint, the AI and MCP tools) re-checks the
		// published forms that submit into it, as the API does itself.
		$context->registerEventListener(SchemaUpdatedEvent::class, FormDestinationSchemaListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, ApprovalChainGateListener::class);

		// Sequence progression (flow-approval-consolidation): a committed
		// terminal task that belongs to a sequence enables the next position,
		// or closes the sequence, in the SAME request as the decision.
		$context->registerEventListener(TaskTerminalEvent::class, TaskSequenceProgressListener::class);

		// Lifecycle action executor — see x-openregister-lifecycle.transitions[*].actions[].
		// Runs the declared actions of a matched transition on the save path, so
		// they fire for EVERY transition form — a named TransitionEngine action
		// AND a plain list-form edit of the lifecycle field (issue #427). Registered
		// after the validation + approval-gate listeners: a transition's actions
		// must only run once its legality is established and no gate has blocked it
		// (the listener checks isPropagationStopped()). A declared action naming an
		// unregistered handler fails loudly via LifecycleActionRegistry.
		$context->registerEventListener(ObjectUpdatingEvent::class, LifecycleActionListener::class);

		// Calculations annotation listener — materialises declared calculations
		// into the object payload before persistence (see x-openregister-calculations).
		$context->registerEventListener(ObjectCreatingEvent::class, CalculationOnSaveListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, CalculationOnSaveListener::class);

		// Consent envelope listener — fills evidentiary fields on every newly
		// appended consent-shaped array entry and refuses any write that
		// mutates or drops an already-persisted entry (see x-openregister-consent).
		$context->registerEventListener(ObjectCreatingEvent::class, ConsentEnvelopeOnSaveListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, ConsentEnvelopeOnSaveListener::class);
	}//end registerSchemaAndCalculationListeners()

	/**
	 * Quality scores, survivorship, calendar, decision table and coded value validation, and the calendar delete guard.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private function registerScoringAndValidationListeners(IRegistrationContext $context): void {
		// Quality annotation listener — materialises a per-object data-quality
		// score (0-1) into the object payload before persistence
		// (see x-openregister-quality). MDM foundation capability.
		ComplianceListenerRegistrar::qualityScore(context: $context);

		// Survivorship annotation listener — materialises a declared golden
		// record + attribute provenance into the object payload before
		// persistence (see x-openregister-survivorship). MDM capability.
		CoreListenerRegistrar::slot(context: $context, slot: 'survivorship');

		$this->registerCalendarAndDecisionTableGuards(context: $context);
		// A write-time check another area owns the rules of; today the redaction policy's
		// detection patterns (Configuration binds the contract to DetectionPatternValidationListener).
		$context->registerEventListener(ObjectCreatingEvent::class, ObjectWriteValidatorInterface::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, ObjectWriteValidatorInterface::class);

		// A journey is judged when its author saves it: access is required and
		// never inferred, steps and next rules must be well-formed, and each
		// write's mapping must fit its target schema.
		$context->registerEventListener(ObjectCreatingEvent::class, JourneyValidationListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, JourneyValidationListener::class);

		// A form's config is a manifest form page, judged by the canonical
		// manifest-v2 schema when it is saved.
		$context->registerEventListener(ObjectCreatingEvent::class, FormBodyValidationListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, FormBodyValidationListener::class);

		// ... and the other half: a calendar an armed or suspended timer names
		// cannot be deleted, because the resolver refuses an unknown name
		// rather than downgrading to weekdays.
		$context->registerEventListener(ObjectDeletingEvent::class, WorkingCalendarDeleteGuardListener::class);

		// Code-list lifecycle — a value outside its validity window, a broader
		// value under a leaf-only property and two values of one exclusive
		// group are all refused at WRITE time, on every door, so a retired
		// resultaattype cannot be chosen again while every dossier that
		// already holds it keeps reading correctly.
		CoreListenerRegistrar::slot(context: $context, slot: 'codedValueValidation');
	}//end registerScoringAndValidationListeners()

	/**
	 * The write-time guards for working calendars and decision tables.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private function registerCalendarAndDecisionTableGuards(IRegistrationContext $context): void {
		// Working-calendar write guard — runs WorkingCalendar::fromArray() at
		// WRITE time, so the objects API, the admin page and a configuration
		// import refuse the same calendar with the same message. Before this,
		// the same validator only ran at ARM time: a malformed calendar was
		// accepted on save and surfaced days later on an unrelated timer.
		$context->registerEventListener(ObjectCreatingEvent::class, WorkingCalendarValidationListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, WorkingCalendarValidationListener::class);
		$context->registerEventListener(ObjectCreatingEvent::class, DecisionTableValidationListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, DecisionTableValidationListener::class);
	}//end registerCalendarAndDecisionTableGuards()

	/**
	 * Dependent values, required-when, survey writes and the delete guards.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private function registerGuardAndConstraintListeners(IRegistrationContext $context): void {
		// The dependent value table (rules-engine-operability, REQ-REO-005).
		// Subscribed to both write events, so the create and the update reach
		// it identically and a write path added later cannot skip the table.
		$context->registerEventListener(ObjectCreatingEvent::class, DependentValueListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, DependentValueListener::class);

		// A conditionally required property (modelling-required-when-enforced):
		// the form shows and checks the rule, this refuses a client that skips
		// the form, on the same two events and for the same reason.
		$context->registerEventListener(ObjectCreatingEvent::class, RequiredWhenListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, RequiredWhenListener::class);

		// The survey rules (survey-object): fixed anonymity, the version raised
		// by an edit with answers, required answers, no respondent where promised.
		$context->registerEventListener(ObjectCreatingEvent::class, SurveyWriteListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, SurveyWriteListener::class);

		// ... and the delete half: a value the product defines, or one that
		// objects still hold, is refused with its count. Closing the validity
		// window is the operation that is always safe.
		CoreListenerRegistrar::slot(context: $context, slot: 'conceptDeleteGuard');

		// A frozen object refuses its delete the way it refuses a write, on
		// every path that dispatches the deleting event.
		$context->registerEventListener(ObjectDeletingEvent::class, FrozenObjectDeleteGuardListener::class);
		CoreListenerRegistrar::slot(context: $context, slot: 'objectStateDeleteGuard');
		// A lifecycle state that declares `refusesDelete: true` refuses the delete
		// of an object standing in it, for everyone (a signed decision is evidence).
		CoreListenerRegistrar::slot(context: $context, slot: 'stateDeleteGuard');

		$this->registerLeavingGuards(context: $context);
	}//end registerGuardAndConstraintListeners()

	/**
	 * A move takes the row away without a delete: a calendar or a code-list value others hold is refused there as well.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerLeavingGuards(IRegistrationContext $context): void {
		$context->registerEventListener(ObjectLeavingEvent::class, WorkingCalendarDeleteGuardListener::class);
		CoreListenerRegistrar::slot(context: $context, slot: 'conceptLeavingGuard');
		CoreListenerRegistrar::slot(context: $context, slot: 'stateLeavingGuard');
	}//end registerLeavingGuards()

	/**
	 * Unique constraints, the identity guard, the object quota, the change gate and the source record changes.
	 *
	 * Registered right after registerGuardAndConstraintListeners(), so the registration order is unchanged.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 */
	private function registerQuotaAndSourceListeners(IRegistrationContext $context): void {
		// Named uniqueness constraints — a `refuse` constraint stops the write
		// naming the combination and the conflicting object; a `report` one
		// lets it through and records the breach on the object's validation
		// envelope, where it can be read afterwards. Both are real: a gemeente
		// refuses a second bezwaar and only reports a repeated e-mail.
		CoreListenerRegistrar::uniqueConstraints(context: $context);

		// A schema's identity values do not change once an object exists:
		// outside software addresses the record by them. Only the audited
		// schema migration path rewrites them.
		CoreListenerRegistrar::slot(context: $context, slot: 'identityGuard');

		// A schema may cap how many of its objects one organisation holds
		// (`x-openregister-quota.perOrganisation`); a create past it is
		// refused with the count and the cap. Updates never count.
		$context->registerEventListener(ObjectCreatingEvent::class, ObjectQuotaListener::class);

		// Change gates (records-change-held-for-approval): a write touching a
		// property a chain's `gate.change` names is stored as a pending change
		// and stopped, so the record stays as it was until a second person
		// approves. Registered after the validation, constraint and quota
		// guards, so only a write those would accept is held, and after the
		// transition gate, so a refused transition is never also held.
		$context->registerEventListener(ObjectCreatingEvent::class, ChangeGateListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, ChangeGateListener::class);

		// Reverse-FK source-change listener — when a source object (declared via
		// a master schema's x-openregister-survivorship sourceLink.reverseFk)
		// is created/updated/deleted, recompute the referenced master's golden
		// record so it stays current as its sources change. MDM capability.
		$context->registerEventListener(ObjectCreatedEvent::class, SourceRecordChangeListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, SourceRecordChangeListener::class);
		$context->registerEventListener(ObjectDeletedEvent::class, SourceRecordChangeListener::class);
	}//end registerQuotaAndSourceListeners()

	/**
	 * Source records and grantable rights on schema changes, and the object metrics.
	 *
	 * @param IRegistrationContext $context The registration context
	 *
	 * @return void
	 */
	private function registerSchemaChangeListeners(IRegistrationContext $context): void {
		// Schema lifecycle events invalidate the listener's cross-request
		// reverse-FK index cache (reverse-FK declarations live on schemas).
		$context->registerEventListener(SchemaCreatedEvent::class, SourceRecordChangeListener::class);
		$context->registerEventListener(SchemaUpdatedEvent::class, SourceRecordChangeListener::class);
		$context->registerEventListener(SchemaDeletedEvent::class, SourceRecordChangeListener::class);

		// Grantable-rights index: drop the cached menu of rights on ANY schema
		// write. Deliberately has no TTL to fall back on — a right removed from
		// a schema must stop being offered at the moment of the write, and a
		// stale permission menu is a bug that looks exactly like a correct one.
		CoreListenerRegistrar::slot(context: $context, slot: 'grantableRights');

		// CRUD metric listener — persists an operational metric row per object
		// create/update/delete into `openregister_metrics`, which the canonical
		// production-observability spec requires for counters that survive PHP
		// request boundaries. Fail-soft: never aborts the write it observes.
		SearchListenerRegistrar::metrics(context: $context);
	}//end registerSchemaChangeListeners()
}//end class
