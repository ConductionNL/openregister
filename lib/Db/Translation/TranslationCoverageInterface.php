<?php

/**
 * TranslationCoverageInterface: one role of TranslationMapperInterface.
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
use OCA\OpenRegister\Db\TranslationFilter;

/**
 * How complete the translations are: per object, the dominant source language, objects missing a language, and a filtered search.
 *
 * A role of {@see \OCA\OpenRegister\Db\TranslationMapperInterface}, which extends it.
 */
interface TranslationCoverageInterface {

	/**
	 * Per-language completeness count for a single object.
	 *
	 * Returns `[language => count]` — caller divides against the
	 * schema's translatable-property total to derive the ratio.
	 *
	 * @param string $objectUuid UUID of the object to count rows for.
	 *
	 * @return array<string, int>
	 */
	public function getCompletenessByObject(string $objectUuid): array;

	/**
	 * Per-language completeness counts for many objects, in one grouped query per 1000 uuids.
	 *
	 * Returns `[objectUuid => [language => count]]`; an object without a
	 * translated slot is absent.
	 *
	 * @param list<string> $objectUuids UUIDs of the objects to count rows for.
	 *
	 * @return array<string, array<string, int>>
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	public function getCompletenessByObjects(array $objectUuids): array;

	/**
	 * Find the most common source_language across an object's translatable
	 * properties. Used to drive the `X-Source-Language` response header.
	 *
	 * Returns null when the object has no translation rows.
	 *
	 * @param string $objectUuid UUID of the object to inspect.
	 *
	 * @return string|null Dominant source language, or null when no rows exist.
	 *
	 * @spec openspec/changes/i18n-source-of-truth/tasks.md#phase-3
	 */
	public function getDominantSourceLanguage(string $objectUuid): ?string;

	/**
	 * Find object UUIDs missing a translation in the given language for
	 * one or more properties.
	 *
	 * Finds the (uuid, property) pairs that DO have the language and subtracts
	 * them from the (uuid × property) cross-product to get the missing slots.
	 *
	 * @param LanguageCoverageCheck $check The language, the required properties and the candidate uuids.
	 *
	 * @return string[] List of object_uuids missing at least one translation
	 */
	public function findObjectsMissingLanguage(LanguageCoverageCheck $check): array;

	/**
	 * Search translations by content + optional filters.
	 *
	 * - `query`           — case-insensitive substring against `value`
	 * - `language`        — scope to a specific language (null = cross-language)
	 * - `status`          — filter by workflow status
	 * - `objectUuid`      — scope to one object
	 * - `sourceLanguage`  — scope to rows whose canonical source-of-truth
	 *                       language equals the given BCP-47 tag
	 *                       (`i18n-source-of-truth`)
	 * - `isOutOfDate`     — when true, narrows to rows in `outdated` status
	 *
	 * Uses `LOWER(value) LIKE LOWER(?)` so the query works on both
	 * Postgres and MariaDB without DB-specific FTS. tsvector
	 * optimisation is a v1.1 follow-up.
	 *
	 * @param TranslationFilter $filter The language, status, object and source-language filters.
	 * @param string|null $query Case-insensitive substring against the value column.
	 * @param int $limit Maximum number of rows to return (1..1000).
	 * @param bool $isOutOfDate When true, narrows to status='outdated'.
	 *
	 * @return Translation[]
	 *
	 * @spec openspec/changes/i18n-source-of-truth/tasks.md#phase-3
	 */
	public function search(TranslationFilter $filter, ?string $query, int $limit, bool $isOutOfDate): array;
}//end interface
