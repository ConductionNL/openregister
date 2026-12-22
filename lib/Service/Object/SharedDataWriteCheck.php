<?php

/**
 * SharedDataWriteCheck: whether the caller's organisations may write the shared master data a table sits on.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Service\DeclaredRow;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\SharedMasterDataService;
use Psr\Container\ContainerInterface;

/**
 * Refuses (by throwing) a write to a register or schema that is shared master data of another organisation.
 */
class SharedDataWriteCheck {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface|null $container Resolves the shared-data and organisation services lazily.
	 */
	public function __construct(
		private readonly ?ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Whether the caller's organisations hold the register and schema, not merely consume them.
	 *
	 * The organisation boundary answers a read question and lets a consumer of shared
	 * master data through, so the write question is asked here.
	 *
	 * @param RegisterSchema $table The row's register and schema.
	 *
	 * @return bool
	 *
	 * @throws \Throwable When the caller only consumes either, or a service is missing.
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
