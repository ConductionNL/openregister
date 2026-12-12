<?php

/**
 * ExternalRegisterLookupAccess — what the external-register lookup asks before it reads.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaReadCheckInterface;
use Psr\Log\LoggerInterface;

/**
 * The collaborators {@see ExternalRegisterLookup} resolves a readable schema
 * with: the register and the schema, the caller's read right on it, and the
 * log of a lookup that could not be resolved.
 *
 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
 */
final class ExternalRegisterLookupAccess {
	/**
	 * Bundle the collaborators.
	 *
	 * @param RegisterMapperInterface  $registers   Resolves the register.
	 * @param SchemaMapperInterface    $schemas     Resolves the sourced schema.
	 * @param SchemaReadCheckInterface $permissions The caller's read right on the schema.
	 * @param LoggerInterface          $logger      Logs a lookup that could not be resolved.
	 *
	 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
	 */
	public function __construct(
		public readonly RegisterMapperInterface $registers,
		public readonly SchemaMapperInterface $schemas,
		public readonly SchemaReadCheckInterface $permissions,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
