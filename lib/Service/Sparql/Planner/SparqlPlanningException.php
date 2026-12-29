<?php

/**
 * OpenRegister SparqlPlanningException
 *
 * A query the planner refuses, with its protocol error code.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Planner;

use RuntimeException;

/**
 * A query the planner refuses: `unsupported_feature` for a node whose engine extension has not
 * landed, `unknown_graph` for a dataset IRI that names no register the caller may query.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */
final class SparqlPlanningException extends RuntimeException {

	public const UNSUPPORTED_FEATURE = 'unsupported_feature';

	public const UNKNOWN_GRAPH = 'unknown_graph';

	/**
	 * Create the refusal.
	 *
	 * @param string $errorCode The protocol error code.
	 * @param string $detail    What was refused.
	 */
	public function __construct(
		public readonly string $errorCode,
		string $detail,
	) {
		parent::__construct(message: $errorCode.': '.$detail);
	}//end __construct()

}//end class
