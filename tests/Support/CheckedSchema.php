<?php

/**
 * Run the Core configuration check on a schema, as SchemaMapper does before a write.
 *
 * The schema entity only stores what `setConfiguration()` and `hydrate()` are
 * given; `ConfigurationCheck` validates it when the schema is written. A test of
 * what a write stores runs the same check after setting the configuration.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Support;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\AuthorizationRulesValidator;
use OCA\OpenRegister\Db\Schema\ConfigurationCheck;
use OCA\OpenRegister\Db\Schema\DeclaredActions;
use OCA\OpenRegister\Service\Calendar\CalendarDateDeclarationCheck;

/**
 * The schema after the Core configuration check settled its configuration.
 */
final class CheckedSchema {

	/**
	 * Settle the schema's unchecked configuration and return the schema.
	 *
	 * With the calendar date check Processes contributes, as the SchemaMapper the container builds has it.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return Schema The same schema.
	 */
	public static function settled(Schema $schema): Schema {
		(new ConfigurationCheck(calendarDates: new CalendarDateDeclarationCheck()))->settle(schema: $schema);

		return $schema;
	}//end settled()

	/**
	 * Validate the schema's authorization block as the Core check does on a write.
	 *
	 * Replaces the removed `Schema::validateAuthorization()`: the rules, the
	 * declared actions of the schema's configuration and its properties.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @throws \InvalidArgumentException When the block cannot hold.
	 *
	 * @return bool True when it holds.
	 */
	public static function authorizationIsValid(Schema $schema): bool {
		return (new AuthorizationRulesValidator(declaredActions: (new DeclaredActions())->names(configuration: $schema->getConfiguration())))->validate(
			authorization: $schema->getAuthorization(),
			properties: $schema->getProperties()
		);
	}//end authorizationIsValid()
}//end class
