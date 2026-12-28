<?php

/**
 * OpenRegister DbalRead
 *
 * One read on an external table: the operation it is logged as, and how its statement is built.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use Closure;

/**
 * A read's operation name (`find`, `findAll` or `count`) and the builder of its statement.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
final readonly class DbalRead {
	/**
	 * Constructor.
	 *
	 * @param string  $operation The operation named in the log line: `find`, `findAll` or `count`.
	 * @param Closure $statement Builds the statement.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function __construct(
		public string $operation,
		public Closure $statement,
	) {
	}//end __construct()
}//end class
