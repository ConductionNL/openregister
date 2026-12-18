<?php

/**
 * FileHandlerContextInterface: the user, ownership and path context the file handlers need.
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

use OCP\Files\Node;
use OCP\IUser;

/**
 * The current user, the ownership check and the path parsing the file handlers share.
 */
interface FileHandlerContextInterface {

	/**
	 * Gate access to a file node on readability.
	 *
	 * Despite the name this never changes ownership: the delegate checks
	 * `Node::isReadable()` and throws when the session cannot read the node.
	 * The former repair path (`ownFile()` → `FileMapper::setFileOwnership()`)
	 * renamed the whole `home::openregister` storage to the session user and
	 * is gone (WOO-582).
	 *
	 * @param Node $file The file node to check access for
	 *
	 * @return void
	 *
	 * @throws \OCP\Files\NotPermittedException If the session cannot read the node
	 *
	 * @psalm-return   void
	 * @phpstan-return void
	 *
	 * @spec exclude Readability-guard delegation; throws when the session cannot read the node, no standalone business logic.
	 */
	public function checkOwnership(Node $file): void;

	/**
	 * Gets or creates the OpenRegister user for file operations.
	 *
	 * Delegates to FileOwnershipHandler.
	 *
	 * @throws \Exception If OpenRegister user cannot be created.
	 *
	 * @return IUser The OpenRegister user.
	 *
	 * @psalm-return   IUser
	 * @phpstan-return IUser
	 */
	public function getUser(): IUser;

	/**
	 * Clean and extract filename from a file path that may contain folder ID prefixes.
	 *
	 * This utility method handles the common pattern of cleaning file paths and extracting
	 * just the filename from paths that might be in formats like:
	 * - "filename.ext" -> "filename.ext"
	 * - "8010/filename.ext" -> "filename.ext"
	 * - "/path/to/filename.ext" -> "filename.ext"
	 *
	 * @param string $filePath The file path to process
	 *
	 * @return array{cleanPath: string, fileName: string} Array containing the cleaned path and extracted filename
	 *
	 * @psalm-return   array{cleanPath: string, fileName: string}
	 * @phpstan-return array{cleanPath: string, fileName: string}
	 *
	 * @spec exclude Pure string/path-splitting utility; no business logic.
	 */
	public function extractFileNameFromPath(string $filePath): array;
}//end interface
