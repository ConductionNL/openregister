<?php

/**
 * OpenRegister phantom flow sources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair\Support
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

namespace OCA\OpenRegister\Repair\Support;

use OCA\OpenRegister\Repair\MigratedFlowOrigins;

/**
 * The flow tables and the origin tracer the phantom-flow purge decides with.
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */
final readonly class PhantomFlowSources {
	/**
	 * Bundle the collaborators.
	 *
	 * @param PhantomFlowStores   $stores  The flow and flow run tables.
	 * @param MigratedFlowOrigins $origins Traces a row back to the object (and its schema) it was copied from.
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	public function __construct(
		public PhantomFlowStores $stores,
		public MigratedFlowOrigins $origins,
	) {
	}//end __construct()
}//end class
