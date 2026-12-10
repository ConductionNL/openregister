<?php

/**
 * OpenRegister UserStorage
 *
 * Where the user service keeps user values, tokens and trails: config, database, audit trail, secure random and the sealing audit writer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\User
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/profile-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\User;

use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditHistoryInterface;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\Security\ISecureRandom;

/**
 * Where the user service keeps user values, tokens and trails: config, database, audit trail, secure random and the sealing audit writer.
 *
 * @spec openspec/specs/profile-actions/spec.md
 */
final readonly class UserStorage {
	/**
	 * Bundle the collaborators.
	 *
	 * @param IConfig                   $config           The configuration service.
	 * @param IDBConnection             $db               Database connection for direct queries.
	 * @param AuditHistoryInterface     $auditTrailMapper The user's own audit trail.
	 * @param ISecureRandom             $secureRandom     Secure random generator.
	 * @param AuditEntryWriterInterface $auditEntries     The audit trail, which seals the API token entries it stores.
	 * @param OwnedObjectsExport|null   $ownedObjects     The objects a person owns, for the personal data export; none when not wired.
	 */
	public function __construct(
		public IConfig $config,
		public IDBConnection $db,
		public AuditHistoryInterface $auditTrailMapper,
		public ISecureRandom $secureRandom,
		public AuditEntryWriterInterface $auditEntries,
		public ?OwnedObjectsExport $ownedObjects = null,
	) {
	}//end __construct()
}//end class
