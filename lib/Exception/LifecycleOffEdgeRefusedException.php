<?php

/**
 * OpenRegister LifecycleOffEdgeRefusedException
 *
 * Raised when a move off the declared transitions is refused.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Exception
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

use RuntimeException;

/**
 * A move off the declared transitions that LifecycleOffEdgeMove would not make.
 *
 * A refusal like any other lifecycle refusal (a `RuntimeException`), with the
 * stable code `lifecycle-off-edge-refused` as its message prefix and the
 * reason after it, so a caller can show the reason without parsing.
 */
class LifecycleOffEdgeRefusedException extends RuntimeException {

	public const CODE = 'lifecycle-off-edge-refused';

	/**
	 * Build the refusal with its reason.
	 *
	 * @param string $reason Why the move was refused, in plain words.
	 */
	public function __construct(private readonly string $reason) {
		parent::__construct(message: self::CODE.': '.$reason);
	}//end __construct()

	/**
	 * Why the move was refused, without the code.
	 *
	 * @return string The reason.
	 */
	public function reason(): string {
		return $this->reason;
	}//end reason()
}//end class
