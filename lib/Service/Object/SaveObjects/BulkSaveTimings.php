<?php

/**
 * OpenRegister BulkSaveTimings
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObjects
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

namespace OCA\OpenRegister\Service\Object\SaveObjects;

/**
 * The timings of one SaveObjects::saveObjects() call, for its statistics.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class BulkSaveTimings {

	/**
	 * When the run started, in microtime seconds.
	 *
	 * @var float
	 */
	public float $startTime = 0.0;

	/**
	 * How long the bulk safeguards took, in milliseconds.
	 *
	 * @var float
	 */
	public float $safeguardMs = 0.0;

	/**
	 * How long the preparation took, in milliseconds.
	 *
	 * @var float
	 */
	public float $prepareMs = 0.0;
}//end class
