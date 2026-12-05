<?php

/**
 * OpenRegister AppPasswordIssuerInterface
 *
 * Issues and revokes the app password a service account authenticates with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/scoped-api-tokens-machine-callers/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Authorization;

/**
 * Issue, describe and revoke a Nextcloud app password for a user.
 *
 * @spec openspec/changes/scoped-api-tokens-machine-callers/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
 */
interface AppPasswordIssuerInterface {
	/**
	 * Issue a permanent app password for a user.
	 *
	 * @param string $uid  The user the password authenticates as.
	 * @param string $name The name the token carries in the user's device list.
	 *
	 * @return array{token: string, tokenId: string} The password, shown once, and its token id.
	 *
	 * @spec openspec/changes/scoped-api-tokens-machine-callers/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 */
	public function issue(string $uid, string $name): array;

	/**
	 * When a token was last used.
	 *
	 * @param string $tokenId The token id.
	 *
	 * @return int|null A Unix timestamp, or null when the token is unknown.
	 *
	 * @spec openspec/changes/scoped-api-tokens-machine-callers/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 */
	public function lastUsed(string $tokenId): ?int;

	/**
	 * Revoke every app password of a user.
	 *
	 * @param string $uid The user.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/scoped-api-tokens-machine-callers/specs/auth-system/spec.md#requirement-an-administrator-provisions-lists-and-revokes-machine-credentials-with-a-named-owner-req-sat-007
	 */
	public function revokeAll(string $uid): void;
}//end interface
