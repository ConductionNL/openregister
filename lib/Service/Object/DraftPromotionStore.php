<?php

/**
 * DraftPromotionStore — the writes and reads a draft promotion makes.
 *
 * Saves the merged data through the normal save path, records the promotion
 * on the audit trail, deletes the draft, runs those writes in one
 * transaction, and rebuilds the object at the draft's base version. Split off
 * DraftPromoter so the promoter keeps only the conflict rule and who may
 * promote.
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
use OCA\OpenRegister\Db\DraftVersion;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Throwable;

/**
 * The writes and reads of a draft promotion.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
 */
class DraftPromotionStore {

	/**
	 * Constructor.
	 *
	 * @param DraftPromotionWrites $writes The draft store, the audit trail, the save path and the transaction.
	 */
	public function __construct(
		private readonly DraftPromotionWrites $writes,
	) {
	}//end __construct()

	/**
	 * Save the merged data as the published object, through the normal save path.
	 *
	 * @param DraftAccess          $access The published object and its schema.
	 * @param array<string, mixed> $merged The published data with the draft's changes merged in.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @throws Throwable What the save refuses with (validation, hooks).
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
	 */
	public function save(DraftAccess $access, array $merged): ObjectEntity {
		$object = $access->object;
		return $this->writes->objects->saveObject(
			object: $merged,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $object->getRegister(), schema: $access->schema),
				uuid: (string)$object->getUuid()
			)
		);
	}//end save()

	/**
	 * Record the promotion on the audit trail.
	 *
	 * @param ObjectEntity         $saved   The saved object.
	 * @param array<string, mixed> $context What the promotion entry records.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
	 */
	public function recordPromotion(ObjectEntity $saved, array $context): void {
		$this->writes->auditTrails->recordObjectEvent(
			event: new ObjectAuditEvent(object: $saved, action: DraftPromoter::AUDIT_ACTION, context: $context)
		);
	}//end recordPromotion()

	/**
	 * Delete the promoted draft.
	 *
	 * @param DraftVersion $draft The draft.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
	 */
	public function deleteDraft(DraftVersion $draft): void {
		$this->writes->draftVersions->delete(entity: $draft);
	}//end deleteDraft()

	/**
	 * Run the promotion's writes in one transaction.
	 *
	 * A hook refuses before the object is written; what the refusing hook
	 * stored itself (a held change) is kept, so that refusal commits. The
	 * draft stays then. Any other failure rolls everything back.
	 *
	 * @param callable(): ObjectEntity $work The writes.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @throws Throwable What the writes refuse with.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-drafts-must-be-promotable-to-published-version
	 */
	public function inTransaction(callable $work): ObjectEntity {
		$this->writes->db->beginTransaction();
		try {
			$saved = $work();
			$this->writes->db->commit();
		} catch (HookStoppedException $stopped) {
			$this->writes->db->commit();
			throw $stopped;
		} catch (Throwable $failure) {
			$this->writes->db->rollBack();
			throw $failure;
		}

		return $saved;
	}//end inTransaction()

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
			return $this->writes->auditTrails->revertObjectWith(
				identifier: clone $object,
				options: new RevertOptions(until: $version, overwriteVersion: true)
			);
		} catch (Throwable) {
			return null;
		}
	}//end objectAtVersion()
}//end class
