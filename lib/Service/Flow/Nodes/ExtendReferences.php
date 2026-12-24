<?php

/**
 * Replaces the references in an item's configured fields by the objects they name.
 *
 * Split out of ExtendInputNode, whose class complexity and coupling sat over
 * the configured thresholds. Behaviour and messages are unchanged.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FieldAssignment;
use OCA\OpenRegister\Service\Flow\FlowFieldPath;
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCP\IUser;
use RuntimeException;
use Throwable;

/**
 * The extend-references step's per-item work.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md
 */
class ExtendReferences {

	/**
	 * Constructor.
	 *
	 * @param FlowNodePresentation $presentation Translations.
	 * @param ExtendObjectRead     $reads        Reads one object as the acting identity.
	 */
	public function __construct(
		private readonly FlowNodePresentation $presentation,
		private readonly ExtendObjectRead $reads,
	) {
	}//end __construct()

	/**
	 * Every item, each with its references replaced by the objects.
	 *
	 * @param array                $items The input items.
	 * @param ExtendReferenceScope $scope The fields and the acting identity.
	 *
	 * @return array The extended items.
	 *
	 * @throws RuntimeException When a reference does not resolve.
	 */
	public function extendItems(array $items, ExtendReferenceScope $scope): array {
		$out = [];
		foreach ($items as $index => $item) {
			$out[] = FlowItems::item(
				json: $this->extendJson(json: (array)($item[FlowItems::JSON] ?? []), scope: $scope),
				options: new FlowItemOptions(binary: (array)($item[FlowItems::BINARY] ?? []), fromItemIndex: (int)$index)
			);
		}

		return $out;
	}//end extendItems()

	/**
	 * One item's record with the references in each configured field replaced by the objects.
	 *
	 * @param array                $json  The item's record.
	 * @param ExtendReferenceScope $scope The fields and the acting identity.
	 *
	 * @return array The extended record.
	 *
	 * @throws RuntimeException When a reference does not resolve.
	 */
	private function extendJson(array $json, ExtendReferenceScope $scope): array {
		foreach ($scope->properties as $property) {
			$value = FlowFieldPath::read(json: $json, path: $property);
			if (self::holdsReferences(value: $value) === false) {
				continue;
			}

			FlowFieldPath::assign(
				json: $json,
				write: new FieldAssignment(path: $property, value: $this->extend(owner: $scope->owner, field: new FieldAssignment(path: $property, value: $value)))
			);
		}

		return $json;
	}//end extendJson()

	/**
	 * Whether a value is a reference or a list of references to resolve.
	 *
	 * Absent, null and empty hold none; a keyed array is an object already.
	 *
	 * @param mixed $value The field's value.
	 *
	 * @return bool True when there is something to resolve.
	 */
	private static function holdsReferences(mixed $value): bool {
		if (self::isReference(value: $value) === true) {
			return true;
		}

		return self::isReferenceList(value: $value);
	}//end holdsReferences()

	/**
	 * Whether a value is a non-empty list of references.
	 *
	 * @param mixed $value The field's value.
	 *
	 * @return bool True for a list whose every entry is a reference.
	 */
	private static function isReferenceList(mixed $value): bool {
		if (is_array($value) === false || $value === [] || array_is_list($value) === false) {
			return false;
		}

		return array_filter($value, static fn (mixed $entry): bool => self::isReference(value: $entry) === false) === [];
	}//end isReferenceList()

	/**
	 * Whether a value is one reference: non-empty text or an id.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True for a reference.
	 */
	private static function isReference(mixed $value): bool {
		return is_int($value) === true || (is_string($value) === true && trim($value) !== '');
	}//end isReference()

	/**
	 * The object, or list of objects, a field's reference names.
	 *
	 * @param IUser           $owner The acting identity.
	 * @param FieldAssignment $field The field (for the message) and its value: one reference or a list of them.
	 *
	 * @return array The object, or the list of objects in the order of the references.
	 *
	 * @throws RuntimeException When a reference does not resolve for the acting identity.
	 */
	private function extend(IUser $owner, FieldAssignment $field): array {
		if (is_array($field->value) === false) {
			return $this->resolve(owner: $owner, reference: new FieldAssignment(path: $field->path, value: (string)$field->value));
		}

		return array_map(
			fn ($entry): array => $this->resolve(owner: $owner, reference: new FieldAssignment(path: $field->path, value: (string)$entry)),
			$field->value
		);
	}//end extend()

	/**
	 * Read one referenced object as the acting identity.
	 *
	 * A URL names its object by its last path segment, as the endpoint rule
	 * read it.
	 *
	 * @param IUser           $owner     The acting identity.
	 * @param FieldAssignment $reference The field (for the message) and the uuid, id or URL it holds.
	 *
	 * @return array The object.
	 *
	 * @throws RuntimeException When the object cannot be read.
	 */
	private function resolve(IUser $owner, FieldAssignment $reference): array {
		$identifier = self::identifierOf(reference: (string)$reference->value);

		try {
			$object = $this->reads->readAs(owner: $owner, identifier: $identifier);
		} catch (Throwable $e) {
			throw new RuntimeException($this->readFailure(where: [$identifier, $reference->path], error: $e), 0, $e);
		}

		return (array)$object->jsonSerialize();
	}//end resolve()

	/**
	 * The object identifier a reference names: itself, trimmed, or a URL's last path segment.
	 *
	 * @param string $reference The uuid, id or URL.
	 *
	 * @return string The identifier.
	 */
	private static function identifierOf(string $reference): string {
		$identifier = trim($reference);
		if (filter_var($identifier, FILTER_VALIDATE_URL) !== false) {
			$segments   = explode('/', rtrim($identifier, '/'));
			$identifier = (string)end($segments);
		}

		return $identifier;
	}//end identifierOf()

	/**
	 * The message of a reference that could not be read.
	 *
	 * @param array{0: string, 1: string} $where The object identifier and the field it was named in.
	 * @param Throwable                   $error Why the read failed.
	 *
	 * @return string The translated message.
	 */
	private function readFailure(array $where, Throwable $error): string {
		return $this->presentation->l10n->t(
			'The extend-references step could not read object "%1$s" in field "%2$s": %3$s',
			[$where[0], $where[1], $error->getMessage()]
		);
	}//end readFailure()
}//end class
