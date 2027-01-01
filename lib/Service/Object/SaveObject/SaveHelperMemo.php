<?php

/**
 * OpenRegister SaveHelperMemo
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

use OCA\OpenRegister\Service\Object\OrphanDeletionGuard;

/**
 * The helpers SaveObject builds on first use and then keeps for its lifetime.
 *
 * One slot per helper, each null until SaveObject builds it. SaveObject reads
 * them through memo(), so a handler made without its constructor (as tests do)
 * still gets an empty memo.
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
final class SaveHelperMemo {

	/**
	 * The saves in flight, for the cycle check on references.
	 *
	 * @var SaveCallStack|null
	 */
	public ?SaveCallStack $saveCalls = null;

	/**
	 * The reference existence check.
	 *
	 * @var ReferenceExistence|null
	 */
	public ?ReferenceExistence $referenceExistence = null;

	/**
	 * The reference validator.
	 *
	 * @var ReferenceValidator|null
	 */
	public ?ReferenceValidator $referenceValidator = null;

	/**
	 * Finds the relations in object data.
	 *
	 * @var RelationScanner|null
	 */
	public ?RelationScanner $relationScanner = null;

	/**
	 * Applies the schema's defaults.
	 *
	 * @var PropertyDefaults|null
	 */
	public ?PropertyDefaults $propertyDefaults = null;

	/**
	 * Decides whether orphan cleanup may delete a row.
	 *
	 * @var OrphanDeletionGuard|null
	 */
	public ?OrphanDeletionGuard $orphanGuard = null;

	/**
	 * What the cascades of the running save collect (created sub-objects, permission modes, pending orphans).
	 *
	 * @var SaveCascadeState|null
	 */
	public ?SaveCascadeState $cascade = null;
}//end class
