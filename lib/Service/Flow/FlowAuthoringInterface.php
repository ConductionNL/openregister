<?php

/**
 * FlowAuthoringInterface: one role of FlowServiceInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Author flows: save, adopt and delete them, check the caller may edit or author one, and the webhook secrets issued on save.
 *
 * A role of {@see \OCA\OpenRegister\Service\Flow\FlowServiceInterface}, which extends it.
 */
interface FlowAuthoringInterface {

	/**
	 * Create or update a flow.
	 *
	 * @param array<string, mixed> $data The flow's fields.
	 * @param string|null          $uuid The flow to update, or null to create.
	 *
	 * @return Flow The stored flow.
	 *
	 * @throws DoesNotExistException When updating a flow that is not the caller's.
	 * @throws \InvalidArgumentException When a trigger node rejects its own config.
	 * @throws FlowLifecycleRefused When the definition changes and the head is not a draft.
	 * @throws \OCA\OpenRegister\Exception\FlowEditRefused When the caller sees the flow through a share but does not own it.
	 */
	public function save(array $data, ?string $uuid = null): Flow;

	/**
	 * Make the calling user the flow's owner.
	 *
	 * @param Flow $flow The flow to adopt, already loaded through find().
	 *
	 * @return Flow The stored flow, now owned by the caller.
	 *
	 * @throws FlowAdoptionRefused When there is no acting user, or the flow belongs to someone else.
	 */
	public function adopt(Flow $flow): Flow;

	/**
	 * Delete a flow the caller owns.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return void
	 *
	 * @throws DoesNotExistException When no such flow exists, or it is not the caller's.
	 * @throws FlowLifecycleRefused When a run of the flow has not finished.
	 * @throws \OCA\OpenRegister\Exception\FlowEditRefused When the caller sees the flow through a share but does not own it.
	 */
	public function delete(string $uuid): void;

	/**
	 * Delete a stored flow with its trigger rows, runs, state and versions,
	 * without asking whose it is.
	 *
	 * @param Flow $flow The stored flow.
	 *
	 * @return void
	 */
	public function deleteStored(Flow $flow): void;

	/**
	 * Refuse unless the caller may change this flow: owner or administrator.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\FlowEditRefused When a share recipient tries to edit.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	public function assertEditable(Flow $flow): void;

	/**
	 * Refuse a flow document with a step whose node right the caller lacks.
	 *
	 * @param array<string, mixed>      $document The flow's `nodes` and `edges`.
	 * @param array<string, mixed>|null $stored   The stored document it replaces, if any.
	 *
	 * @return void
	 *
	 * @throws FlowNodeRightRefused For the first step whose right the caller lacks.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	public function assertCallerMayAuthor(array $document, ?array $stored = null): void;

	/**
	 * The webhook secrets the last save generated, by node id; a second call answers none.
	 *
	 * @return array<string, array{address: string, secret: string}>
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/specs/flow-engine/spec.md#scenario-the-secret-is-shown-once-and-can-be-rotated
	 */
	public function issuedWebhookSecrets(): array;
}//end interface
