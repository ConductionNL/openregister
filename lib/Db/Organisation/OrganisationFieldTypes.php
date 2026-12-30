<?php

/**
 * OpenRegister OrganisationFieldTypes
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db\Organisation;

use OCA\OpenRegister\Db\FieldTypesFile;

/**
 * The column types of an organisation, in registration order.
 *
 * @spec exclude an organisation plumbing moved out of the entity, not a capability of its own
 */
final class OrganisationFieldTypes {

	/**
	 * Field name to Nextcloud entity type, read from organisation-field-types.json beside this class.
	 *
	 * Identity facet (ADR-022 §3): the statutory identifiers a leaf app
	 * used to keep in its own publisher/vendor record.
	 * Relationship facet.
	 *
	 * @return array<string, string> Field name => entity type, in registration order.
	 *
	 * @spec exclude entity plumbing: the column types moved out of the entity, not a capability of its own
	 */
	public static function types(): array {
		return FieldTypesFile::read(path: __DIR__ . '/organisation-field-types.json');
	}//end types()
}//end class
