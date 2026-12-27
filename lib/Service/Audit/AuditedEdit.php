<?php

/**
 * The entity an audited edit was made to, and what was done to it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\OrganisationInterface;

/**
 * One edit: the entity and the verb (created, updated or deleted).
 *
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
 */
final class AuditedEdit {

	/**
	 * Constructor.
	 *
	 * @param Schema|Register|OrganisationInterface $entity The entity.
	 * @param string                                $verb   created, updated or deleted.
	 */
	public function __construct(
		public readonly Schema|Register|OrganisationInterface $entity,
		public readonly string $verb,
	) {
	}//end __construct()
}//end class
