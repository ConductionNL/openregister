<?php

/**
 * The checks a flow save runs around its write: the state before the edit, the
 * lifecycle and authoring refusals, and the webhook secret store.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use RuntimeException;
use Throwable;

/**
 * Refuses a definition change the lifecycle or the caller's rights do not
 * allow, and finds the webhook secret store where the container has one.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
class FlowSaveChecks {

	/**
	 * Constructor.
	 *
	 * @param FlowServicePlatform $platform The lazy service lookup and the log.
	 */
	public function __construct(
		private readonly FlowServicePlatform $platform,
	) {
	}//end __construct()

	/**
	 * What an edit is compared with: the stored graph's signature, and the stored document on an update.
	 *
	 * @param Flow        $flow The flow as loaded, before any field is applied.
	 * @param string|null $uuid The flow uuid, or null on create.
	 *
	 * @return array{graph: string, document: array<string, mixed>|null} The state before the edit.
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function stateBeforeEdit(Flow $flow, ?string $uuid): array {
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
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function guardChange(Flow $flow, array $before): void {
		$graphChanged = (FlowGraphDocument::signature(flow: $flow) !== $before['graph']);

		// A published version is immutable. Only a DEFINITION change is
		// refused, deliberately: renaming a flow, editing its description or
		// switching it off are not changes to the process.
		if ($graphChanged === true) {
			(new FlowLifecycleGuard(
				$this->platform->container->get(FlowNodePreflight::class),
				$this->platform->logger
			))->refuseEditUnlessDraft(
				flowId: (string)$flow->getUuid(),
				state: $flow->getLifecycleStatus()
			);
		}

		// A metadata edit (name, enabled) is not authoring and passes.
		if ($before['document'] === null || $graphChanged === true) {
			$this->assertCallerMayAuthor(document: FlowGraphDocument::of(flow: $flow), stored: $before['document']);
		}
	}//end guardChange()

	/**
	 * Refuse unless the caller may author every step of the new and the stored document.
	 *
	 * Where the container has no node-rights guard (several tests build the
	 * service by hand) a document with steps cannot be judged, so it is refused.
	 *
	 * @param array<string, mixed>      $document The document being stored (`nodes`, `edges`).
	 * @param array<string, mixed>|null $stored   The stored document being changed, or null.
	 *
	 * @return void
	 *
	 * @throws FlowNodeRightRefused For the first step whose right the caller lacks.
	 * @throws RuntimeException When there is no guard to judge a document with steps.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	public function assertCallerMayAuthor(array $document, ?array $stored): void {
		$guard = $this->service(id: FlowNodeRightsGuardInterface::class);
		if ($guard instanceof FlowNodeRightsGuardInterface) {
			$guard->assertCallerMayAuthor(document: $document, stored: $stored);
			return;
		}

		if (FlowGraphDocument::hasSteps(document: $document) === true || FlowGraphDocument::hasSteps(document: ($stored ?? [])) === true) {
			throw new RuntimeException('The steps of this flow cannot be checked against the node rights; refusing to store it.');
		}
	}//end assertCallerMayAuthor()

	/**
	 * The webhook address and secret store, or null where the container has none.
	 * Without it a webhook node gets no address, so it cannot be called: it fails closed.
	 *
	 * @return FlowWebhookSecrets|null
	 *
	 * @spec openspec/changes/flow-calendar-and-webhook-triggers/specs/flow-engine/spec.md#scenario-the-secret-is-shown-once-and-can-be-rotated
	 */
	public function webhookSecrets(): ?FlowWebhookSecrets {
		$secrets = $this->service(id: FlowWebhookSecrets::class);
		if ($secrets instanceof FlowWebhookSecrets) {
			return $secrets;
		}

		return null;
	}//end webhookSecrets()

	/**
	 * A service from the container, or null when it has none.
	 *
	 * @param string $id The service id.
	 *
	 * @return mixed The service, or null.
	 */
	private function service(string $id): mixed {
		try {
			return $this->platform->container->get($id);
		} catch (Throwable $e) {
			return null;
		}
	}//end service()
}//end class
