<?php

/**
 * OpenRegister UnsupportedFeatureException.
 *
 * A feature of SPARQL the endpoint does not run, found before any planning.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Parser
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Parser;

use InvalidArgumentException;

/**
 * The `unsupported_feature` refusal (REQ-SPQ-004), naming the feature.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.3
 */
final class UnsupportedFeatureException extends InvalidArgumentException {
	/**
	 * Build the refusal for one feature.
	 *
	 * @param string $feature The feature's name, as SPARQL spells it (`LOAD`, `REGEX`).
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.3
	 */
	public function __construct(public readonly string $feature) {
		parent::__construct(message: sprintf('unsupported_feature: %s', $feature));
	}//end __construct()
}//end class
