<?php

/**
 * ExpiryDeclaration: one reading of a schema's `x-openregister.expiry` block.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Retention
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Retention;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ValidationException;

/**
 * What expiry means for a schema's objects: delete them, or anonymise them
 * keeping a named set of properties, optionally decided per object by a
 * property's value.
 *
 * ```json
 * "x-openregister": { "expiry": { "action": "anonymise", "keep": ["reference"], "actionField": "retentionMethod" } }
 * ```
 *
 * A schema without the block has not opted in; `expires` then keeps meaning
 * what it meant before and nothing here touches it.
 */
final class ExpiryDeclaration {

	/**
	 * The schema configuration key that holds the block.
	 */
	public const ANNOTATION = 'x-openregister';

	/**
	 * The key of the expiry block inside the annotation.
	 */
	public const KEY = 'expiry';

	public const ACTION_DELETE = 'delete';

	public const ACTION_ANONYMISE = 'anonymise';

	/**
	 * Put the object in the archive: read-only, out of the working views, still readable and searchable.
	 */
	public const ACTION_ARCHIVE = 'archive';

	/**
	 * Keep the object for good: the sweep clears its expiry and never takes it again.
	 */
	public const ACTION_KEEP = 'keep_indefinite';

	/**
	 * The actions an expiry block may name.
	 */
	public const ACTIONS = [self::ACTION_DELETE, self::ACTION_ANONYMISE, self::ACTION_ARCHIVE, self::ACTION_KEEP];

	/**
	 * Other names an object's action field may carry, as a retention rule register writes them (openregister#2743).
	 */
	public const ACTION_ALIASES = ['destroy' => self::ACTION_DELETE];

	/**
	 * Keys that identify an object rather than answer anything; an anonymisation never empties them.
	 */
	private const IDENTITY_KEYS = ['id', '@self'];

	/**
	 * Build a declaration from a validated block.
	 *
	 * @param string             $action      The default action.
	 * @param array<int, string> $keep        The properties an anonymisation keeps.
	 * @param string|null        $actionField The property whose value overrides the action per object.
	 */
	private function __construct(
		public readonly string $action,
		public readonly array $keep,
		public readonly ?string $actionField,
	) {
	}//end __construct()

	/**
	 * The raw expiry block a schema configuration carries, or null when the schema did not opt in.
	 *
	 * @param array|null $configuration The schema configuration.
	 *
	 * @return mixed The block as written, or null when absent.
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public static function rawBlock(?array $configuration): mixed {
		$annotation = ($configuration[self::ANNOTATION] ?? null);
		if (is_array($annotation) === false) {
			return null;
		}

		return ($annotation[self::KEY] ?? null);
	}//end rawBlock()

	/**
	 * What is wrong with an expiry block, as messages; an empty list when it is valid or absent.
	 *
	 * @param mixed                $block      The block as written (null when absent).
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return array<int, string> The faults.
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public static function faults(mixed $block, array $properties): array {
		if ($block === null) {
			return [];
		}

		if (is_array($block) === false) {
			return ['expiry must be an object with an action.'];
		}

		return array_merge(
			self::actionFaults(action: ($block['action'] ?? null)),
			self::keepFaults(keep: ($block['keep'] ?? []), properties: $properties),
			self::actionFieldFaults(field: ($block['actionField'] ?? null), properties: $properties)
		);
	}//end faults()

	/**
	 * The declaration of a schema, or null when it did not opt in or its block is invalid.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return self|null The declaration.
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public static function of(Schema $schema): ?self {
		$block = self::validBlock(schema: $schema);
		if ($block === null) {
			return null;
		}

		return new self(
			action: (string)$block['action'],
			keep: array_values(array_map('strval', ($block['keep'] ?? []))),
			actionField: self::actionFieldOf(block: $block)
		);
	}//end of()

	/**
	 * The expiry block of a schema when it opted in with a valid one, else null.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return mixed The valid block, or null.
	 */
	private static function validBlock(Schema $schema): mixed {
		$configuration = $schema->getConfiguration();
		if (is_array($configuration) === false) {
			return null;
		}

		$block = self::rawBlock(configuration: $configuration);
		if ($block === null || self::faults(block: $block, properties: $schema->getProperties()) !== []) {
			return null;
		}

		return $block;
	}//end validBlock()

	/**
	 * The per-object action field a valid block names, or null when it names none.
	 *
	 * @param array<string, mixed> $block The valid block.
	 *
	 * @return string|null The field.
	 */
	private static function actionFieldOf(array $block): ?string {
		$field = ($block['actionField'] ?? null);
		if (is_string($field) === true && $field !== '') {
			return $field;
		}

		return null;
	}//end actionFieldOf()

	/**
	 * The action for one object: its action field's value when that is a known action (or alias), else the default.
	 *
	 * @param array<string, mixed> $data The object's data.
	 *
	 * @return string One of {@see self::ACTIONS}.
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function actionFor(array $data): string {
		if ($this->actionField === null) {
			return $this->action;
		}

		return (self::knownAction(value: ($data[$this->actionField] ?? null)) ?? $this->action);
	}//end actionFor()

	/**
	 * The action a written value names, resolving aliases; null when it names none.
	 *
	 * @param mixed $value The value of the action field.
	 *
	 * @return string|null One of {@see self::ACTIONS}, or null.
	 */
	private static function knownAction(mixed $value): ?string {
		if (is_string($value) === false) {
			return null;
		}

		if (isset(self::ACTION_ALIASES[$value]) === true) {
			return self::ACTION_ALIASES[$value];
		}

		if (in_array($value, self::ACTIONS, true) === true) {
			return $value;
		}

		return null;
	}//end knownAction()

