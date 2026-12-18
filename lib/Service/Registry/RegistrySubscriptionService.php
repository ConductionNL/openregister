<?php

/**
 * OpenRegister RegistrySubscriptionService
 *
 * Implements `registry-subscriptions` (finding B22): a user with `update`
 * on an object of a schema declaring `x-openregister-registry` can request
 * or end a subscription; a connector app (integriq) turns a request into a
 * live subscription and posts changes back through
 * {@see applyInboundUpdate()}. OpenRegister holds no copy of the
 * subscribed person or company beyond the object it already stores.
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
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegistrySubscription;
use OCA\OpenRegister\Db\RegistrySubscriptionMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

/**
 * Coordinates the registry subscription lifecycle and the inbound update.
 *
 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md
 */
class RegistrySubscriptionService implements RegistrySubscriptionLifecycleInterface, RegistrySubscriptionServiceInterface {

	/**
	 * Constructor.
	 *
	 * @param RegistrySubscriptionMapperInterface $subscriptionMapper Reads/writes the state table.
	 * @param RegistrySubscriptionNotifier $notifier Dispatches events and writes audit rows.
	 * @param RegistryInboundServices $inbound Checks and writes inbound updates.
	 * @param LoggerInterface $logger Structured logging.
	 */
	public function __construct(
		private readonly RegistrySubscriptionMapperInterface $subscriptionMapper,
		private readonly RegistrySubscriptionNotifier $notifier,
		private readonly RegistryInboundServices $inbound,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Read a schema's `x-openregister-registry` annotation, or null when the
	 * schema does not declare one.
	 *
	 * @param Schema $schema The schema to read.
	 *
	 * @return array{registry: string, identity: string, owned: array<int, string>}|null
	 *
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-a-schema-declares-which-registry-owns-which-properties
	 */
	public function annotationFor(Schema $schema): ?array {
		$configuration = ($schema->getConfiguration() ?? []);
		$annotation = ($configuration['x-openregister-registry'] ?? null);
		if (is_array($annotation) === false) {
			return null;
		}

		return [
			'registry' => (string)($annotation['registry'] ?? ''),
			'identity' => (string)($annotation['identity'] ?? ''),
			'owned' => self::ownedOf(annotation: $annotation),
		];
	}//end annotationFor()

	/**
	 * The property names an annotation says the registry owns, as strings; none when `owned` is not a list.
	 *
	 * @param array<string, mixed> $annotation The `x-openregister-registry` annotation.
	 *
	 * @return array<int, string> The owned property names.
	 */
	private static function ownedOf(array $annotation): array {
		$owned = $annotation['owned'] ?? [];
		if (is_array($owned) === false) {
			return [];
		}

		return array_values(array_map('strval', $owned));
	}//end ownedOf()

	/**
	 * Request a subscription on an object. Caller MUST have already checked
	 * the requesting user has `update` on `$object` — this service does not
	 * re-check permission (per this codebase's Controller -> Service ->
	 * Mapper layering; the per-object IDOR guard belongs in the controller).
	 *
	 * @param ObjectEntity $object The object to subscribe.
	 * @param Schema $schema The object's schema (must declare `x-openregister-registry`).
	 *
	 * @return RegistrySubscription The persisted row.
	 *
	 * @throws InvalidArgumentException When the schema declares no registry annotation,
	 *                                  or the object has no value for the identity property.
	 *
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-an-object-carries-a-subscription-state-a-user-can-request-or-end
	 */
	#[\Override]
	public function requestSubscription(ObjectEntity $object, Schema $schema): RegistrySubscription {
		$annotation = $this->annotationFor(schema: $schema);
		if ($annotation === null) {
			throw new InvalidArgumentException(
				'Schema "' . ((string)$schema->getSlug()) . '" does not declare x-openregister-registry.'
			);
		}

		$identity = new RegistryIdentity(
			registry: $annotation['registry'],
			identityValue: self::identityValueOf(object: $object, annotation: $annotation)
		);
		$row = $this->saveRequestedRow(object: $object, identity: $identity);

		$this->notifier->requested(object: $object, identity: $identity);

		return $row;
	}//end requestSubscription()

	/**
	 * The object's value for the annotation's identity property.
	 *
	 * @param ObjectEntity                                                       $object     The object to subscribe.
	 * @param array{registry: string, identity: string, owned: array<int, string>} $annotation The schema's annotation.
	 *
	 * @return string The identity value.
	 *
	 * @throws InvalidArgumentException When the object has no value for it.
	 */
	private static function identityValueOf(ObjectEntity $object, array $annotation): string {
		$identityValue = (string)($object->getObject()[$annotation['identity']] ?? '');
		if ($identityValue === '') {
			throw new InvalidArgumentException(
				'Object has no value for identity property "' . $annotation['identity'] . '".'
			);
		}

		return $identityValue;
	}//end identityValueOf()

	/**
	 * Save the object's subscription row in the requested state, reusing an existing row.
	 *
	 * @param ObjectEntity     $object   The object to subscribe.
	 * @param RegistryIdentity $identity The registry and the object's identity value there.
	 *
	 * @return RegistrySubscription The saved row.
	 */
	private function saveRequestedRow(ObjectEntity $object, RegistryIdentity $identity): RegistrySubscription {
		$now = new DateTime();
		$row = $this->rowFor(objectUuid: (string)$object->getUuid(), now: $now);

		$row->setRegister((string)$object->getRegister());
		$row->setSchema((string)$object->getSchema());
		$row->setRegistry($identity->registry);
		$row->setIdentityValue($identity->identityValue);
		$row->setState(RegistrySubscription::STATE_REQUESTED);
		$row->setRefusalReason(null);
		$row->setUpdatedAt($now);

		return $this->subscriptionMapper->save(subscription: $row);
	}//end saveRequestedRow()

	/**
	 * The object's existing subscription row, or a new one created now.
	 *
	 * @param string   $objectUuid The object's uuid.
	 * @param DateTime $now        The time of the request.
	 *
	 * @return RegistrySubscription The row.
	 */
	private function rowFor(string $objectUuid, DateTime $now): RegistrySubscription {
		$row = $this->subscriptionMapper->findForObject(objectUuid: $objectUuid);
		if ($row === null) {
			$row = new RegistrySubscription();
			$row->setObjectUuid($objectUuid);
			$row->setCreatedAt($now);
		}

		return $row;
	}//end rowFor()

	/**
	 * End a subscription on an object. Caller MUST have already checked the
	 * requesting user has `update` on `$object`.
	 *
	 * @param ObjectEntity $object The object to unsubscribe.
	 *
	 * @return RegistrySubscription The persisted row.
	 *
	 * @throws DoesNotExistException When the object never had a subscription row.
	 *
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-an-object-carries-a-subscription-state-a-user-can-request-or-end
	 */
	#[\Override]
	public function endSubscription(ObjectEntity $object): RegistrySubscription {
		$uuid = (string)$object->getUuid();
		$row = $this->subscriptionMapper->findForObject(objectUuid: $uuid);
		if ($row === null) {
			throw new DoesNotExistException('Object "' . $uuid . '" has no registry subscription.');
		}

		$row->setState(RegistrySubscription::STATE_ENDED);
		$row->setUpdatedAt(new DateTime());
		$row = $this->subscriptionMapper->save(subscription: $row);

		$this->notifier->ended(
			object: $object,
			identity: new RegistryIdentity(registry: (string)$row->getRegistry(), identityValue: (string)$row->getIdentityValue()),
		);

		return $row;
	}//end endSubscription()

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
	#[\Override]
	public function applyInboundUpdate(InboundUpdate $update): array {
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
	}//end applyInboundUpdate()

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
			$this->settle(row: $row, state: RegistrySubscription::STATE_FAILED, reason: self::failureReason(update: $update));
			return false;
		}

