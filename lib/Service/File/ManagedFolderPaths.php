<?php

/**
 * ManagedFolderPaths
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

/**
 * The paths of the folder tree OpenRegister manages: its root and which node paths lie inside it.
 *
 * Moved out of FolderManagementHandler, which asks it for its document root, the
 * managed-node test and the register-folder test.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class ManagedFolderPaths {
	/**
	 * Constructor.
	 *
	 * @param DocumentStore|null $documentStore The document store, when one is wired.
	 */
	public function __construct(
		private readonly ?DocumentStore $documentStore = null,
	) {
	}//end __construct()

	/**
	 * The document store root every managed folder sits under.
	 *
	 * Without a DocumentStore (a handler built by hand) it is the default root.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function root(): string {
		if ($this->documentStore === null) {
			return DocumentStore::DEFAULT_ROOT;
		}

		return $this->documentStore->root();
	}//end root()

	/**
	 * Whether a node path lies inside an OpenRegister-managed folder tree.
	 *
	 * Nextcloud node paths are `/<uid>/files/<path inside the home>`, so a
	 * managed folder is `/<uid>/files/Open Registers` or anything beneath it.
	 * Until the object file move reports nothing left, a pre-change folder may
	 * still sit in a person's home, so any `<uid>` counts; once it has, only
	 * the openregister account's home does.
	 *
	 * @param string $path The node path to test.
	 *
	 * @return bool True when the path is inside a managed tree.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function isManagedFolderPath(string $path): bool {
		$home = '[^/]+';
		if ($this->documentStore !== null && $this->documentStore->movedIntoTheAccount() === true) {
			$home = preg_quote(DocumentStore::ACCOUNT, '#');
		}

		$pattern = '#^/' . $home . '/files/' . preg_quote($this->root(), '#') . '(/|$)#';

		return preg_match($pattern, $path) === 1;
	}//end isManagedFolderPath()

	/**
	 * Whether a node path is a register folder: one level below an `Open Registers` root.
	 *
	 * Narrower than isManagedFolderPath() on purpose: the root itself holds every
	 * register's folder, and a folder two levels down is an object's, so neither
	 * may be removed as a register's folder.
	 *
	 * @param string $path The node path to test, "/<uid>/files/<path in the home>".
	 *
	 * @return bool True when the path is "/<uid>/files/Open Registers/<one folder>".
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function isRegisterFolderPath(string $path): bool {
		$pattern = '#^/[^/]+/files/' . preg_quote($this->root(), '#') . '/[^/]+/?$#';

		return preg_match($pattern, $path) === 1;
	}//end isRegisterFolderPath()
}//end class