	/**
	 * The data an anonymisation leaves: kept properties and the object's id as they are, every other property emptied.
	 *
	 * A nested object or list becomes empty, anything else null, so the shape
	 * of the object stays readable while its answers are gone.
	 *
	 * @param array<string, mixed> $data The object's data.
	 *
	 * @return array<string, mixed> The anonymised data.
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function anonymised(array $data): array {
		$out = [];
		foreach ($data as $key => $value) {
			if (in_array((string)$key, $this->keep, true) === true || in_array((string)$key, self::IDENTITY_KEYS, true) === true) {
				$out[$key] = $value;
				continue;
			}

			$out[$key] = self::emptied(value: $value);
		}

		return $out;
	}//end anonymised()

	/**
	 * Store `@self.expires` on an object of an opted-in schema; leave other schemas' objects as they are.
	 *
	 * An empty value clears the expiry. A value that is not an ISO 8601 date is refused,
	 * not dropped, so a caller is never told its expiry was saved when it was not.
	 *
	 * @param Schema               $schema   The object's schema.
	 * @param ObjectEntity         $object   The object being saved.
	 * @param array<string, mixed> $selfData The caller's `@self` block.
	 *
	 * @return void
	 *
	 * @throws ValidationException When the expiry is not a date.
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public static function stampRequestedExpiry(Schema $schema, ObjectEntity $object, array $selfData): void {
		if (array_key_exists('expires', $selfData) === false || self::of(schema: $schema) === null) {
			return;
		}

		$object->setExpires(self::requestedExpiry(requested: $selfData['expires']));
	}//end stampRequestedExpiry()

	/**
	 * The expiry a caller asked for: null for an empty value, else the date it names.
	 *
	 * @param mixed $requested The value of `@self.expires`.
	 *
	 * @return DateTime|null The expiry, or null to clear it.
	 *
	 * @throws ValidationException When the value is not a date.
	 */
	private static function requestedExpiry(mixed $requested): ?DateTime {
		if ($requested === null || $requested === '') {
			return null;
		}

		$parsed = self::parsedDate(value: $requested);
		if ($parsed === false) {
			throw new ValidationException(message: '@self.expires must be a date and time, for example 2026-12-31T00:00:00+00:00.');
		}

		return DateTime::createFromInterface($parsed);
	}//end requestedExpiry()

	/**
	 * A value read as an ISO 8601 date, or false when it does not read as one.
	 *
	 * @param mixed $value The value.
	 *
	 * @return DateTime|false The date, or false.
	 */
	private static function parsedDate(mixed $value): DateTime|false {
		if (is_string($value) === false || preg_match('/^\d{4}-\d{2}-\d{2}/', trim($value)) !== 1) {
			return false;
		}

		return date_create(trim($value));
	}//end parsedDate()

	/**
	 * Faults of the action.
	 *
	 * @param mixed $action The action as written.
	 *
	 * @return array<int, string>
	 */
	private static function actionFaults(mixed $action): array {
		if (is_string($action) === true && in_array($action, self::ACTIONS, true) === true) {
			return [];
		}

		return [
			sprintf(
				'expiry.action "%s" is not allowed; use one of: %s.',
				self::describe(value: $action),
				implode(', ', self::ACTIONS)
			),
		];
	}//end actionFaults()

	/**
	 * Faults of the kept-properties list.
	 *
	 * @param mixed                $keep       The list as written.
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return array<int, string>
	 */
	private static function keepFaults(mixed $keep, array $properties): array {
		if (is_array($keep) === false || array_is_list($keep) === false) {
			return ['expiry.keep must be a list of property names.'];
		}

		$faults = [];
		foreach ($keep as $name) {
			if (self::isProperty(name: $name, properties: $properties) === false) {
				$faults[] = sprintf('expiry.keep names "%s", which is not a property of this schema.', self::describe(value: $name));
			}
		}

		return $faults;
	}//end keepFaults()

	/**
	 * Faults of the per-object action field.
	 *
	 * @param mixed                $field      The field as written (null when absent).
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return array<int, string>
	 */
	private static function actionFieldFaults(mixed $field, array $properties): array {
		if ($field === null) {
			return [];
		}

		if (self::isProperty(name: $field, properties: $properties) === false) {
			return [sprintf('expiry.actionField names "%s", which is not a property of this schema.', self::describe(value: $field))];
		}

		return [];
	}//end actionFieldFaults()

	/**
	 * Whether a written name is a property of the schema.
	 *
	 * @param mixed                $name       The name as written.
	 * @param array<string, mixed> $properties The schema's properties.
	 *
	 * @return bool
	 */
	private static function isProperty(mixed $name, array $properties): bool {
		return is_string($name) === true && array_key_exists($name, $properties) === true;
	}//end isProperty()

	/**
	 * A written value as text for a message: itself when scalar, else its type.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function describe(mixed $value): string {
		if (is_scalar($value) === true) {
			return (string)$value;
		}

		return gettype($value);
	}//end describe()

	/**
	 * The empty value of the same kind.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array|null An empty array for an object or list, else null.
	 */
	private static function emptied(mixed $value): ?array {
		if (is_array($value) === false) {
			return null;
		}

		return [];
	}//end emptied()
}//end class
