<?php

/**
 * HiddenParents
 *
 * The parents a root read found hidden from the caller, with the property that names them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The answer of a `_roots=true` read of a hierarchy: the hierarchy's parent
 * property, and the parent uuids the caller may not read (ADR-011 Rule 2,
 * operation object).
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/changes/records-tree-view/specs/saved-search-views/spec.md#requirement-a-record-under-an-unreadable-parent-stays-visible
 */
final class HiddenParents
{

	/**
	 * Constructor.
	 *
	 * @param string             $parent The hierarchy's parent property.
	 * @param array<int, string> $uuids  The parent uuids the caller may not read.
	 */
	public function __construct(
		public readonly string $parent,
		public readonly array $uuids,
	) {
	}//end __construct()

	/**
	 * Whether a parent id is one of the hidden parents.
	 *
	 * @param string|null $parentId The id a record's parent property holds, null when none.
	 *
	 * @return bool True when the parent is hidden.
	 *
	 * @spec openspec/changes/records-tree-view/specs/saved-search-views/spec.md#requirement-a-record-under-an-unreadable-parent-stays-visible
	 */
	public function covers(?string $parentId): bool {
		return $parentId !== null && in_array($parentId, $this->uuids, true) === true;
	}//end covers()
}//end class
