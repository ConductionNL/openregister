<?php

/**
 * DraftPromotionWrites — the stores one draft promotion writes to, and their transaction.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrail\RevertOptions;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\DraftVersionMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IDBConnection;
use Throwable;

/**
 * What a promotion writes in one transaction: the object, its audit entry and the deleted draft.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
 */
final class DraftPromotionWrites {

	/**
	 * Constructor.
	 *
	 * @param DraftVersionMapper        $draftVersions The draft store.
	 * @param AuditTrailMapperInterface $auditTrails   The object's state at the base version, and the promotion entry.
	 * @param ObjectOperationsInterface $objects       The normal save path.
	 * @param IDBConnection             $db            The transaction.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
	 */
	public function __construct(
		public readonly DraftVersionMapper $draftVersions,
		public readonly AuditTrailMapperInterface $auditTrails,
		public readonly ObjectOperationsInterface $objects,
		public readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Save the merged object over the published one through the normal save path.
	 *
	 * @param array<string, mixed> $merged The published data with the draft's changes, as DraftService::merged() returns it.
	 * @param DraftAccess          $access The published object and its schema.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @throws Throwable What the save refuses with (validation, hooks).
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
	 */
	public function saveMerged(array $merged, DraftAccess $access): ObjectEntity {
		return $this->objects->saveObject(
			object: $merged,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $access->object->getRegister(), schema: $access->schema),
				uuid: (string)$access->object->getUuid()
			)
		);
	}//end saveMerged()

	/**
	 * Write the promotion's audit trail row on the saved object.
	 *
	 * @param ObjectAuditEvent $event The saved object, the audit action and the promotion's context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
	 */
	public function recordPromotion(ObjectAuditEvent $event): void {
		$this->auditTrails->recordObjectEvent(event: $event);
	}//end recordPromotion()

	/**
	 * The object as the audit trail rebuilds it at one version, or null when it cannot.
	 *
	 * @param ObjectEntity $object  The published object.
	 * @param string       $version The version.
	 *
	 * @return ObjectEntity|null
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
	 */
	public function objectAtVersion(ObjectEntity $object, string $version): ?ObjectEntity {
		try {
			return $this->auditTrails->revertObjectWith(
				identifier: clone $object,
				options: new RevertOptions(until: $version, overwriteVersion: true)
			);
		} catch (Throwable) {
			return null;
		}
	}//end objectAtVersion()
}//end class
