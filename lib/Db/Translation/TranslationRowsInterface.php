<?php

/**
 * TranslationRowsInterface: one role of TranslationMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Db\Translation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Translation;

use OCA\OpenRegister\Db\Translation;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationEdit;
use OCA\OpenRegister\Db\TranslationSlot;
use OCP\AppFramework\Db\Entity;

/**
 * Read and write the translation rows of one object: find, upsert, mark derived rows outdated, delete.
 *
 * A role of {@see \OCA\OpenRegister\Db\TranslationMapperInterface}, which extends it.
 */
interface TranslationRowsInterface {

	/**
	 * Find all translations for one object — all properties, all languages.
	 *
	 * @param string $objectUuid UUID of the object to look up.
	 *
	 * @return Translation[]
	 */
	public function findByObject(string $objectUuid): array;

	/**
	 * Find a single translation slot by its natural key.
	 *
	 * @param TranslationSlot $slot The object, property and language.
	 *
	 * @return Translation|null Matching row, or null when not found.
	 */
	public function findOne(TranslationSlot $slot): ?Translation;

	/**
	 * UPSERT a translation slot. Returns the persisted entity.
	 *
	 * Slot key is `(object_uuid, property, language)`. When updating
	 * an existing slot, status defaults to retaining the previous
	 * status unless the edit carries a non-null override.
	 *
	 * @param TranslationSlot $slot The object, property and language of the slot.
	 * @param TranslationEdit $edit The value, status, translator and source language to write.
	 *
	 * @return Translation Persisted translation row.
	 */
	public function upsert(TranslationSlot $slot, TranslationEdit $edit): Translation;

	/**
	 * Flip every non-source-language row for one (object, property) to outdated.
	 *
	 * Targets every row WHERE `object_uuid = $objectUuid AND property = $property
	 * AND language != $sourceLanguage AND status IN (approved,
	 * human_reviewed, machine_translated)`. Rows already in `outdated` or
	 * `draft` are not re-flipped.
	 *
	 * @param TranslationSlot $source The object, the property and its source language (never flipped).
	 *
	 * @return int Number of rows transitioned to `outdated`.
	 *
	 * @spec openspec/changes/i18n-source-of-truth/tasks.md#phase-2
	 */
	public function markDerivedOutdated(TranslationSlot $source): int;

	/**
	 * Delete one translation row (QBMapper).
	 *
	 * @param Translation $entity The row to delete.
	 *
	 * @return Translation The deleted row.
	 */
	public function delete(Entity $entity): Entity;

	/**
	 * Delete every row for an object — called on object delete.
	 *
	 * @param string $objectUuid UUID of the object whose rows should be removed.
	 *
	 * @return int Number of rows deleted.
	 */
	public function deleteByObject(string $objectUuid): int;
}//end interface
