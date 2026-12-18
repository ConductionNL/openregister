<?php

/**
 * One identifier lookup in the object index.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * The identifier ObjectIndexMapper::locate() looks for, whether a soft-deleted row
 * counts, and the register to stay inside.
 *
 * @spec openspec/changes/object-write-at-instance-floor/tasks.md
 */
final readonly class ObjectIndexProbe {
	/**
	 * Constructor.
	 *
	 * @param string   $identifier      The uuid, slug or uri.
	 * @param bool     $includeDeleted  Whether a soft-deleted row counts.
	 * @param int|null $registerIdScope The register to stay inside, or null for every register.
	 */
	public function __construct(
		public string $identifier,
		public bool $includeDeleted,
		public ?int $registerIdScope,
	) {
	}//end __construct()
}//end class
