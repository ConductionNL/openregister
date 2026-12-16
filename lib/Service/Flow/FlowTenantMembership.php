<?php

/**
 * Answers whether a user belongs to an organisation.
 *
 * Membership only. An administrator's access to an organisation is a right to
 * manage it, so it does not count here: a schedule runs with its identity's
 * rights in that tenant.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/apphost-scheduling/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use Throwable;

/**
 * Fail-closed organisation membership, for a user with no session.
 *
 * @spec openspec/specs/apphost-scheduling/spec.md
 */
class FlowTenantMembership implements FlowTenantMembershipInterface {
	/**
	 * Constructor.
	 *
	 * @param TenancyInterface $tenancy Reads an organisation's members.
	 */
	public function __construct(
		private readonly TenancyInterface $tenancy,
	) {
	}//end __construct()

	/**
	 * Whether a user is a member of an organisation.
	 *
	 * @param string $uid The user.
	 * @param string $organisation The organisation uuid.
	 *
	 * @return bool False too when the organisation cannot be read.
	 *
	 * @spec openspec/specs/apphost-scheduling/spec.md
	 */
	#[\Override]
	public function isMember(string $uid, string $organisation): bool {
		try {
			return $this->tenancy->isMemberOfOrganisation(organisationUuid: $organisation, userId: $uid);
		} catch (Throwable $e) {
			return false;
		}
	}//end isMember()
}//end class
