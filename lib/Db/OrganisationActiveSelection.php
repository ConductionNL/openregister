<?php

/**
 * OpenRegister Organisation Active Selection
 *
 * Reads and writes the organisation a user has selected as active.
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
use Exception;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

/**
 * The active organisation of users, kept in their Nextcloud preferences.
 *
 * Built by OrganisationMapper, which hands in its default-organisation lookup as a closure.
 */
class OrganisationActiveSelection {

	/**
	 * Request-scoped memo of the active-organisation UUID per user id.
	 *
	 * `getActiveOrganisationUuidForUser()` is called on the hot tenant-filter path
	 * (`MultiTenancyTrait::getActiveOrganisationUuid()` runs for every mapper query),
	 * which bypasses `OrganisationService`'s session cache. A single object write fans
	 * out to ~1,000 tenant-filtered operations, each issuing an identical
	 * `SELECT configvalue FROM preferences` — ~29% of the queries for one create. This
	 * mapper is a per-request DI singleton, so this instance cache is request-scoped:
	 * one read per user per request instead of hundreds. `array_key_exists` (not
	 * `isset`) distinguishes a cached `null` (no active org) from "not yet looked up",
	 * and {@see setActiveOrganisationForUser()} keeps it coherent with in-request writes.
	 *
	 * @var array<string, string|null>
	 */
	private array $activeOrgUuidCache = [];


	/**
	 * OrganisationActiveSelection constructor
	 *
	 * @param LoggerInterface $logger              Logger interface
	 * @param IConfig         $config              User configuration (the preference)
	 * @param Closure         $defaultOrganisation Returns the configured default organisation UUID, or null
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly IConfig $config,
		private readonly Closure $defaultOrganisation,
	) {
	}//end __construct()

	/**
	 * Get a user's active organisation UUID from preferences, or null when none is set.
	 *
	 * The answer is memoised for the request: this runs on the hot tenant-filter path
	 * (once per mapper query), so an object write would otherwise re-issue the same
	 * preference read hundreds of times. A cached null (the user has no active
	 * organisation) is a hit too, hence array_key_exists and not isset. A failed read is not cached, so a later call retries.
	 *
	 * @param string $userId The user ID
	 *
	 * @return string|null The active organisation UUID or null
	 */
	public function forUser(string $userId): ?string {
		if (array_key_exists($userId, $this->activeOrgUuidCache) === true) {
			return $this->activeOrgUuidCache[$userId];
		}

		try {
			$this->activeOrgUuidCache[$userId] = $this->storedActiveOrganisation(userId: $userId);
		} catch (Exception $e) {
			// Do NOT cache a transient DB failure: a later call retries.
			$this->warnActiveOrganisationUnread(userId: $userId, error: $e);
			return null;
		}

		return $this->activeOrgUuidCache[$userId];
	}//end forUser()

	/**
	 * Get the active organisation, falling back to the default and making that the active one.
	 *
	 * @param string $userId The user ID
	 *
	 * @return string|null The organisation UUID (active or default) or null if neither exists
	 */
	public function withFallback(string $userId): ?string {
		// First try to get active organisation from preferences.
		$activeOrgUuid = $this->forUser(userId: $userId);
		if ($activeOrgUuid === null) {
			return $this->fallBackToDefaultOrganisation(userId: $userId);
		}

		$this->logger->debug(
			message: '[OrganisationMapper] Found active organisation for user in preferences',
			context: ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId, 'organisationUuid' => $activeOrgUuid]
		);
		return $activeOrgUuid;
	}//end withFallback()

	/**
	 * Set the active organisation for a user in preferences.
	 *
	 * @param string $userId           The user ID
	 * @param string $organisationUuid The organisation UUID to set as active
	 *
	 * @return void
	 *
	 * @throws Exception If the database operation fails
	 */
	public function set(string $userId, string $organisationUuid): void {
		// Through Nextcloud's user configuration, never raw SQL on `preferences`.
		// IConfig keeps a per-request cache of the user's values; a row this
		// mapper inserted behind its back stayed "absent" there, so a later
		// setUserValue() in the same request (OrganisationService activating
		// the default or oldest organisation) inserted the row a second time.
		// On PostgreSQL that duplicate key aborts the surrounding transaction,
		// and every read after it in the request fails (a case save answered
		// 500). IConfig inserts or updates as the row is, and keeps its cache
		// coherent for every other reader in the request.
		$this->config->setUserValue($userId, 'openregister', 'active_organisation', $organisationUuid);

		// Keep the request-scoped memo coherent with this in-request write.
		$this->activeOrgUuidCache[$userId] = $organisationUuid;
	}//end set()

	/**
	 * Log that a user's active organisation could not be read.
	 *
	 * @param string    $userId The user ID
	 * @param Exception $error  The failure
	 *
	 * @return void
	 */
	private function warnActiveOrganisationUnread(string $userId, Exception $error): void {
		$this->logger->warning(
			message: '[OrganisationMapper] Failed to get active organisation for user: ' . $error->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId]
		);
	}//end warnActiveOrganisationUnread()

	/**
	 * A user's stored active organisation, read through Nextcloud's user configuration.
	 *
	 * IConfig loads all of a user's preferences in one query and keeps them for the
	 * request; core has usually loaded this user's already (language, timezone), so
	 * this read costs no query of its own, where a raw SELECT on `preferences` cost
	 * one per request. The setter writes through IConfig too.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return string|null The organisation UUID, or null when none is stored.
	 *
	 * @throws Exception If the read fails.
	 */
	private function storedActiveOrganisation(string $userId): ?string {
		$value = $this->config->getUserValue($userId, 'openregister', 'active_organisation', '');
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end storedActiveOrganisation()
	/**
	 * No active organisation: fall back to the configured default and make it
	 * the user's active one for future requests.
	 *
	 * @param string $userId The user ID.
	 *
	 * @return string|null The default organisation UUID, or null when none is configured.
	 */
	private function fallBackToDefaultOrganisation(string $userId): ?string {
		$defaultOrgUuid = ($this->defaultOrganisation)();
		if ($defaultOrgUuid === null) {
			$this->logger->warning(
				message: '[OrganisationMapper] No active or default organisation found for user',
				context: ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId]
			);
			return null;
		}

		$this->adoptDefaultOrganisation(userId: $userId, organisationUuid: $defaultOrgUuid);
		return $defaultOrgUuid;
	}//end fallBackToDefaultOrganisation()

	/**
	 * Set the default organisation as active in preferences; a failure is logged, never thrown.
	 *
	 * @param string $userId           The user ID.
	 * @param string $organisationUuid The default organisation UUID.
	 *
	 * @return void
	 */
	private function adoptDefaultOrganisation(string $userId, string $organisationUuid): void {
		$context = ['file' => __FILE__, 'line' => __LINE__, 'userId' => $userId, 'organisationUuid' => $organisationUuid];
		try {
			$this->set(userId: $userId, organisationUuid: $organisationUuid);
			$this->logger->info(message: '[OrganisationMapper] Set default organisation as active for user', context: $context);
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[OrganisationMapper] Failed to set active organisation in preferences: ' . $e->getMessage(),
				context: $context
			);
		}
	}//end adoptDefaultOrganisation()
}//end class
