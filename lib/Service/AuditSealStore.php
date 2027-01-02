<?php

/**
 * The seal lock of AuditHashService and the app config where its seal marks live.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCP\IAppConfig;
use OCP\Lock\ILockingProvider;

/**
 * Where AuditHashService keeps the state of sealing: the advisory lock that
 * serializes seal passes, and the app config that records when that lock was
 * taken (to detect an abandoned one) and the seal cutover marker.
 *
 * @spec openspec/specs/audit-hash-chain/spec.md
 */
final class AuditSealStore {
	/**
	 * Bundle the collaborators.
	 *
	 * @param ILockingProvider $locks     Advisory lock provider serializing seal passes.
	 * @param IAppConfig       $appConfig Records when the seal lock was taken, and the seal cutover marker.
	 *
	 * @spec openspec/specs/audit-hash-chain/spec.md
	 */
	public function __construct(
		public readonly ILockingProvider $locks,
		public readonly IAppConfig $appConfig,
	) {
	}//end __construct()
}//end class
