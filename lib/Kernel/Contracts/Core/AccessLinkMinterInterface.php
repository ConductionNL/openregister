<?php

/**
 * Mints an access link and builds the URL a holder opens.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/public-access-links/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Service\Sharing\LinkMintRequest;

/**
 * The two access link operations a caller in another area needs: mint a link, and name its URL.
 *
 * A caller outside Core depends on this contract and not on the access link service class.
 */
interface AccessLinkMinterInterface {

	/**
	 * Mint a link for a subject.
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
	 * The absolute URL a holder opens, the JSON API link.
	 *
	 * @param string $anchor The link anchor.
	 *
	 * @return string The absolute link URL.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-whoever-may-publish-a-subject-sees-and-revokes-every-link-on-it-req-abl-005
	 */
	public function linkUrl(string $anchor): string;
}//end interface
