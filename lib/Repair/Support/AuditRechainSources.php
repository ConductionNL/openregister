<?php

/**
 * OpenRegister audit rechain sources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair\Support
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

namespace OCA\OpenRegister\Repair\Support;

use OCA\OpenRegister\Service\AuditRechainInterface;
use OCP\IDBConnection;

/**
 * The audit rows the rechain step verifies and the service that re-seals them.
 *
 * @spec openspec/specs/audit-hash-chain/spec.md
 */
final readonly class AuditRechainSources {
	/**
	 * Bundle the collaborators.
	 *
	 * @param IDBConnection         $db     Reads the audit rows to verify.
	 * @param AuditRechainInterface $hashes Performs the re-seal.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	public function __construct(
		public IDBConnection $db,
		public AuditRechainInterface $hashes,
	) {
	}//end __construct()
}//end class
