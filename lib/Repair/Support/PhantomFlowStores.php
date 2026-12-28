<?php

/**
 * OpenRegister phantom flow stores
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

use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowRunMapperInterface;

/**
 * The flow table and the flow run table the phantom-flow purge reads.
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */
final readonly class PhantomFlowStores {
	/**
	 * Bundle the collaborators.
	 *
	 * @param FlowMapperInterface    $flowMapper    Reads and removes rows in the flow table.
	 * @param FlowRunMapperInterface $flowRunMapper Proves a row has never been dispatched.
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	public function __construct(
		public FlowMapperInterface $flowMapper,
		public FlowRunMapperInterface $flowRunMapper,
	) {
	}//end __construct()
}//end class
