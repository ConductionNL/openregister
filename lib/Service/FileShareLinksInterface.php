<?php

/**
 * FileShareLinksInterface: the share links of a file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Service\File\ShareLinkRequest;
use OCP\Files\Node;
use OCP\Share\IShare;

/**
 * Create, find and render the share links of a file.
 */
interface FileShareLinksInterface {

	/**
	 * Creates and returns a share link for a file (or folder).
	 *
	 * See https://docs.nextcloud.com/server/latest/developer_manual/client_apis/OCS/ocs-share-api.html#create-a-new-share.
	 *
	 * @param ShareLinkRequest $request The path (from root), the share type (0=user, 1=group, 3=public link, 4=email,
	 *                                  etc.) and the permissions (1=read, 2=update, 4=create, 8=delete, 16=share, 31=all).
	 *
	 * @throws \Exception If creating the share link fails
	 *
	 * @return string The share link
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 *
	 * @spec exclude Public share-link creation; deferred to the file-actions FileSharingHandler follow-up pass (see file-actions tasks.md DROP list).
	 */
	public function createShareLink(ShareLinkRequest $request): string;

	/**
	 * Find shares for a given file or folder.
	 *
	 * Delegates to FileSharingHandler for single-responsibility sharing operations.
	 *
	 * @param Node $file The file or folder to find shares for.
	 * @param int $shareType The share type to filter by (default: public link = 3).
	 *
	 * @return IShare[] Array of shares.
	 *
	 * @psalm-return   array<IShare>
	 * @phpstan-return array<int, IShare>
	 *
	 * @spec exclude File sharing; deferred to the file-actions FileSharingHandler follow-up pass (see file-actions tasks.md DROP list).
	 */
	public function findShares(Node $file, int $shareType = 3): array;

	/**
	 * Returns a share link for the given IShare object.
	 *
	 * @param IShare $share An IShare object we are getting the share link for
	 *
	 * @return string The share link needed to get the file or folder for the given IShare object
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-file-link-points-at-the-host-the-visitor-used
	 */
	public function getShareLink(IShare $share): string;
}//end interface
