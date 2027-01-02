<?php

/**
 * BaseColumnLink: the table a base link column points at, and how many rows a row may link to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

/**
 * Where a link column of a base table points: the linked table's name, and whether a row may link to several rows.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-a-whole-base-from-another-product-is-imported-as-one-job-req-ipc-006
 */
final class BaseColumnLink {

	/**
	 * Constructor.
	 *
	 * @param string|null $table    The name of the linked table; null when the source does not name it.
	 * @param bool        $multiple Whether a row may link to several rows.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) A value object's facts, not behaviour switches.
	 */
	public function __construct(
		public readonly ?string $table,
		public readonly bool $multiple=true,
	) {
	}//end __construct()
}//end class
