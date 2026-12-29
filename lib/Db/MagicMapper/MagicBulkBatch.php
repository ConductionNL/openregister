<?php

/**
 * One bulk preparation run: the table its rows belong to and the clock they share.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\RegisterSchema;

/**
 * What {@see MagicBulkRowPreparer} hands each row of a batch: the register and
 * schema the rows belong to, and the one clock (`Y-m-d H:i:s`) every row of the
 * batch carries as `_updated`.
 *
 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
 */
final class MagicBulkBatch {

	/**
	 * Build a batch.
	 *
	 * @param RegisterSchema $table The register and schema the rows belong to.
	 * @param string         $now   The batch clock, as `Y-m-d H:i:s`.
	 */
	public function __construct(
		public readonly RegisterSchema $table,
		public readonly string $now,
	) {
	}//end __construct()
}//end class
