<?php
/**
 * ConfigurationCountInterface: how many configurations the reader may read.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Search;

/**
 * Counts configurations.
 *
 * A report (Search) asks; the configuration mapper (Configuration) answers and is bound to
 * this contract, so Search does not reach up into the Configuration area.
 */
interface ConfigurationCountInterface {

	/**
	 * The number of configurations the current reader may read, scoped to the active
	 * organisation as the configuration list is.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/report-entity-counts-source/specs/rapportage-bi-export/spec.md
	 */
	public function countReadable(): int;
}//end interface
