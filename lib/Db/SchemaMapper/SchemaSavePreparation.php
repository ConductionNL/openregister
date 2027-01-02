<?php

/**
 * OpenRegister SchemaSavePreparation
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\SchemaMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema;

/**
 * Prepares a schema for its save checks: normalises its references, fills its identifiers and
 * required list, and validates and settles its configuration fields.
 *
 * @spec exclude schema mapper plumbing moved out of the mapper, not a capability of its own
 */
final class SchemaSavePreparation {

	/**
	 * Normalise references, fill defaults and settle the name and description fields.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 *
	 * @spec exclude schema mapper plumbing moved out of the mapper, not a capability of its own
	 */
	public static function prepare(Schema $schema): void {
		(new ReferenceNormaliser())->normalise(schema: $schema);
		$defaults = new SchemaDefaults();
		$defaults->ensureIdentifiers(schema: $schema);
		$fields = new ConfigurationFields(schema: $schema);
		$fields->validate();
		$defaults->buildRequired(schema: $schema);
		$fields->populate();
	}//end prepare()
}//end class
