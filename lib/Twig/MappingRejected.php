<?php

/**
 * A mapping rejected its item on purpose, with a reason.
 *
 * Thrown by the mapping function `fail(reason)`. The mapping engine turns it into
 * a result that carries `_rejected: {reason}` instead of an error, so a refused
 * item is an outcome the caller can act on (a contract's last error, a
 * needs-review state) rather than a broken run.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Twig
 * @package  OCA\OpenRegister\Twig
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Twig;

use RuntimeException;
use Throwable;

/**
 * The item was refused by the mapping, for the given reason.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
 */
class MappingRejected extends RuntimeException {

	/**
	 * Constructor.
	 *
	 * @param string $reason Why the mapping refused the item.
	 */
	public function __construct(public readonly string $reason) {
		parent::__construct(message: 'Mapping rejected the item: ' . $reason);
	}//end __construct()

	/**
	 * The rejection behind an error, when there is one.
	 *
	 * Twig wraps an exception thrown by a template function in its own runtime error.
	 *
	 * @param Throwable $error The error.
	 *
	 * @return self|null The rejection.
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-mapping-engine-traps/specs/flow-mapping/spec.md
	 */
	public static function foundIn(Throwable $error): ?self {
		for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
			if ($cause instanceof self) {
				return $cause;
			}
		}

		return null;
	}//end foundIn()
}//end class
