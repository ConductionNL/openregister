<?php

/**
 * OpenRegister EntityRelationFieldTypes
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\EntityRelation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\EntityRelation;

use OCA\OpenRegister\Db\FieldTypesFile;

/**
 * The column types of a entity relation, in registration order.
 *
 * @spec exclude entity relation plumbing moved out of the entity, not a capability of its own
 */
final class EntityRelationFieldTypes {

	/**
	 * Field name to Nextcloud entity type, read from entity-relation-field-types.json beside this class.
	 *
	 * @return array<string, string> Field name => entity type, in registration order.
	 *
	 * @spec exclude entity plumbing: the column types moved out of the entity, not a capability of its own
	 */
	public static function types(): array {
		return FieldTypesFile::read(path: __DIR__ . '/entity-relation-field-types.json');
	}//end types()
}//end class
