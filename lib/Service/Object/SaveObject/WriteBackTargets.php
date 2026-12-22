<?php

/**
 * The targets an inverse write-back writes the source onto.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Object\SaveObjectWriterInterface;

/**
 * For {@see InverseWriteBack}: which identifiers in a property are targets, and saving one
 * target with the source added to its inverse property.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class WriteBackTargets {

	/**
	 * Constructor.
	 *
	 * @param SaveObjectWriterInterface $saver Saves a target.
	 */
	public function __construct(
		private readonly SaveObjectWriterInterface $saver,
	) {
	}//end __construct()

	/**
	 * The target identifiers of a write-back value that are object identifiers.
	 *
	 * Supports standard UUIDs, UUIDs without dashes, prefixed UUIDs, and numeric IDs.
	 *
	 * @param mixed $targets One identifier or a list of them.
	 *
	 * @return array The valid identifiers, keys kept.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function ids(mixed $targets): array {
		if (is_array($targets) === false) {
			$targets = [$targets];
		}

		$item = new CascadeItem();

		return array_filter(
			$targets,
			fn ($id) => empty($id) === false && is_string($id) === true && trim($id) !== ''
				&& $item->isObjectIdentifier(value: $id) === true
		);
	}//end ids()

	/**
	 * Save a target by its own uuid, with the source in its inverse property.
	 *
	 * @param ObjectEntity $target The target.
	 * @param array        $link   The inverse relation.
	 *
	 * @return void
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function save(ObjectEntity $target, array $link): void {
		$this->saver->saveObject(
			data: array_replace($target->getObject(), [$link['inverseProperty'] => self::withSource(target: $target, link: $link)]),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $link['register'], schema: $link['schema']), uuid: $target->getUuid())
		);
	}//end save()

	/**
	 * A target's inverse property as a list that holds the source.
	 *
	 * @param ObjectEntity $target The target.
	 * @param array        $link   The inverse relation.
	 *
	 * @return array The inverse property's new value.
	 */
	private static function withSource(ObjectEntity $target, array $link): array {
		$inverse = ($target->getObject()[$link['inverseProperty']] ?? []);
		if (is_array($inverse) === false) {
			$inverse = [$inverse];
		}

		if (in_array($link['source'], $inverse, true) === false) {
			$inverse[] = $link['source'];
		}

		return $inverse;
	}//end withSource()
}//end class
