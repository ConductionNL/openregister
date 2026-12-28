<?php

/**
 * OpenRegister register flow stores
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
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * The canonical flow store and the object operations that read the register-authored flows.
 *
 * @spec exclude Constructor bundle for the MigrateRegisterFlowsToTable repair step, no behaviour of its own.
 */
final class RegisterFlowStores {
	/**
	 * Bundle the two.
	 *
	 * @param FlowMapperInterface       $flowMapper    Writes into the canonical flow store.
	 * @param ObjectOperationsInterface $objectService Reads the register-authored flows.
	 *
	 * @spec exclude Constructor bundle for the MigrateRegisterFlowsToTable repair step, no behaviour of its own.
	 */
	public function __construct(
		public readonly FlowMapperInterface $flowMapper,
		public readonly ObjectOperationsInterface $objectService,
	) {
	}//end __construct()
}//end class
