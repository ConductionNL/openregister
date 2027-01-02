<?php

/**
 * OpenRegister RefusalAnswer
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

/**
 * How a rule refusal is answered: the HTTP status and the context the caller needs to act.
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */
final readonly class RefusalAnswer {
	/**
	 * The answer.
	 *
	 * @param int                  $statusCode The HTTP status the caller should answer with.
	 * @param array<string, mixed> $context    Anything else the caller needs to act.
	 */
	public function __construct(
		public int $statusCode=403,
		public array $context=[],
	) {
	}//end __construct()
}//end class
