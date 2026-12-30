<?php

/**
 * SchemaTypeConverterInterface: what callers outside the Service component ask of SchemaTypeConverter.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * Schema-typed reads of a raw column value, and the PATCH-side restore of
 * untouched string-typed JSON values.
 *
 * @spec openspec/specs/schema-driven-read-coercion/spec.md
 */
interface SchemaTypeConverterInterface {

	/**
	 * The read type of a string-stored property whose JSON container text reads back decoded.
	 *
	 * A property without a declared type, and a translatable one (stored as its locale map),
	 * read this way. A property that declares `type: string` reads back exactly as stored.
	 *
	 * @spec openspec/specs/schema-driven-read-coercion/spec.md
	 */
	public const DECODED_STRING = 'string-json-container';

	/**
	 * The read type of a property that declares no type: its column holds JSON,
	 * decoded to whatever JSON type was written. A value that is not JSON (a row
	 * written before the property's column became JSON) reads as stored.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public const UNTYPED = 'untyped-json';

	/**
	 * Convert a raw column value to the PHP type its schema property declares.
	 *
	 * @param mixed  $value      The raw column value as returned by the DB driver.
	 * @param string $schemaType The declared JSON-Schema property type.
	 *
	 * @return mixed The schema-typed PHP value.
	 *
	 * @spec openspec/specs/schema-driven-read-coercion/spec.md
	 */
	public function convertValue(mixed $value, string $schemaType): mixed;

	/**
	 * Restore untouched string-typed properties that the read decoded into arrays.
	 *
	 * A key without a property definition is left exactly as it is, so a caller that must keep the keys it
	 * was sent passes the definitions without those keys.
	 *
	 * @param array $data       The object data about to be saved.
	 * @param array $properties The property definitions to restore by, keyed by property name.
	 *
	 * @return array The data with untouched string-typed JSON values restored to their stored form.
	 *
	 * @spec openspec/specs/schema-driven-read-coercion/spec.md
	 */
	public function restoreStringTypedValues(array $data, array $properties): array;
}//end interface
