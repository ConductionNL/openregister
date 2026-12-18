<?php

/**
 * AccessLinkReaderInterface: reading access links and their URLs.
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

use OCA\OpenRegister\Db\AccessLink;

/**
 * List a principal's links, build their URLs and resolve an anchor.
 */
interface AccessLinkReaderInterface {

	/**
	 * Every link one principal minted, with the URL each one opens.
	 *
	 * @param string $userId The minting principal.
	 *
	 * @return array<int, array<string, mixed>> The serialised links.
	 *
	 * @spec openspec/specs/public-access-links/spec.md
	 */
	public function listForUser(string $userId): array;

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

	/**
	 * The page a holder opens for an anchor, rendered for a person.
	 *
	 * @param string $anchor The anchor.
	 *
	 * @return string The absolute page URL.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-whoever-may-publish-a-subject-sees-and-revokes-every-link-on-it-req-abl-005
	 */
	public function pageUrl(string $anchor): string;

	/**
	 * Resolve an anchor to a link that may still answer, or null.
	 *
	 * Unknown, revoked, switched off and expired all return null, so the
	 * caller's single 404 cannot be used to tell them apart. A holder who knows
	 * the anchor learns nothing from the answer that they did not already hold.
	 *
	 * @param string $anchor The anchor from the URL.
	 *
	 * @return AccessLink|null The live link, or null.
	 *
	 * @spec openspec/specs/public-access-links/spec.md#requirement-a-revoked-or-expired-link-answers-404-and-every-use-is-recorded-req-abl-003
	 */
	public function resolve(string $anchor): ?AccessLink;
}//end interface
