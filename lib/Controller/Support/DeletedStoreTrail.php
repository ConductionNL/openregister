<?php

/**
 * OpenRegister deleted store trail
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;

/**
 * The audit trail mapper of the deleted objects API and its optional schema mapper.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class DeletedStoreTrail {
	/**
	 * Bundle the services.
	 *
	 * @param AuditTrailMapperInterface  $auditTrailMapper Reads back a destruction record and records a restore
	 * @param SchemaMapperInterface|null $schemaMapper     Resolves the deleted list's `schema` filter; absent, that filter is refused
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function __construct(
		public readonly AuditTrailMapperInterface $auditTrailMapper,
		public readonly ?SchemaMapperInterface $schemaMapper = null,
	) {
	}//end __construct()
}//end class
