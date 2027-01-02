<?php

/**
 * OpenRegister ObjectFindRequest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Value object of the ObjectService::find() facade; read behaviour owned by object-interactions.
 */

namespace OCA\OpenRegister\Service\Object;

/**
 * What one ObjectService::find() call asks for: the identifier and how to retrieve it.
 *
 * @spec exclude Value object of the ObjectService::find() facade; read behaviour owned by object-interactions.
 */
final class ObjectFindRequest {

	/**
	 * Whether to apply RBAC checks.
	 *
	 * @var bool
	 */
	public readonly bool $rbac;

	/**
	 * Whether to apply multitenancy filtering.
	 *
	 * @var bool
	 */
	public readonly bool $multitenancy;

	/**
	 * Whether this read is worth an audit-trail row.
	 *
	 * @var bool
	 */
	public readonly bool $audit;

	/**
	 * Whether a uuid that misses in the schema is looked for in the register.
	 *
	 * @var bool
	 */
	public readonly bool $retryWithoutSchema;

	/**
	 * Constructor.
	 *
	 * @param int|string       $id     The object ID or UUID.
	 * @param array|null       $extend Properties to extend the object with.
	 * @param bool             $files  Whether to include file information.
	 * @param ObjectReadChecks $checks The RBAC, multitenancy, audit and retry flags of the read.
	 *
	 * @spec exclude Value object of the ObjectService::find() facade; read behaviour owned by object-interactions.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Value object: each flag is a named readonly field, the remedy this rule asks for.
	 */
	public function __construct(
		public readonly int|string $id,
		public readonly ?array $extend,
		public readonly bool $files,
		ObjectReadChecks $checks,
	) {
		$this->rbac               = $checks->rbac;
		$this->multitenancy       = $checks->multitenancy;
		$this->audit              = $checks->audit;
		$this->retryWithoutSchema = $checks->retryWithoutSchema;
	}//end __construct()
}//end class
