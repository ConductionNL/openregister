<?php

/**
 * OpenRegister FieldValue
 *
 * A field name with the raw value read from the object data at that path.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

/**
 * A field path and the value found there, for relation-to-name resolution.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final readonly class FieldValue {

	/**
	 * Constructor.
	 *
	 * @param string $name The field path, also the schema property name.
	 * @param mixed $value The raw value at that path.
	 */
	public function __construct(
		public string $name,
		public mixed $value,
	) {
	}//end __construct()

	/**
	 * The raw value when it is a string, else null.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function text(): ?string {
		if (is_string($this->value) === true) {
			return $this->value;
		}

		return null;
	}//end text()

	/**
	 * The value of a simple field path as metadata text.
	 *
	 * A translatable property holds a LANGUAGE MAP, not a value: it is resolved
	 * to one string before json_encode turns it into markup a person then reads
	 * on the page ({@see LanguageMapText::metadataText()}). Any other array is
	 * converted to a JSON string to satisfy the ?string return type.
	 *
	 * @return string|null The text, or null when the field is missing.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function metadataText(): ?string {
		if (is_array($this->value) === false) {
			return $this->value;
		}

		return (new LanguageMapText(value: $this->value))->metadataText();
	}//end metadataText()
}//end class
