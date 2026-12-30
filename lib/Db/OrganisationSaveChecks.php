<?php

/**
 * OpenRegister Organisation Save Checks
 *
 * The checks and stamps an organisation gets before it is saved.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db;

use Closure;
use DateTime;
use Exception;
use OCA\OpenRegister\Exception\OrganisationSlugConflictException;
use OCP\AppFramework\Db\DoesNotExistException;
use Symfony\Component\Uid\Uuid;

/**
 * Validates and stamps an organisation before OrganisationMapper writes it.
 *
 * Built by OrganisationMapper, which hands in its slug and UUID lookups as closures.
 */
class OrganisationSaveChecks {

	/**
	 * OrganisationSaveChecks constructor
	 *
	 * @param Closure $findBySlug Loads an organisation by slug, throwing DoesNotExistException when none holds it
	 * @param Closure $uuidExists Whether a UUID is held: (string $uuid, ?int $excludeId): bool
	 */
	public function __construct(
		private readonly Closure $findBySlug,
		private readonly Closure $uuidExists,
	) {
	}//end __construct()

	/**
	 * Validate an organisation's UUID, then give it its UUID and timestamps.
	 *
	 * @param Organisation $organisation The organisation about to be saved
	 *
	 * @return void
	 *
	 * @throws \Exception If the UUID is invalid or already exists
	 */
	public function prepare(Organisation $organisation): void {
		$this->validateUuid(organisation: $organisation);
		$this->stampForSave(organisation: $organisation);
	}//end prepare()

	/**
	 * Throw a conflict when another organisation holds this organisation's slug.
	 *
	 * @param Organisation $organisation The new organisation.
	 * @param Exception|null $previous The insert failure, when checking after one.
	 *
	 * @return void
	 *
	 * @throws OrganisationSlugConflictException When the slug is taken.
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md#requirement-organisationservice-must-resolve-per-user-organisation-membership-and-active-context
	 */
	public function refuseTakenSlug(Organisation $organisation, ?Exception $previous = null): void {
		$slug = $organisation->getSlug();
		if ($slug === null || $slug === '') {
			return;
		}

		try {
			($this->findBySlug)($slug);
		} catch (DoesNotExistException) {
			return;
		}

		throw new OrganisationSlugConflictException(slug: $slug, previous: $previous);
	}//end refuseTakenSlug()

	/**
	 * Validate and ensure UUID uniqueness
	 *
	 * @param Organisation $organisation The organisation to validate
	 *
	 * @throws \Exception If UUID is invalid or already exists
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::fromString is standard Symfony UID pattern
	 */
	private function validateUuid(Organisation $organisation): void {
		$uuid = $organisation->getUuid();

		if ($uuid === null || $uuid === '') {
			return;
			// Will be generated in save method.
		}

		$this->assertUuidFormat(uuid: $uuid);

		// Check for uniqueness.
		if (($this->uuidExists)($uuid, $organisation->getId()) === true) {
			throw new Exception('UUID already exists. Please use a different UUID.');
		}
	}//end validateUuid()

	/**
	 * Refuse a UUID that is not a valid RFC 4122 UUID, using Symfony UID.
	 *
	 * @param string $uuid The organisation's UUID.
	 *
	 * @throws \Exception If the UUID is invalid.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Uuid::fromString is standard Symfony UID pattern
	 */
	private function assertUuidFormat(string $uuid): void {
		try {
			Uuid::fromString($uuid);
		} catch (\InvalidArgumentException $e) {
			throw new Exception('Invalid UUID format. UUID must be a valid RFC 4122 UUID.');
		}
	}//end assertUuidFormat()

	/**
	 * Give an organisation about to be saved its UUID and timestamps
	 *
	 * A missing UUID is generated; a new organisation gets its created date; every
	 * save moves the updated date.
	 *
	 * @param Organisation $organisation The organisation being saved
	 *
	 * @return void
	 */
	private function stampForSave(Organisation $organisation): void {
		// Generate UUID if not present and not explicitly set.
		if ($organisation->getUuid() === null || $organisation->getUuid() === '') {
			$generatedUuid = $this->generateUuid();
			$organisation->setUuid($generatedUuid);
		}

		// Set timestamps.
		$now = new DateTime();
		if ($organisation->getId() === null) {
			$organisation->setCreated($now);
		}

		$organisation->setUpdated($now);
	}//end stampForSave()

	/**
	 * Generate a unique UUID for organisations
	 *
	 * @return string A unique UUID
	 */
	private function generateUuid(): string {
		return Uuid::v4()->toRfc4122();
	}//end generateUuid()
}//end class
