<?php

/**
 * OpenRegister CascadeLink
 *
 * One cascade property of a root, and once a child is looked up, its table and id.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\RegisterSchema;

/**
 * The root's table and cascade property, and the child table and id CascadeChildren is checking.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class CascadeLink {

	/**
	 * The table the property names; null when it does not resolve or before at().
	 *
	 * @var RegisterSchema|null
	 */
	public ?RegisterSchema $childTable = null;

	/**
	 * The referenced child id; empty before at().
	 *
	 * @var string
	 */
	public string $id = '';

	/**
	 * A link from a root's table through one cascade property, with no child yet.
	 *
	 * @param RegisterSchema  $owner    The root's table.
	 * @param CascadeProperty $property The property's name and definition.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		public readonly RegisterSchema $owner,
		public readonly CascadeProperty $property,
	) {
	}//end __construct()

	/**
	 * The same link, pointing at one child.
	 *
	 * @param RegisterSchema|null $childTable The table the property names; null when it does not resolve.
	 * @param string              $id         The referenced id.
	 *
	 * @return self A copy pointing at the child; this link is unchanged.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function at(?RegisterSchema $childTable, string $id): self {
		$link             = clone $this;
		$link->childTable = $childTable;
		$link->id         = $id;

		return $link;
	}//end at()
}//end class
