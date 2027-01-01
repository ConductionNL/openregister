<?php

/**
 * OpenRegister QueriedSchema
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * The schema a query runs against, and the register a `$ref` slug in its
 * `_ref` blocks resolves among first. Either may be absent.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class QueriedSchema
{
	/**
	 * The queried schema and its register.
	 *
	 * @param Schema|null   $schema   The schema being queried.
	 * @param Register|null $register The register the query runs in.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		public readonly ?Schema $schema,
		public readonly ?Register $register = null,
	) {
	}//end __construct()
}//end class
