<?php

/**
 * OpenRegister FlowVersionFieldTypes
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\FlowVersion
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

namespace OCA\OpenRegister\Db\FlowVersion;

use OCA\OpenRegister\Db\FieldTypesFile;

/**
 * The column types of a flow version, in registration order, and its API field order.
 *
 * @spec exclude flow version plumbing moved out of the entity, not a capability of its own
 */
final class FlowVersionFieldTypes {

	/**
	 * Field name to Nextcloud entity type, read from flow-version-field-types.json beside this class.
	 *
	 * @return array<string, string> Field name => entity type, in registration order.
	 *
	 * @spec exclude entity plumbing: the column types moved out of the entity, not a capability of its own
	 */
	public static function types(): array {
		return FieldTypesFile::read(path: __DIR__ . '/flow-version-field-types.json');
	}//end types()

	/**
	 * The serialised fields after the id, in API order; `semverSource` sits beside
	 * `semver` so a back-filled version can be distrusted correctly.
	 *
	 * @var string[]
	 */
	public const JSON_ORDER = [
		'flowUuid', 'version', 'semver', 'semverSource', 'status', 'definitionHash',
		'owner', 'organisation', 'publishedAt', 'publishedBy', 'deprecatedAt', 'created',
	];
}//end class
