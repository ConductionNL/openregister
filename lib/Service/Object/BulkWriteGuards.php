<?php

/**
 * BulkWriteGuards
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Core\CurrentFlowRunInterface;
use OCA\OpenRegister\Service\Object\SaveObjects\BulkObjectQuota;

/**
 * The two per-write guards of a bulk save: which flow run is writing, and the
 * per-organisation cap on creates.
 *
 * Each one is optional: a hand-built fixture leaves it out, and the container
 * always supplies it.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final readonly class BulkWriteGuards {

	/**
	 * Constructor.
	 *
	 * @param CurrentFlowRunInterface|null $runContext Which flow run is writing, so a lock a run took admits that run.
	 * @param BulkObjectQuota|null         $quota      Holds the bulk creates to a schema's per-organisation cap.
	 */
	public function __construct(
		public CurrentFlowRunInterface|null $runContext = null,
		public BulkObjectQuota|null $quota = null,
	) {
	}//end __construct()
}//end class
