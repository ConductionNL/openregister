<?php

/**
 * OpenRegister RegistryInboundPatcher
 *
 * Writes an inbound registry update onto one subscribed object as a PATCH,
 * recording a failed write as refused on the run.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegistrySubscription;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The object write of {@see RegistrySubscriptionService::applyInboundUpdate()}.
 *
 * @spec openspec/changes/registry-subscriptions/specs/registry-subscriptions/spec.md#requirement-an-inbound-registry-update-writes-owned-properties-only
 */
final class RegistryInboundPatcher {

	/**
	 * Constructor.
	 *
	 * @param RegistryInboundServices $inbound Checks and writes inbound updates.
	 * @param LoggerInterface         $logger  Structured logging.
	 */
	public function __construct(
		private readonly RegistryInboundServices $inbound,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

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
	public function patch(InboundUpdateRun $run, RegistrySubscription $row): ?ObjectEntity {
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
	}//end patch()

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
}//end class
