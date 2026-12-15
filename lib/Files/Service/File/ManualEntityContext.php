<?php

/**
 * What a manual entity write logs to and stamps a new entity with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File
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

namespace OCA\OpenRegister\Files\Service\File;

use OCA\OpenRegister\Kernel\Contracts\EntityOrganisationResolverInterface;
use OCA\OpenRegister\Service\Anonymisation\PersonCapacity;
use Psr\Log\LoggerInterface;

/**
 * The log sink of the manual entity service, and the organisation and capacity a new entity is stamped with.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class ManualEntityContext {
	/**
	 * Bundle the collaborators.
	 *
	 * @param LoggerInterface                          $logger             Structured log sink for write-access failures and
	 *                                                                     forensic context on rollback paths.
	 * @param EntityOrganisationResolverInterface|null $entityOrganisation The organisation a new entity belongs to.
	 * @param PersonCapacity|null                      $personCapacity     The capacity suggestion for a marked person (REQ-DKP-001).
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function __construct(
		public readonly LoggerInterface $logger,
		public readonly ?EntityOrganisationResolverInterface $entityOrganisation = null,
		public readonly ?PersonCapacity $personCapacity = null,
	) {
	}//end __construct()
}//end class
