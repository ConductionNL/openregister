<?php

/**
 * OpenRegister ObjectReadChecks
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Read flags of the ObjectService::find() facade; read behaviour owned by object-interactions.
 */

namespace OCA\OpenRegister\Service\Object;

/**
 * The checks one object read applies: RBAC, multitenancy, whether it is audited, and the register-wide retry.
 *
 * @spec exclude Read flags of the ObjectService::find() facade; read behaviour owned by object-interactions.
 */
final class ObjectReadChecks {

	/**
	 * Constructor.
	 *
	 * @param bool $rbac               Whether to apply RBAC checks.
	 * @param bool $multitenancy       Whether to apply multitenancy filtering.
	 * @param bool $audit              Whether this read is worth an audit-trail row.
	 * @param bool $retryWithoutSchema Whether a uuid that misses in the schema is looked for in the register.
	 *
	 * @spec exclude Read flags of the ObjectService::find() facade; read behaviour owned by object-interactions.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Value object: each flag is a named readonly field, the remedy this rule asks for.
	 */
	public function __construct(
		public readonly bool $rbac,
		public readonly bool $multitenancy,
		public readonly bool $audit,
		public readonly bool $retryWithoutSchema=true,
	) {
	}//end __construct()
}//end class
