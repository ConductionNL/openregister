<?php

/**
 * OpenRegister UnsupportedPatternException
 *
 * An `sh:pattern` that PCRE cannot express the way XPath means it.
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

use InvalidArgumentException;

/**
 * Thrown when an XPath regular expression cannot be translated to PCRE.
 *
 * The attach step turns it into a 422 `shapes_unsupported_pattern` naming the
 * shape and the pattern, so a pattern is refused when shapes are attached and
 * never when an object is written.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.5
 */
class UnsupportedPatternException extends InvalidArgumentException {

	/**
	 * The error code the attach response carries.
	 */
	public const ERROR_CODE = 'shapes_unsupported_pattern';

	/**
	 * Constructor.
	 *
	 * @param string $pattern The pattern as the shape declares it.
	 * @param string $reason  Why it cannot be translated.
	 */
	public function __construct(
		public readonly string $pattern,
		public readonly string $reason,
	) {
		parent::__construct(message: 'The pattern "'.$pattern.'" cannot be used: '.$reason.'.');
	}//end __construct()
}//end class
