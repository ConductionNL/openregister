<?php

/**
 * DocumentStoreInterface: the managed document store as the file areas outside Core see it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\DocumentStoreRootInterface;

/**
 * Where the managed documents live, the account that holds them, and the app config key the object file move sets.
 *
 * Core owns the store; Files asks (the file settings describe it, the object
 * file migration reads its root and records that the move left nothing behind,
 * the versioning handler reads the root and the account).
 * Bound to \OCA\OpenRegister\Service\File\DocumentStore in Core's own map.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
interface DocumentStoreInterface extends DocumentStoreRootInterface {

	/**
	 * The account whose home holds the managed tree.
	 *
	 * @var string
	 */
	public const ACCOUNT = 'openregister';

	/**
	 * The app config key the object file move sets once no person's home holds a managed folder.
	 *
	 * @var string
	 */
	public const MOVE_DONE_KEY = 'object_files_move_done';

	/**
	 * Where the documents live: root, storage, backend, mount point, whether separate, free space.
	 *
	 * @return array{root: string, storageId: string, backend: string, backendName: string, mountPoint: string, separate: bool, freeBytes: int|null}
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function describe(): array;
}//end interface
