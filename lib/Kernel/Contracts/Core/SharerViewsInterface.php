<?php

/**
 * Reads and ends the sharer views the openregister account has given.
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
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\ObjectEntity;
use OCP\Share\IShare;

/**
 * The sharer views as the sweep and the user-removal listener need them.
 *
 * Answered by Core's SharerFolderAccess, so callers outside Core do not name it.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
interface SharerViewsInterface {

	/**
	 * Every sharer view the openregister account has given.
	 *
	 * @param string $owner The openregister account's uid.
	 *
	 * @return IShare[] The views.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function allViews(string $owner): array;

	/**
	 * End the views whose holder may no longer share the object; with no object, end them all.
	 *
	 * @param ObjectEntity|null $object The object, or null when it is gone.
	 * @param IShare[]          $views  The views on its folder.
	 *
	 * @return int How many views were ended.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function endStaleViews(?ObjectEntity $object, array $views): int;

	/**
	 * End every sharer view a user holds, with the grants and links they made through it.
	 *
	 * @param string $uid The user.
	 *
	 * @return int How many views were ended.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function endAllViewsOf(string $uid): int;
}//end interface
