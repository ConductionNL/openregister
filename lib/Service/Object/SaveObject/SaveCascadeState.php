<?php

/**
 * OpenRegister SaveCascadeState
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

/**
 * What the cascades of one save collect while they run.
 *
 * The sub-objects they created (for the parent's @self.objects), the
 * permission mode of each save whose cascades are running, and the orphans
 * found per parent, settled after its write. SaveObject reads it through
 * cascade(), so a handler made without its constructor still gets an empty one.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class SaveCascadeState {

	/**
	 * Sub-objects created during cascade operations, by uuid, for inclusion in @self.objects.
	 *
	 * @var array<string, array>
	 */
	public array $createdSubObjects = [];

	/**
	 * Permission mode of each save whose cascades are running, outermost first.
	 *
	 * @var list<bool>
	 */
	public array $cascadeScopes = [];

	/**
	 * Orphans found while a parent is prepared, per parent uuid, settled after its write.
	 *
	 * @var array<string, list<array{0: string[], 1: array}>>
	 */
	public array $pendingOrphans = [];
}//end class
