<?php

/**
 * Builds the items of a cascade restore plan from what the caller may see and write.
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

/**
 * Turns a verdict on an object into the item the plan shows.
 *
 * The subject's schema name and visibility come from the caller's rights; an
 * item the caller may not update becomes `forbidden` and hides its subject.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class CascadeItemFactory {
	/**
	 * Constructor.
	 *
	 * @param DeletedObjectAuthorizerInterface $authorizer The caller's rights on each object.
	 */
	public function __construct(
		private readonly DeletedObjectAuthorizerInterface $authorizer,
	) {
	}//end __construct()

	/**
	 * An item for an object with a verdict.
	 *
	 * @param ObjectEntity   $object  The object as it is now.
	 * @param CascadeVerdict $verdict Its class, reason and, for a relink, the reference.
	 *
	 * @return CascadeRestoreItem The item.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function item(ObjectEntity $object, CascadeVerdict $verdict): CascadeRestoreItem {
		return new CascadeRestoreItem(
			class: $verdict->class,
			reason: $verdict->reason,
			subject: $this->subjectOf(object: $object),
			relink: new CascadeRelink(
				property: $verdict->property,
				relinkTo: $verdict->relinkTo,
				register: $object->getRegister(),
				schemaRef: $object->getSchema()
			)
		);
	}//end item()

	/**
	 * An item for an object with only a class and a reason.
	 *
	 * @param ObjectEntity $object The object as it is now.
	 * @param string       $class  One of {@see CascadeRestoreService::CLASSES}.
	 * @param string       $reason Why it is in that class.
	 *
	 * @return CascadeRestoreItem The item.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function judged(ObjectEntity $object, string $class, string $reason): CascadeRestoreItem {
		return $this->item(object: $object, verdict: new CascadeVerdict(class: $class, reason: $reason));
	}//end judged()

	/**
	 * An item for an object that no longer exists at all.
	 *
	 * @param string      $uuid   The object the audit row names.
	 * @param string|null $schema The schema the audit row names.
	 *
	 * @return CascadeRestoreItem A `gone` item.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function destroyed(string $uuid, ?string $schema): CascadeRestoreItem {
		return new CascadeRestoreItem(
			class: CascadeRestoreService::CLASS_GONE,
			reason: 'destroyed',
			subject: new CascadeRestoreSubject(uuid: $uuid, schema: $schema)
		);
	}//end destroyed()

	/**
	 * The item itself when the caller may update the object, else a `forbidden` one.
	 *
	 * @param CascadeRestoreItem $item   The item the verdict gave.
	 * @param ObjectEntity       $object The object it is about.
	 *
	 * @return CascadeRestoreItem The item, or a forbidden one that hides its subject.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function writable(CascadeRestoreItem $item, ObjectEntity $object): CascadeRestoreItem {
		if ($this->authorizer->userMayActOnDeletedObject(object: $object, action: 'update') === true) {
			return $item;
		}

		return new CascadeRestoreItem(
			class: CascadeRestoreService::CLASS_FORBIDDEN,
			reason: 'you may not update it',
			subject: new CascadeRestoreSubject(uuid: $item->subject->uuid, schema: $item->subject->schema, visible: false)
		);
	}//end writable()

	/**
	 * The subject of an item: its UUID, its schema name and whether the caller may read it.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return CascadeRestoreSubject The subject.
	 */
	private function subjectOf(ObjectEntity $object): CascadeRestoreSubject {
		$schema = $this->authorizer->resolveSchema(object: $object);
		$name   = null;
		if ($schema !== null) {
			$name = (string)($schema->getSlug() ?? $schema->getId());
		} else if ($object->getSchema() !== null) {
			$name = (string)$object->getSchema();
		}

		return new CascadeRestoreSubject(
			uuid: (string)$object->getUuid(),
			schema: $name,
			visible: $this->authorizer->userMayActOnDeletedObject(object: $object, action: 'read')
		);
	}//end subjectOf()
}//end class
