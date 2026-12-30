<?php

/**
 * An object and the copy made of it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The stored object copied and the new object it was copied to.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
 */
final class ObjectCopyPair {

	/**
	 * Constructor.
	 *
	 * @param ObjectEntity $source The object copied.
	 * @param ObjectEntity $copy   The new object.
	 */
	public function __construct(
		public readonly ObjectEntity $source,
		public readonly ObjectEntity $copy,
	) {
	}//end __construct()
}//end class
