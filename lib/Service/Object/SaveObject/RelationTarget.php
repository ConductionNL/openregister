<?php

/**
 * The object a relation field points at: its UUID and the field that holds it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

/**
 * A related object's UUID and the relation field it was read from, for name resolution.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final readonly class RelationTarget {

	/**
	 * Constructor.
	 *
	 * @param string $uuid      The UUID of the related object.
	 * @param string $fieldName The relation field that holds it, for the log.
	 */
	public function __construct(
		public string $uuid,
		public string $fieldName,
	) {
	}//end __construct()
}//end class
