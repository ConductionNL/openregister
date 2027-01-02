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

use DateTime;
use OCA\OpenRegister\Db\Schema;
use OCP\AppFramework\Db\Entity;

/**
 * Prepares a schema for its save checks: normalises its references, fills its identifiers and
 * required list, and validates and settles its configuration fields; after the composition delta,
 * generates its facet configuration and, on an update, stamps it as updated; and tells whether an
 * update leaves the notification block as stored.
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

	/**
	 * Generate the facet configuration of a schema about to be inserted, after its composition delta.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 *
	 * @spec exclude schema mapper plumbing moved out of the mapper, not a capability of its own
	 */
	public static function finishCreate(Schema $schema): void {
		(new FacetConfiguration())->generate(schema: $schema);
	}//end finishCreate()

	/**
	 * Generate the facet configuration of a schema about to be updated, and stamp it as updated now.
	 *
	 * @param Schema $schema The schema being saved.
	 *
	 * @return void
	 *
	 * @spec exclude schema mapper plumbing moved out of the mapper, not a capability of its own
	 */
	public static function finishUpdate(Schema $schema): void {
		self::finishCreate(schema: $schema);
		$schema->setUpdated(new DateTime());
	}//end finishUpdate()

	/**
	 * Whether a save leaves the notification block exactly as stored.
	 *
	 * @param Schema $old The stored row.
	 * @param Entity $new The schema to save.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public static function keepsNotifications(Schema $old, Entity $new): bool {
		$key = 'x-openregister-notifications';

		return $new instanceof Schema
			&& (new SchemaAnnotation(schema: $old, key: $key))->value() === (new SchemaAnnotation(schema: $new, key: $key))->value();
	}//end keepsNotifications()
}//end class
