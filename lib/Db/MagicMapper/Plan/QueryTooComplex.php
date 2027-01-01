<?php

/**
 * QueryTooComplex: a plan asks for more than the engine's caps allow.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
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

namespace OCA\OpenRegister\Db\MagicMapper\Plan;

/**
 * Thrown when a plan exceeds a cap of the engine, such as the number of unpivoted columns.
 *
 * The message starts with the error code `query_too_complex`, which the SPARQL adapter
 * reports to the caller.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-D.2
 */
final class QueryTooComplex extends \RuntimeException {

	/**
	 * The error code the adapter reports.
	 */
	public const CODE = 'query_too_complex';

	/**
	 * Build the exception with the code in front of the reason.
	 *
	 * @param string $reason What exceeded which cap.
	 */
	public function __construct(string $reason) {
		parent::__construct(message: self::CODE.': '.$reason);
	}//end __construct()
}//end class
