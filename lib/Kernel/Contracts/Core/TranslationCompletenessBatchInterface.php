<?php
/**
 * TranslationCompletenessBatchInterface: the completeness of a page of objects in one ask.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\Schema;

/**
 * Reports the per-language translation completeness of many objects of one schema at once.
 *
 * Optional beside TranslationCompletenessInterface: a list render asks it once per
 * schema on the page instead of once per row, and asks per row when the bound
 * completeness service does not implement it. Each answer equals what
 * completenessForObject() answers for that object.
 */
interface TranslationCompletenessBatchInterface extends TranslationCompletenessInterface {

	/**
	 * The completeness ratio per language for each object, keyed by uuid.
	 *
	 * Every asked uuid is a key; an object without translated slots (or a schema
	 * without translatable properties) maps to an empty array.
	 *
	 * @param list<string> $objectUuids The objects' uuids.
	 * @param Schema       $schema      Their schema, which names the translatable properties.
	 *
	 * @return array<string, array<string, array{translated: int, total: int, ratio: float}>> Per uuid, counts and ratio per language.
	 *
	 * @spec openspec/specs/register-i18n/spec.md
	 */
	public function completenessForObjects(array $objectUuids, Schema $schema): array;
}//end interface
