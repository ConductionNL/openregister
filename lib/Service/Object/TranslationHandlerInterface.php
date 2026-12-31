<?php

/**
 * TranslationHandlerInterface: what callers outside the Service component ask of TranslationHandler.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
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

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\TranslationTargetConflictException;

/**
 * The translation operations callers outside the handler use: which properties
 * of a schema are translatable, resolving them for a reader, the translated
 * object name, and normalising them on save.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
interface TranslationHandlerInterface {

	/**
	 * Get the list of translatable property names from a schema.
	 *
	 * @param Schema $schema The schema to inspect
	 *
	 * @return string[] Array of translatable property names
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function getTranslatableProperties(Schema $schema): array;

	/**
	 * Resolve translatable properties in object data for rendering.
	 *
	 * Returns the full language object when all translations are requested,
	 * otherwise the value in the best matching language, falling back to the
	 * register's default language.
	 *
	 * @param array            $objectData The object data array
	 * @param TranslationScope $scope      The schema for property definitions and the register for language configuration
	 *
	 * @return array The object data with resolved translations
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function resolveTranslationsForRender(array $objectData, TranslationScope $scope): array;

	/**
	 * The object name in the reader's language, when the stored name came from a translatable property.
	 *
	 * @param array       $stored   The object data before translation, with its language maps.
	 * @param array       $resolved The same data after resolveTranslationsForRender().
	 * @param Schema      $schema   The object's schema.
	 * @param string|null $name     The stored object name.
	 *
	 * @return string|null The translated name, or null when the stored name stays.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function translatedName(array $stored, array $resolved, Schema $schema, ?string $name): ?string;

	/**
	 * Normalise translatable properties in incoming object data before it is saved.
	 *
	 * @param array            $objectData The incoming object data.
	 * @param TranslationScope $scope      The schema for property definitions and the register for language configuration.
	 * @param array            $stored     The stored object's data when a save with a target language updates an
	 *                                     existing object.
	 *
	 * @return array The normalized object data with translations wrapped correctly.
	 *
	 * @throws TranslationTargetConflictException When a full language-keyed body is
	 *                                            paired with `X-Translation-Target-Language`.
	 *
	 * @spec openspec/specs/i18n-api-language-negotiation/spec.md#requirement-the-write-side-x-translation-target-language-header-must-be-honoured-on-postputpatch
	 */
	public function normalizeTranslationsForSave(array $objectData, TranslationScope $scope, array $stored=[]): array;
}//end interface
