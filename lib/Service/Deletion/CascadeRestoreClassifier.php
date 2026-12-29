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

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AuditRecordInterface;
use Throwable;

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
	 * Constructor.
	 *
	 * @param DeletedObjectAuthorizerInterface $authorizer The caller's rights on each object.
	 * @param DeletionWindowService            $windows    The recovery window of each dependant.
	 */
	public function __construct(
		private readonly DeletedObjectAuthorizerInterface $authorizer,
		private readonly DeletionWindowService $windows,
	) {
		$this->verdicts = new CascadeSurvivorVerdicts();
		$this->items    = new CascadeItemFactory(authorizer: $authorizer);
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
	 * Whether a dependant's deletion belongs to the root's: within the cascade span before it.
	 *
	 * Without a timestamp on either side the row is the only evidence, so it counts.
	 *
	 * @param ObjectEntity $object The dependant.
	 * @param ObjectEntity $root   The deleted root.
	 *
	 * @return bool True when it was deleted in the same act.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public static function deletedWith(ObjectEntity $object, ObjectEntity $root): bool {
		$dependantAt = self::deletedAt(object: $object);
		$rootAt      = self::deletedAt(object: $root);
		if ($dependantAt === null || $rootAt === null) {
			return true;
		}

		$offset = ($rootAt->getTimestamp() - $dependantAt->getTimestamp());

		return $offset >= -1 && $offset <= CascadeRestoreService::CASCADE_SPAN_SECONDS;
	}//end deletedWith()

	/**
	 * Classify a dependant the delete soft-deleted.
	 *
	 * @param ObjectEntity          $object  The dependant as it is now.
	 * @param CascadeRestoreContext $context The root and the moment.
	 *
	 * @return CascadeRestoreItem The item.
	 */
	private function classifyDependant(ObjectEntity $object, CascadeRestoreContext $context): CascadeRestoreItem {
		if ($object->isSoftDeleted() === false) {
			return $this->items->item(object: $object, verdict: new CascadeVerdict(class: CascadeRestoreService::CLASS_ALREADY, reason: 'restored or recreated since'));
		}

		if (self::deletedWith(object: $object, root: $context->root) === false) {
			return $this->items->item(object: $object, verdict: new CascadeVerdict(class: CascadeRestoreService::CLASS_ALREADY, reason: 'deleted again later, by another act'));
		}

		if ($this->windowPassed(object: $object, now: $context->now) === true) {
			return $this->items->item(object: $object, verdict: new CascadeVerdict(class: CascadeRestoreService::CLASS_GONE, reason: 'its recovery window has passed'));
		}

		$item = $this->items->item(object: $object, verdict: new CascadeVerdict(class: CascadeRestoreService::CLASS_RESTORE, reason: 'deleted with this object'));

		return $this->items->writable(item: $item, object: $object);
	}//end classifyDependant()

	/**
	 * Whether the dependant's recovery window has closed.
	 *
	 * @param ObjectEntity      $object The dependant.
	 * @param DateTimeImmutable $now    The moment of judgement.
	 *
	 * @return bool True when it may be destroyed already.
	 */
	private function windowPassed(ObjectEntity $object, DateTimeImmutable $now): bool {
		$window = $this->windows->windowOf(
			query: new DeletionWindowQuery(object: $object, schema: $this->authorizer->resolveSchema(object: $object), now: $now)
		);

		return $window !== null && $window->destroyableFrom() <= $now;
	}//end windowPassed()

	/**
	 * When an object was soft-deleted, from its deletion stamp.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return DateTimeImmutable|null The moment, or null without a readable stamp.
	 */
	private static function deletedAt(ObjectEntity $object): ?DateTimeImmutable {
		$value = (($object->getDeleted() ?? [])['deletedAt'] ?? null);
		if (is_string($value) === false || $value === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable $e) {
			return null;
		}
	}//end deletedAt()
}//end class
