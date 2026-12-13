<?php

/**
 * The trail a cascade restore reads and the store, patch path and transaction it writes through.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IDBConnection;

/**
 * What {@see CascadeRestoreService} reads the delete from and writes the restore to.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
final class CascadeRestoreStore {
	/**
	 * Constructor.
	 *
	 * @param AuditTrailMapperInterface $auditTrails The trail the delete wrote to.
	 * @param MagicMapperInterface      $objects     The object store, for the lookup and the restore.
	 * @param ObjectOperationsInterface $operations  The patch path a relink writes through.
	 * @param IDBConnection             $db          The transaction the act runs in.
	 */
	public function __construct(
		public readonly AuditTrailMapperInterface $auditTrails,
		public readonly MagicMapperInterface $objects,
		public readonly ObjectOperationsInterface $operations,
		public readonly IDBConnection $db,
	) {
	}//end __construct()
}//end class
