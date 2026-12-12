<?php

/**
 * What a new object entity is prepared from.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

use OCA\OpenRegister\Db\Schema;

/**
 * The schema, the sent payload and the save flags a create prepares its new entity from.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class ObjectCreation {
	/**
	 * Constructor.
	 *
	 * @param Schema          $schema  The schema of the new object.
	 * @param ObjectPayload   $payload The object data and the `@self` metadata.
	 * @param ObjectSaveFlags $flags   The save flags: the acting user, the system-identity stamp,
	 *                                 an explicit owner and a trusted organisation.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function __construct(
		public readonly Schema $schema,
		public readonly ObjectPayload $payload,
		public readonly ObjectSaveFlags $flags,
	) {
	}//end __construct()
}//end class
