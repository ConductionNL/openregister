<?php

/**
 * Where access links and their uses are recorded.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/public-access-links/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

use OCA\OpenRegister\Db\AccessLinkMapperInterface;

/**
 * The link store and the audit trail every use of a link is written to.
 *
 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
 */
final readonly class AccessLinkLedger {

	/**
	 * Bundle the collaborators.
	 *
	 * @param AccessLinkMapperInterface $mapper The link store.
	 * @param AccessLinkUseLog          $useLog The audit trail every use is written to, and the log.
	 */
	public function __construct(
		public AccessLinkMapperInterface $mapper,
		public AccessLinkUseLog $useLog,
	) {
	}//end __construct()
}//end class
