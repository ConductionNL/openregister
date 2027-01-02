<?php

/**
 * ResolvedDelete: the row a delete found and whether it removes that row for good.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The two values ObjectService's delete hands on together: the permitted row and the permanence of the delete.
 *
 * A draft is always removed for good, with its files: a tombstone of unsent input serves nobody,
 * and on an archival schema the purge would refuse it for ever (decisions 180 and 216).
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class ResolvedDelete {

	/**
	 * Whether the delete removes the row for good.
	 *
	 * @var boolean
	 */
	public readonly bool $permanent;

	/**
	 * Constructor.
	 *
	 * @param ObjectEntity|null $row       The permitted row the delete found, or null when none was found.
	 * @param bool              $permanent Whether the caller asked for a permanent delete.
	 */
	public function __construct(
		public readonly ?ObjectEntity $row,
		bool $permanent,
	) {
		$this->permanent = ($permanent === true || ($row !== null && $row->isDraft() === true));
	}//end __construct()
}//end class
