<?php

/**
 * OpenRegister ObjectEntityFieldTypes
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\ObjectEntity
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db\ObjectEntity;

use OCA\OpenRegister\Db\FieldTypesFile;

/**
 * The column types of an object, in registration order.
 *
 * @spec exclude an object plumbing moved out of the entity, not a capability of its own
 */
final class ObjectEntityFieldTypes {

	/**
	 * Field name to Nextcloud entity type, read from object-entity-field-types.json beside this class.
	 *
	 * @return array<string, string> Field name => entity type, in registration order.
	 *
	 * @spec exclude entity plumbing: the column types moved out of the entity, not a capability of its own
	 */
	public static function types(): array {
		return FieldTypesFile::read(path: __DIR__ . '/object-entity-field-types.json');
	}//end types()
}//end class
