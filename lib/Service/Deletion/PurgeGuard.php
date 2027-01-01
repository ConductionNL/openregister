<?php

/**
 * What decides whether an expired row may go, and which schema scopes it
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

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RetentionClockRefusalInterface;

/**
 * The retention clocks and legal hold a purge asks, and the schemas it resolves.
 *
 * The purge is the system acting on the instance's own retention policy, so it
 * asks the clocks and the legal hold, not a caller's destroy right: a cron run
 * has no session, and the destroy right refuses every caller without one.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
 */
final class PurgeGuard {
	/**
	 * Constructor.
	 *
	 * @param RetentionClockRefusalInterface $clocks  The legal hold and the retention clocks.
	 * @param SchemaMapperInterface|null     $schemas Resolves a row's schema for the scope.
	 */
	public function __construct(
		public readonly RetentionClockRefusalInterface $clocks,
		public readonly ?SchemaMapperInterface $schemas = null,
	) {
	}//end __construct()
}//end class
