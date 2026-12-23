<?php

/**
 * OrganisationSourceAccess — who may read or administer an organisation's projection.
 *
 * Read: an instance administrator, a member of the organisation, or anyone when
 * the apps publish it. Write: an organisation administrator (instance admin or
 * the organisation's owner), as the rest of the app decides it. Every check
 * fails closed. Split out of OrganisationObjectSourceProvider, which keeps the
 * reads, writes and the projection.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-an-organisation-is-addressable-as-an-object-req-orp-101
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Read and write checks on an organisation for the acting user.
 */
final class OrganisationSourceAccess {

	/**
	 * Constructor.
	 *
	 * @param OrganisationActingUser       $actingUser          The acting user's session and the group manager.
	 * @param OrganisationServiceInterface $organisationService Decides who administers an organisation.
	 * @param LoggerInterface              $logger              Logger.
	 * @param OrganisationPublication|null $publication         Which organisations the apps publish.
	 */
	public function __construct(
		private readonly OrganisationActingUser $actingUser,
		private readonly OrganisationServiceInterface $organisationService,
		private readonly LoggerInterface $logger,
		private readonly ?OrganisationPublication $publication=null,
	) {
	}//end __construct()

	/**
	 * Whether the acting user may write this organisation.
	 *
	 * Membership is enough to READ the projection; writing needs ownership.
	 * `isOrganisationAdmin()` is OpenRegister's own answer to that question
	 * (instance admin, or the organisation's owner), so the projection and the
	 * rest of the app agree on who administers an organisation.
	 *
	 * @param Organisation $organisation The organisation being written.
	 *
	 * @return bool True when the acting user administers it.
	 *
	 * @spec openspec/changes/the-organisation-projection-is-writable/specs/organisation-projection/spec.md#requirement-only-an-organisations-administrator-may-write-it-req-orp-105
	 *
	 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-an-organisation-is-addressable-as-an-object-req-orp-101
	 */
	public function mayWrite(Organisation $organisation): bool {
		if ($this->actingUser->userSession->getUser() === null) {
			return false;
		}

		try {
			return $this->organisationService->isOrganisationAdmin(
				organisationUuid: (string)$organisation->getUuid()
			);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[ObjectSource:organisation-source] could not check write authority: ' . $e->getMessage()
			);
			return false;
		}
	}//end mayWrite()

	/**
	 * Whether the acting user may read this organisation's projection.
	 *
	 * @param Organisation $organisation The organisation being read.
	 *
	 * @return bool True when the acting user may read it.
	 *
	 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-the-projection-is-not-an-enumeration-oracle-req-orp-103
	 *
	 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-an-organisation-is-addressable-as-an-object-req-orp-101
	 */
	public function mayRead(Organisation $organisation): bool {
		if ($this->mayReadAsMember(organisation: $organisation) === true) {
			return true;
		}

		return $this->publication?->isPublished(uuid: (string)$organisation->getUuid()) === true;
	}//end mayRead()

	/**
	 * Whether the acting user is an administrator or a member of this organisation.
	 *
	 * @param Organisation $organisation The organisation being read.
	 *
	 * @return bool True for an administrator or a member, false otherwise and on any failure.
	 *
	 * @spec openspec/changes/organisations-are-objects/specs/organisation-projection/spec.md#requirement-the-projection-is-not-an-enumeration-oracle-req-orp-103
	 */
	private function mayReadAsMember(Organisation $organisation): bool {
		$acting = $this->actingUser->userSession->getUser();
		if ($acting === null) {
			return false;
		}

		try {
			if ($this->actingUser->groupManager->isAdmin($acting->getUID()) === true) {
				return true;
			}

			return $organisation->hasUser($acting->getUID());
		} catch (Throwable $e) {
			return false;
		}
	}//end mayReadAsMember()
}//end class
