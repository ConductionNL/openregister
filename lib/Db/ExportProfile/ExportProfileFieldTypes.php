<?php

/**
 * OpenRegister ExportProfileFieldTypes
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\ExportProfile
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

namespace OCA\OpenRegister\Db\ExportProfile;

use OCA\OpenRegister\Db\FieldTypesFile;

/**
 * The column types of an export profile, in registration order.
 *
 * @spec exclude export profile plumbing moved out of the entity, not a capability of its own
 */
final class ExportProfileFieldTypes {

	/**
	 * Field name to Nextcloud entity type, read from export-profile-field-types.json beside this class.
	 *
	 * @return array<string, string> Field name => entity type, in registration order.
	 *
	 * @spec exclude entity plumbing: the column types moved out of the entity, not a capability of its own
	 */
	public static function types(): array {
		return FieldTypesFile::read(path: __DIR__ . '/export-profile-field-types.json');
	}//end types()
}//end class
