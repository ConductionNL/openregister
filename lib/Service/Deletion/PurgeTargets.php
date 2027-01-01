<?php

/**
 * Where a purge reads the bin and deletes a row
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use OCA\OpenRegister\Db\MagicMapperInterface;

/**
 * The object tables a purge reads the deleted rows from and deletes them in, and the guard that decides per row.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
 */
final class PurgeTargets {
	/**
	 * Constructor.
	 *
	 * @param MagicMapperInterface $objects Reads the deleted rows and deletes a purged one.
	 * @param PurgeGuard           $guard   The retention clocks, the legal hold and the schemas.
	 */
	public function __construct(
		public readonly MagicMapperInterface $objects,
		public readonly PurgeGuard $guard,
	) {
	}//end __construct()
}//end class
