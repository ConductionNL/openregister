<?php

/**
 * FlowSave
 *
 * One save of a flow for {@see FlowService::save()}: load or create the
 * entity, apply the editable fields, validate triggers and templates, stamp
 * the webhook tokens, refuse a definition change to a published version and
 * an unauthorised step, persist, provision the webhook secrets and reindex
 * the triggers from the published version.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\Flow;

/**
 * Validates, guards and persists one flow save.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
final class FlowSave {

	/**
	 * Loads or creates the entity, validates it and writes it.
	 *
	 * @var FlowSaveTarget
	 */
	private readonly FlowSaveTarget $target;

	/**
	 * Constructor.
	 *
	 * @param FlowDefinitionStore $definitions The flow table and the trigger index derived from its nodes.
	 * @param FlowServicePlatform $platform    The acting user, the log and the lazy service lookup.
	 * @param FlowServiceInterface $flows       Finds a flow in the caller's scope and checks who may edit or author it.
	 */
	public function __construct(
		private readonly FlowDefinitionStore $definitions,
		private readonly FlowServicePlatform $platform,
		private readonly FlowServiceInterface $flows,
	) {
		$this->target = new FlowSaveTarget(definitions: $definitions, platform: $platform, flows: $flows);
	}//end __construct()

	/**
	 * Create or update a flow.
	 *
	 * `owner` and `organisation` are SERVER-STAMPED on create and never taken
	 * from the payload. They are ownership of the DEFINITION — who may edit this
	 * flow and which tenant it belongs to — and accepting a client-supplied one
	 * would let an author hand their flow to another tenant, or claim another
	 * user's. For the same reason an update carries the stored owner forward
	 * rather than re-reading it from the request.
	 *
	 * 🔴 Owner is NOT the identity a triggered run executes as. It was, and
	 * ADR-099 removed that: whose rights a run uses now comes from its TRIGGER
	 * node, because authoring a flow is not consent to unattended execution as
	 * the author. Do not restore the old reading — it is the reason a scheduled
	 * run could act as somebody who never asked.
	 *
	 * A CREATE is refused outright when either cannot be resolved. See
	 * flowToSave(): a flow with no organisation belongs to nobody and can never
	 * be listed, found, edited or run again, so accepting the write only buys a
	 * silent orphan.
	 *
	 * Trigger nodes are validated here, before the write — see
	 * {@see FlowTriggerValidator}. Connectivity still only WARNS, per `flow-engine`.
	 *
	 * @param array<string, mixed> $data The flow's fields.
	 * @param string|null $uuid The flow to update, or null to create.
	 *
	 * @return array{0: Flow, 1: array<string, array{address: string, secret: string}>} The stored flow and the webhook secrets the save generated.
	 *
	 * @throws FlowLifecycleRefused When the definition changes and the head is not a draft.
	 *
	 * A refusal of {@see FlowSaveTarget} propagates unchanged: a flow that is not
	 * the caller's reads as missing, one they may not edit is refused, and an
	 * invalid trigger config is rejected.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function save(array $data, ?string $uuid = null): array {
		$flow = $this->target->flowToSave(data: $data, uuid: $uuid);

		// 🔴 THE GRAPH BEFORE THE WRITE, captured while the entity still holds
		// what is stored. `applyEditableFields()` mutates it in place, so
		// reading afterwards would compare the incoming graph with itself and
		// the refusal would never fire.
		$before = $this->stateBeforeEdit(flow: $flow, uuid: $uuid);

		$this->target->applyEditableFields(flow: $flow, data: $data);
		$this->target->settleSlug(flow: $flow, data: $data);
		$this->validate(flow: $flow);
		// Incoming-webhook triggers (flow-calendar-and-webhook-triggers): a
		// token on every node, nothing secret in the document, and the
		// rotation asks taken off before the graph is compared.
		$webhooks = $this->target->webhookSecrets();
		$rotate = ($webhooks?->stamp(flow: $flow) ?? []);

		$this->guardChange(flow: $flow, before: $before);

		$flow->setUpdated(new DateTime());

		$stored = $this->target->persistFlow(flow: $flow, uuid: $uuid);
		$issued = ($webhooks?->provision(flow: $stored, rotate: $rotate) ?? []);

		// 🔑 THE TRIGGER SET FOLLOWS THE PUBLISHED VERSION, NOT THE HEAD. This
		// used to re-derive from whatever was just saved, which under
		// versioning would subscribe a DRAFT's trigger nodes and unsubscribe
		// the published version's — the opposite of both rules. Deriving from
		// the published version is also what keeps an `enabled` toggle working
		// while a draft is open.
		$this->definitions->triggerIndex->reindex(flow: $stored);

		return [$stored, $issued];
	}//end save()

	/**
	 * What an edit is compared with: the stored graph's signature, and the stored document on an update.
	 *
	 * @param Flow        $flow The flow as loaded, before any field is applied.
	 * @param string|null $uuid The flow uuid, or null on create.
	 *
	 * @return array{graph: string, document: array<string, mixed>|null} The state before the edit.
	 */
	private function stateBeforeEdit(Flow $flow, ?string $uuid): array {
		$document = null;
		if (($uuid ?? '') !== '') {
			$document = FlowGraphDocument::of(flow: $flow);
		}

		return ['graph' => FlowGraphDocument::signature(flow: $flow), 'document' => $document];
	}//end stateBeforeEdit()

	/**
	 * Refuse a definition change the lifecycle or the caller's rights do not allow.
	 *
	 * @param Flow                                                      $flow   The flow with the edit applied.
	 * @param array{graph: string, document: array<string, mixed>|null} $before The state before the edit.
	 *
	 * @return void
	 *
	 * @throws FlowLifecycleRefused When the definition changes and the head is not a draft.
	 */
	private function guardChange(Flow $flow, array $before): void {
		$graphChanged = (FlowGraphDocument::signature(flow: $flow) !== $before['graph']);

		// A published version is immutable. Only a DEFINITION change is
		// refused, deliberately: renaming a flow, editing its description or
		// switching it off are not changes to the process, and refusing them
		// would make a published flow unmanageable rather than merely
		// uneditable.
		if ($graphChanged === true) {
			(new FlowLifecycleGuard(
				$this->platform->container->get(FlowNodePreflight::class),
				$this->platform->logger
			))->refuseEditUnlessDraft(
				flowId: (string)$flow->getUuid(),
				state: $flow->getLifecycleStatus()
			);
		}

		// A step that needs a right (send-email first of all) is put in a flow
		// only by someone who holds it. FlowController checks before it calls
		// here; this covers every other caller (the MCP tool among them). A
		// metadata edit (name, enabled) is not authoring and passes.
		if ($before['document'] === null || $graphChanged === true) {
			$this->flows->assertCallerMayAuthor(document: FlowGraphDocument::of(flow: $flow), stored: $before['document']);
		}
	}//end guardChange()

	/**
	 * Refuse a flow whose triggers are invalid or whose templates hold an expression.
	 *
	 * @param Flow $flow The flow about to be stored.
	 *
	 * @return void
	 */
	private function validate(Flow $flow): void {
		(new FlowTriggerValidator($this->platform->container, $this->platform->logger))->validate(flow: $flow);
		// An expression inside {{ }} would be written out as literal text.
		(new FlowTemplateExpressionCheck())->check(nodes: ($flow->getNodes() ?? []));
	}//end validate()
}//end class