		if (count($update->properties) === 0) {
			$this->settle(row: $row, state: RegistrySubscription::STATE_ACTIVE, reason: null);
		}

		return true;
	}//end settleRequested()

	/**
	 * Store a requested row's new state and refusal reason.
	 *
	 * @param RegistrySubscription $row    The requested subscription.
	 * @param string               $state  Its new state.
	 * @param string|null          $reason Why it failed, or null.
	 *
	 * @return void
	 */
	private function settle(RegistrySubscription $row, string $state, ?string $reason): void {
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

	/**
	 * The `@self.registry` render mirror for one object, or null when it has
	 * no subscription row.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-an-object-carries-a-subscription-state-a-user-can-request-or-end
	 */
	public function stateFor(string $objectUuid): ?array {
		$row = $this->subscriptionMapper->findForObject(objectUuid: $objectUuid);
		if ($row === null) {
			return null;
		}

		return $row->toSelfMirror();
	}//end stateFor()

	/**
	 * Batch form of {@see stateFor()} for the render-mirror choke point,
	 * avoiding one query per listed row.
	 *
	 * @param array<int, string> $objectUuids The object uuids to look up.
	 *
	 * @return array<string, array<string, mixed>> Mirrors, keyed by object uuid.
	 *
	 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-an-object-carries-a-subscription-state-a-user-can-request-or-end
	 */
	public function statesFor(array $objectUuids): array {
		$rows = $this->subscriptionMapper->findForObjects(objectUuids: $objectUuids);

		$states = [];
		foreach ($rows as $uuid => $row) {
			$states[$uuid] = $row->toSelfMirror();
		}

		return $states;
	}//end statesFor()
}//end class
