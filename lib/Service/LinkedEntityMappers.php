<?php

/**
 * The mappers the linked entity service reads and writes through.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\LinkedObjectRowsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\OrganisationListInterface;

/**
 * The object, schema, register and organisation stores of the linked entity service.
 *
 * The object rows and the organisation list come through Kernel ports, so the service
 * (Integrations) does not name a Core mapper.
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */
final class LinkedEntityMappers {
	/**
	 * Bundle the collaborators.
	 *
	 * @param LinkedObjectRowsInterface $magicMapper        The object rows of the magic tables
	 * @param SchemaMapperInterface     $schemaMapper       Schema mapper
	 * @param RegisterMapperInterface   $registerMapper     Register mapper
	 * @param OrganisationListInterface $organisationMapper The organisation list
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function __construct(
		public readonly LinkedObjectRowsInterface $magicMapper,
		public readonly SchemaMapperInterface $schemaMapper,
		public readonly RegisterMapperInterface $registerMapper,
		public readonly OrganisationListInterface $organisationMapper,
	) {
	}//end __construct()
}//end class
