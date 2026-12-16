<?php

/**
 * The stateless rules of explicit reveal: which properties are explicit-reveal, their mask, and putting a
 * stored value back where a write sends its mask.
 *
 * Split out of ExplicitReveal, which keeps the per-request state (the `_reveal` grants and the trusted scope)
 * and delegates its static readers here. Every method reads only its arguments, so callers reach it
 * statically, as with the other stateless helpers listed in phpmd.xml.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\ExplicitRevealInterface;

/**
 * Which properties are explicit-reveal, and how their values are masked.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
final class ExplicitRevealRules {

	/**
	 * How many characters of the value the mask keeps.
	 */
	private const VISIBLE = 4;
	/**
	 * Whether a property definition makes it explicit-reveal. Only the
	 * `authorization.reveal` form counts: a property with an authorization
	 * block is one every read route filters (Schema::hasPropertyAuthorization),
	 * so a top-level `reveal` is ignored rather than half honoured.
	 *
	 * @param mixed $definition The property definition.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public static function isExplicit(mixed $definition): bool {
		if (is_array($definition) === false) {
			return false;
		}

		return self::isExplicitRules(rules: ($definition['authorization'] ?? null));
	}//end isExplicit()

	/**
	 * Whether a property's authorization block makes it explicit-reveal.
	 *
	 * @param mixed $rules The authorization block.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public static function isExplicitRules(mixed $rules): bool {
		return is_array($rules) === true && ($rules[ExplicitRevealInterface::KEY] ?? null) === ExplicitRevealInterface::EXPLICIT;
	}//end isExplicitRules()

	/**
	 * The explicit-reveal properties of a schema.
	 *
	 * @param Schema|null $schema The schema.
	 *
	 * @return array<int, string> The property names.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public static function explicitProperties(?Schema $schema): array {
		if ($schema === null) {
			return [];
		}

		$names = [];
		foreach ($schema->getProperties() as $name => $definition) {
			if (self::isExplicit(definition: $definition) === true) {
				$names[] = (string)$name;
			}
		}

		return $names;
	}//end explicitProperties()

	/**
	 * The mask of a value: its last four characters behind five stars. A value
	 * of at most twice that length shows no character at all, since its tail
	 * would be most (or all) of the value.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The mask, '' for an empty value.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public static function mask(mixed $value): string {
		if (is_scalar($value) === false) {
			return '';
		}

		$text = (string)$value;
		if ($text === '') {
			return '';
		}

		if (mb_strlen($text) <= 2 * self::VISIBLE) {
			return str_repeat('*', 5);
		}

		return str_repeat('*', 5) . mb_substr($text, -self::VISIBLE);
	}//end mask()

	/**
	 * Mask every explicit-reveal value of an object, with no grant: the routes
	 * that never reveal (GraphQL, access links, exports).
	 *
	 * @param Schema|null          $schema The object's schema.
	 * @param array<string, mixed> $object The object.
	 *
	 * @return array<string, mixed> The object, masked.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public static function maskAll(?Schema $schema, array $object): array {
		foreach (self::explicitProperties(schema: $schema) as $name) {
			if (self::hasSetValue(object: $object, name: $name) === true) {
				$object[$name] = self::mask(value: $object[$name]);
			}
		}

		return $object;
	}//end maskAll()

	/**
	 * Whether the object carries a value for this property that is not null or empty.
	 *
	 * @param array<string, mixed> $object The object.
	 * @param string               $name   The property.
	 *
	 * @return bool
	 */
	private static function hasSetValue(array $object, string $name): bool {
		return (array_key_exists($name, $object) === true && $object[$name] !== null && $object[$name] !== '');
	}//end hasSetValue()

	/**
	 * Mask the explicit-reveal values of a history entry's change set:
	 * `{prop: {old, new}}` or `{prop: value}`.
	 *
	 * @param Schema|null          $schema  The object's schema.
	 * @param array<string, mixed> $changed The change set.
	 *
	 * @return array<string, mixed> The change set, masked.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public static function maskChanges(?Schema $schema, array $changed): array {
		foreach (self::explicitProperties(schema: $schema) as $name) {
			if (array_key_exists($name, $changed) === false) {
				continue;
			}

			$changed[$name] = ExplicitRevealChangeMask::maskChange(change: $changed[$name]);
		}

		return $changed;
	}//end maskChanges()

	/**
	 * Put a stored value back where a write sends its mask.
	 *
	 * @param MaskedWrite $write The schema, the write payload and the stored object, unrendered.
	 *
	 * @return array<string, mixed> The payload.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public static function restoreMasked(MaskedWrite $write): array {
		$incoming = $write->incoming;
		foreach (array_intersect(self::explicitProperties(schema: $write->schema), array_keys($incoming), array_keys($write->stored)) as $name) {
			$incoming[$name] = self::unmasked(sent: $incoming[$name], stored: $write->stored[$name]);
		}

		return $incoming;
	}//end restoreMasked()

	/**
	 * The stored value when a write sent back its mask, otherwise what was sent.
	 *
	 * @param mixed $sent   The value in the write payload.
	 * @param mixed $stored The stored value.
	 *
	 * @return mixed The value to write.
	 */
	private static function unmasked(mixed $sent, mixed $stored): mixed {
		$mask = self::mask(value: $stored);
		if ($mask !== '' && $sent === $mask) {
			return $stored;
		}

		return $sent;
	}//end unmasked()
}//end class
