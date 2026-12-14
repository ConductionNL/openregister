<?php
/**
 * TranslationRowStatusBatchInterface: the stored translations' statuses of many objects in one language.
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

/**
 * Reads the workflow statuses of the stored translations of a page of objects in one go.
 *
 * The object render (Core) asks it once per list page when the caller asks for
 * the language meta, instead of one status read per row and property.
 */
interface TranslationRowStatusBatchInterface extends TranslationRowStatusInterface {

	/**
	 * The workflow status of every stored translation of the objects in one language.
	 *
	 * @param array<int, string> $objectUuids The object uuids.
	 * @param string             $language    The language.
	 *
	 * @return array<string, array<string, string>> Status (draft without one) by uuid and property; no row, no entry.
	 *
	 * @spec openspec/specs/i18n-source-of-truth/spec.md
	 */
	public function rowStatusesFor(array $objectUuids, string $language): array;
}//end interface
