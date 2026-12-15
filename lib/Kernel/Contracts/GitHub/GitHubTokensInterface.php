<?php

/**
 * GitHubTokensInterface: Store, read and check a user's GitHub token.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\GitHub
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\GitHub;

/**
 * Store, read and check a user's GitHub token.
 *
 * One role of GitHubClientInterface, which extends every role.
 */
interface GitHubTokensInterface {

	/**
	 * Get user-specific GitHub token
	 *
	 * @param string $userId The user ID
	 *
	 * @return null|string The token or null if not set
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function getUserToken(string $userId): ?string;

	/**
	 * Set user-specific GitHub token
	 *
	 * @param string|null $token The token to set, or null to clear
	 * @param string $userId The user ID
	 *
	 * @return void
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function setUserToken(?string $token, string $userId): void;

	/**
	 * Validate GitHub token by making a test API request
	 *
	 * @param string|null $userId The user ID (optional, uses current user if not provided)
	 *
	 * @return bool True if token is valid, false otherwise
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-non-aggregated-facet-isolation
	 */
	public function validateToken(?string $userId = null): bool;
}//end interface
