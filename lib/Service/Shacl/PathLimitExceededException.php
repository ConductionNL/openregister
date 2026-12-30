<?php

/**
 * OpenRegister PathLimitExceededException
 *
 * A property path reached more value nodes, or visited more nodes, than the
 * evaluation limits allow.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;

use RuntimeException;

/**
 * Thrown when a path evaluation trips a cap of REQ-SHV-015.
 *
 * The limits fail closed: the evaluator turns this into a refusal
 * `shacl_limits_exceeded` in enforce mode and a violation otherwise, never
 * into a silent pass.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-evaluation-limits-fail-closed-req-shv-015
 */
class PathLimitExceededException extends RuntimeException {

	/**
	 * The error code a refused write carries.
	 */
	public const ERROR_CODE = 'shacl_limits_exceeded';

	/**
	 * Constructor.
	 *
	 * @param string $limit Which limit was reached, for example "path visits".
	 * @param int    $cap   The cap.
	 */
	public function __construct(
		public readonly string $limit,
		public readonly int $cap,
	) {
		parent::__construct(message: 'The SHACL evaluation stopped at the limit of '.$cap.' '.$limit.'.');
	}//end __construct()
}//end class
