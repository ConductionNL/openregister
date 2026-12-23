<?php

/**
 * OrphanSharedDataCheck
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

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Service\DeclaredRow;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\SharedMasterDataService;
use Psr\Container\ContainerInterface;

/**
 * The shared-master-data question of orphan cleanup: whether the caller's
 * organisations hold the register and schema, not merely consume them.
 *
 * The organisation boundary answers a read question and lets a consumer of shared
 * master data through, so the write question is asked here.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
final class OrphanSharedDataCheck {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the shared-data and organisation services lazily.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Whether the caller's organisations hold the register and schema.
	 *
	 * @param RegisterSchema $table The row's register and schema.
	 *
	 * @return bool
	 *
	 * @throws \Throwable When the caller only consumes either, or a service is missing.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function mayWrite(RegisterSchema $table): bool {
		$shared = $this->container->get(SharedMasterDataService::class);
		$organisations = $this->container->get(OrganisationServiceInterface::class)->getUserActiveOrganisations();
		$shared->assertWritable(
			row: new DeclaredRow(table: SharedMasterDataService::REGISTERS, id: $table->register->getId()),
			activeOrgUuids: $organisations
		);
		$shared->assertWritable(
			row: new DeclaredRow(table: SharedMasterDataService::SCHEMAS, id: $table->schema->getId()),
			activeOrgUuids: $organisations
		);

		return true;
	}//end mayWrite()
}//end class
