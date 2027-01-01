<?php

/**
 * Classifies each object a delete acted on: restore, relink, changed, gone, already or forbidden.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AuditRecordInterface;

/**
 * Judges one audit row against the object as it is now.
 *
 * An object deleted again later, or restored since, is `already`; a reference
 * someone has set to another value since is `changed`. Neither is touched.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class CascadeRestoreClassifier {
	/**
	 * Judges whether a survivor's reference can be restored.
	 *
	 * @var CascadeSurvivorVerdicts
	 */
	private readonly CascadeSurvivorVerdicts $verdicts;

	/**
	 * Builds the items.
	 *
	 * @var CascadeItemFactory
	 */
	private readonly CascadeItemFactory $items;

	/**
	 * Judges when a dependant was deleted and whether its window has closed.
	 *
	 * @var CascadeDependantTiming
	 */
	private readonly CascadeDependantTiming $timing;

	/**
	 * Constructor.
	 *
	 * @param DeletedObjectAuthorizerInterface $authorizer The caller's rights on each object.
	 * @param DeletionWindowService            $windows    The recovery window of each dependant.
	 */
	public function __construct(
		DeletedObjectAuthorizerInterface $authorizer,
		DeletionWindowService $windows,
	) {
		$this->verdicts = new CascadeSurvivorVerdicts();
		$this->items    = new CascadeItemFactory(authorizer: $authorizer);
		$this->timing   = new CascadeDependantTiming(authorizer: $authorizer, windows: $windows);
	}//end __construct()

	/**
	 * Classify one audit row.
	 *
	 * @param AuditRecordInterface  $row     A cascade, set-null or set-default row.
	 * @param CascadeRestoreContext $context The root, the moment and the objects found.
	 *
	 * @return CascadeRestoreItem The item for the plan.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function classify(AuditRecordInterface $row, CascadeRestoreContext $context): CascadeRestoreItem {
		$object = $context->objectOf(uuid: (string)$row->getObjectUuid());
		if ($object === null) {
			return $this->destroyed(row: $row);
		}

		if ($row->getAction() === CascadeRestoreService::ACTION_CASCADE_DELETE) {
			return $this->classifyDependant(object: $object, context: $context);
		}

		return $this->classifySurvivor(row: $row, object: $object);
	}//end classify()

	/**
	 * The item of an object that no longer exists: destroyed, named by its audit row.
	 *
	 * @param AuditRecordInterface $row The object's audit row.
	 *
	 * @return CascadeRestoreItem The destroyed item.
	 */
	private function destroyed(AuditRecordInterface $row): CascadeRestoreItem {
		$schema = $row->getSchema();
		if ($schema !== null) {
			$schema = (string)$schema;
		}

		return $this->items->destroyed(uuid: (string)$row->getObjectUuid(), schema: $schema);
	}//end destroyed()

	/**
	 * The item of an object that survived the delete: its verdict, writable when it is to be relinked.
	 *
	 * @param AuditRecordInterface $row    The object's audit row.
	 * @param ObjectEntity         $object The object as it is now.
	 *
	 * @return CascadeRestoreItem The survivor's item.
	 */
	private function classifySurvivor(AuditRecordInterface $row, ObjectEntity $object): CascadeRestoreItem {
		$verdict = $this->verdicts->survivorVerdict(row: $row, object: $object);
		$item    = $this->items->item(object: $object, verdict: $verdict);
		if ($verdict->class !== CascadeRestoreService::CLASS_RELINK) {
			return $item;
		}

		return $this->items->writable(item: $item, object: $object);
	}//end classifySurvivor()

	/**
	 * Classify a dependant the delete soft-deleted.
	 *
	 * @param ObjectEntity          $object  The dependant as it is now.
	 * @param CascadeRestoreContext $context The root and the moment.
	 *
	 * @return CascadeRestoreItem The item.
	 */
	private function classifyDependant(ObjectEntity $object, CascadeRestoreContext $context): CascadeRestoreItem {
		$verdict = $this->dependantVerdict(object: $object, context: $context);
		$item    = $this->items->item(object: $object, verdict: $verdict);
		if ($verdict->class !== CascadeRestoreService::CLASS_RESTORE) {
			return $item;
		}

		return $this->items->writable(item: $item, object: $object);
	}//end classifyDependant()

	/**
	 * The verdict on a dependant: already restored, deleted again, past its window, or to restore.
	 *
	 * @param ObjectEntity          $object  The dependant as it is now.
	 * @param CascadeRestoreContext $context The root and the moment.
	 *
	 * @return CascadeVerdict The verdict.
	 */
	private function dependantVerdict(ObjectEntity $object, CascadeRestoreContext $context): CascadeVerdict {
		if ($object->isSoftDeleted() === false) {
			return new CascadeVerdict(class: CascadeRestoreService::CLASS_ALREADY, reason: 'restored or recreated since');
		}

		if ($this->timing->deletedWith(object: $object, root: $context->root) === false) {
			return new CascadeVerdict(class: CascadeRestoreService::CLASS_ALREADY, reason: 'deleted again later, by another act');
		}

		if ($this->timing->windowPassed(object: $object, now: $context->now) === true) {
			return new CascadeVerdict(class: CascadeRestoreService::CLASS_GONE, reason: 'its recovery window has passed');
		}

		return new CascadeVerdict(class: CascadeRestoreService::CLASS_RESTORE, reason: 'deleted with this object');
	}//end dependantVerdict()
}//end class
