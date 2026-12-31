<?php

/**
 * OpenRegister request integer parameter
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\IRequest;

/**
 * Reads an optional integer request parameter: null when it is absent or not numeric.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class RequestIntParam {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request the parameters are read from.
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The parameter as an integer, or null when it is absent or not numeric.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return int|null The value.
	 */
	public function read(string $name): ?int {
		$value = $this->request->getParam($name);
		if ($value === null || is_numeric($value) === false) {
			return null;
		}

		return (int)$value;
	}//end read()
}//end class
