<?php
/**
 * SharerViewsEndingInterface: reading the sharer views on object folders and ending the ones that are stale.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCP\Share\IShare;

/**
 * What the other areas ask of the sharer views Core opens on object folders.
 *
 * The sweep job (Compliance) lists every view and ends the ones whose holder may no
 * longer share the object, and the user-removal listener (Processes) ends all views
 * of a removed user. Opening a view and the rights behind it stay with Core.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
interface SharerViewsEndingInterface {

	/**
	 * Every sharer view the openregister account holds.
	 *
	 * @param string $owner The openregister account's uid.
	 *
	 * @return IShare[] The views.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function allViews(string $owner): array;

	/**
	 * End the views whose holder may no longer share the object.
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
	 * End every view a user holds, with the grants and links made through it.
	 *
	 * @param string $uid The user.
	 *
	 * @return int How many views were ended.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function endAllViewsOf(string $uid): int;
}//end interface
