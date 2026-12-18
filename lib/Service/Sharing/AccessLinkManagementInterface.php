<?php

/**
 * AccessLinkManagementInterface: minting and managing access links.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sharing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sharing;

/**
 * Mint, revoke, disable and enable access links.
 */
interface AccessLinkManagementInterface {

	/**
	 * Mint a link over one subject.
	 *
	 * The minting principal travels in the request rather than being something
	 * this service reaches for, so the identity behind a published link is
	 * decided at the HTTP boundary and is visible there.
	 *
	 * @param LinkMintRequest $request The minting principal, the subject and the terms.
	 *
	 * @return array<string, mixed> The link row plus the URL a holder opens.
	 *
	 * @throws \InvalidArgumentException When the subject, the capabilities or the expiry are unusable.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-link-declares-its-capabilities-carries-an-expiry-and-may-carry-a-password-req-abl-002
	 */
	public function mint(LinkMintRequest $request): array;

	/**
	 * Revoke a link the calling principal minted.
	 *
	 * Revocation takes effect on the next use, because every use reads the row.
	 * A link somebody else minted is, to this caller, a link that does not
	 * exist.
	 *
	 * @param int $id The link row id.
	 * @param string $userId The principal asking.
	 *
	 * @return bool True when a link was revoked, false when there was none to revoke.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
	 */
	public function revoke(int $id, string $userId): bool;

	/**
	 * Switch a link off without revoking it; a switched-off link answers the same 404 as a revoked one.
	 *
	 * @param int    $id     The link row id.
	 * @param string $userId The principal asking.
	 *
	 * @return array<string, mixed>|null The updated link, or null when there is none.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
	 */
	public function disable(int $id, string $userId): ?array;

	/**
	 * Switch a link the caller minted back on.
	 *
	 * @param int    $id     The link row id.
	 * @param string $userId The principal asking.
	 *
	 * @return array<string, mixed>|null The updated link, or null when there is none.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
	 */
	public function enable(int $id, string $userId): ?array;
}//end interface
