<?php

/**
 * OpenRegister Graph Transfer Journal
 *
 * What a graph transfer is written under: the transaction, the audit trails and the acting user.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Organisation;

use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCP\IDBConnection;
use OCP\IUserSession;

/**
 * The transaction and audit side of ObjectGraphTransfer.
 *
 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
 */
final class GraphTransferJournal {

	/**
	 * Constructor.
	 *
	 * @param AuditEntryWriterInterface $audit       Writes the entry on both trails.
	 * @param IDBConnection             $db          Runs the transfer as one transaction.
	 * @param IUserSession              $userSession The acting administrator.
	 */
	public function __construct(
		public readonly AuditEntryWriterInterface $audit,
		public readonly IDBConnection $db,
		public readonly IUserSession $userSession,
	) {
	}//end __construct()
}//end class
