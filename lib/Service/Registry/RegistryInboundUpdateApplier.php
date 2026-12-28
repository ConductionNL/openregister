<?php

/**
 * OpenRegister RegistryInboundUpdateApplier
 *
 * Applies a connector's inbound registry update to every object subscribed to
 * that registry and identity value: settles a requested subscription on the
 * connector's answer, refuses an object that owns a property it was not offered,
 * patches the rest and stamps their subscriptions. Split out of
 * RegistrySubscriptionService, which keeps the request and end of a subscription.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Registry
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Registry;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegistrySubscription;
use OCA\OpenRegister\Db\RegistrySubscriptionMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Applies an inbound registry update to the subscribed objects.
 *
 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-an-inbound-registry-update-writes-owned-properties-only
 */
class RegistryInboundUpdateApplier {

	/**
	 * Constructor.
	 *
	 * @param RegistrySubscriptionMapperInterface $subscriptionMapper Reads/writes the state table.
	 * @param RegistrySubscriptionNotifier        $notifier           Writes the audit row naming the registry.
	 * @param RegistryInboundServices             $inbound            Checks and writes inbound updates.
	 * @param LoggerInterface                     $logger             Reports a write that failed.
	 */
	public function __construct(
		private readonly RegistrySubscriptionMapperInterface $subscriptionMapper,
		private readonly RegistrySubscriptionNotifier $notifier,
		private readonly RegistryInboundServices $inbound,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Apply an inbound registry update (`registry-subscriptions` REQ 3) to
	 * every object actively subscribed to `$registry`/`$identityValue`.
	 *
	 * @param InboundUpdate $update The registry and identity value the update is for, the changed properties the
	 *                              registry is offering and its own event reference for this change.
	 *
	 * @return array{matched: int, applied: array<int, string>, rejected: array<int, array{objectUuid: string, properties: array<int, string>}>}
	 *         `matched` is how many active subscriptions exist for this
	 *         registry/identity — 0 means "no such subscription", which the
	 *         controller answers 404, distinct from a match whose payload
	 *         changed nothing (`matched` > 0, `applied` and `rejected` both
	 *         empty), which is a 200 no-op per REQ 3 ("an unchanged payload
	 *         announces nothing"). `applied` lists the object uuids that
	 *         were updated; `rejected` names, per object, which supplied
	 *         properties it does not own (that object's update was skipped
	 *         entirely — a partial write of only the owned subset is never
	 *         applied, so a caller cannot misread a rejected update as a
	 *         smaller accepted one).
	 *
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-an-inbound-registry-update-writes-owned-properties-only
	 */
	public function apply(InboundUpdate $update): array {
		$rows = $this->subscriptionMapper->findLiveByIdentity(
			registry: $update->identity->registry,
			identityValue: $update->identity->identityValue
		);

		$run = new InboundUpdateRun(update: $update);
		foreach ($rows as $row) {
			if ($this->settleRequested(update: $update, row: $row) === false) {
				continue;
			}

			$this->applyToRow(run: $run, row: $row);
		}

		return ['matched' => count($rows), 'applied' => $run->applied, 'rejected' => $run->rejected];
	}//end apply()

	/**
	 * Settle a requested subscription on the connector's answer.
	 *
	 * A requested row becomes failed, with the connector's reason, when the
	 * connector says it could not subscribe; nothing is applied to it then. A
	 * confirmation (no properties) makes it active here. A change for it is
	 * applied as for an active row, and recordApplied() makes it active (the
	 * connector only polls what it subscribed). An active row is left as it is.
	 *
	 * @param InboundUpdate        $update The connector's update.
	 * @param RegistrySubscription $row    A requested or active subscription.
	 *
	 * @return bool Whether the update's properties may be applied to the row.
	 *
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-an-object-carries-a-subscription-state-a-user-can-request-or-end
	 */
	private function settleRequested(InboundUpdate $update, RegistrySubscription $row): bool {
		if ($row->getState() !== RegistrySubscription::STATE_REQUESTED) {
			return true;
		}

		if ($update->subscriptionState === RegistrySubscription::STATE_FAILED) {
			$this->settle(row: $row, reason: self::failureReason(update: $update));
			return false;
		}

		if (count($update->properties) === 0) {
			$this->settle(row: $row, reason: null);
		}

		return true;
	}//end settleRequested()

	/**
	 * Store a requested row's outcome: failed with the reason given, or active when there is none.
	 *
	 * @param RegistrySubscription $row    The requested subscription.
	 * @param string|null          $reason Why it failed, or null when it is now active.
	 *
	 * @return void
	 */
	private function settle(RegistrySubscription $row, ?string $reason): void {
		$state = RegistrySubscription::STATE_ACTIVE;
		if ($reason !== null) {
			$state = RegistrySubscription::STATE_FAILED;
		}

		$row->setState($state);
		$row->setRefusalReason($reason);
		$row->setUpdatedAt(new DateTime());
		$this->subscriptionMapper->save(subscription: $row);
	}//end settle()

	/**
	 * Why the connector could not subscribe: its own error, or a plain default.
	 *
	 * @param InboundUpdate $update The connector's update.
	 *
	 * @return string The reason.
	 */
	private static function failureReason(InboundUpdate $update): string {
		if ($update->error === '') {
			return 'The connector could not subscribe.';
		}

		return $update->error;
	}//end failureReason()

	/**
	 * Apply the update to one subscribed object, or record why it was not.
	 *
	 * An object that owns a property it was not offered is refused whole: a
	 * partial write of only the owned subset is never applied, so a caller
	 * cannot misread a rejected update as a smaller accepted one.
	 *
	 * @param InboundUpdateRun     $run The run in progress.
	 * @param RegistrySubscription $row The subscription the update matched.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-an-inbound-registry-update-writes-owned-properties-only
	 */
	private function applyToRow(InboundUpdateRun $run, RegistrySubscription $row): void {
		if ($this->refusedByGuard(run: $run, row: $row) === true) {
			return;
		}

		if (count($run->update->properties) === 0) {
			// An unchanged payload announces nothing (REQ 3): no write,
			// no audit, and the row's freshness is left untouched.
			return;
		}

		$updated = $this->patchRow(run: $run, row: $row);
		if ($updated === null) {
			return;
		}

		$this->recordApplied(run: $run, row: $row);
		// A second, explicit audit row naming the REGISTRY as actor.
		// saveObject()'s own audit trail already recorded this write
		// with whichever Nextcloud account the connector's app password
		// belongs to (the ordinary save path's session-derived actor);
		// this row is the one `registry-subscriptions` REQ 3 asks for:
		// "the audit entry names registry `brp` as actor", independent
		// of which account backs the connector's credential.
		$this->notifier->auditInboundUpdate(object: $updated, update: $run->update);
	}//end applyToRow()

	/**
	 * Whether the update-target guard refuses the update for this object; a refusal is recorded on the run.
	 *
	 * @param InboundUpdateRun     $run The run in progress.
	 * @param RegistrySubscription $row The subscription the update matched.
	 *
	 * @return bool True when refused.
	 */
	private function refusedByGuard(InboundUpdateRun $run, RegistrySubscription $row): bool {
		$guardResult = $this->inbound->updateTargetGuard->evaluate(row: $row, properties: $run->update->properties);
		if ($guardResult['allowed'] === false) {
			$run->reject(objectUuid: (string)$row->getObjectUuid(), properties: $guardResult['rejected']);
			return true;
		}

		return false;
	}//end refusedByGuard()

	/**
	 * Patch the subscribed object with the offered properties.
	 *
	 * @param InboundUpdateRun     $run The run in progress.
	 * @param RegistrySubscription $row The subscription whose object is patched.
	 *
	 * @return ObjectEntity|null The patched object, or null when the write failed (then recorded as refused).
	 *
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-an-inbound-registry-update-writes-owned-properties-only
	 */
	private function patchRow(InboundUpdateRun $run, RegistrySubscription $row): ?ObjectEntity {
		try {
			// A PATCH, never saveObject(): saveObject() is PUT-semantic and
			// writes every property absent from the payload as null. An
			// inbound update carries only what the registry changed, so a
			// save would null the identity this row is matched on (the
			// BSN, the KvK number) and every field the registry does not
			// own, on every update. patchObject() merges onto the stored
			// object and leaves the rest alone.
			return $this->inbound->objectService->patchObject(patch: self::patchFor(run: $run, row: $row));
		} catch (Throwable $e) {
			$this->logger->error(
				'[OpenRegister.RegistrySubscriptionService] Inbound update failed to save for object '
				. $row->getObjectUuid() . ': ' . $e->getMessage()
			);
			$run->reject(objectUuid: (string)$row->getObjectUuid(), properties: $run->update->propertyNames());
			return null;
		}
	}//end patchRow()

	/**
	 * The patch of the subscribed object with the offered properties.
	 *
	 * @param InboundUpdateRun     $run The run in progress.
	 * @param RegistrySubscription $row The subscription whose object is patched.
	 *
	 * @return ObjectPatch The patch.
	 */
	private static function patchFor(InboundUpdateRun $run, RegistrySubscription $row): ObjectPatch {
		return new ObjectPatch(
			objectId: (string)$row->getObjectUuid(),
			data: $run->update->properties,
			target: new ObjectFindTarget(register: $row->getRegister(), schema: $row->getSchema())
		);
	}//end patchFor()

	/**
	 * Stamp the subscription as freshly updated by this event and count it applied.
	 *
	 * @param InboundUpdateRun     $run The run in progress.
	 * @param RegistrySubscription $row The subscription whose object was patched.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-an-inbound-registry-update-writes-owned-properties-only
	 */
	private function recordApplied(InboundUpdateRun $run, RegistrySubscription $row): void {
		$now = new DateTime();
		$row->setLastUpdateAt($now);
		$row->setLastUpdateSource($run->update->eventReference);
		$row->setState(RegistrySubscription::STATE_ACTIVE);
		$row->setUpdatedAt($now);
		$this->subscriptionMapper->save(subscription: $row);
		$run->applied[] = (string)$row->getObjectUuid();
	}//end recordApplied()
}//end class
