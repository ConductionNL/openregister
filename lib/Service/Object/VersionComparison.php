<?php

/**
 * Compare two named versions of an object for the version-diff route.
 *
 * Resolves each side with VersionSides, finds the schema's relation fields
 * and compares the two states with VersionDiff. A relation's display name
 * comes from the object name cache, which answers only the names of objects
 * the reader may read, so the diff never reveals the name of an object the
 * reader could not open. VersionReadFilter withholds the properties the
 * reader may not read from both sides and masks explicit-reveal values.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\Schema;

/**
 * The field-level diff between two named versions of one object.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
 */
class VersionComparison {

	/**
	 * Constructor.
	 *
	 * @param VersionSides      $sides  Resolves a version name to the object data at it.
	 * @param VersionReadFilter $filter Withholds what the reader may not read, masks explicit-reveal values and names relations.
	 */
	public function __construct(
		private readonly VersionSides $sides,
		private readonly VersionReadFilter $filter,
	) {
	}//end __construct()

	/**
	 * The fields that differ between the pair's two versions, or null when the reader lacks either.
	 *
	 * @param DraftAccess $access The object, its schema and the reader.
	 * @param VersionPair $pair   The two version names.
	 *
	 * @return array<string, array<string, mixed>>|null The changed fields by name, or null.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
	 */
	public function changes(DraftAccess $access, VersionPair $pair): ?array {
		$states = $this->states(access: $access, pair: $pair);
		if ($states === null) {
			return null;
		}

		return $this->filter->masked(access: $access, diff: $this->diff(schema: $access->schema)->changes(old: $states[0], new: $states[1]));
	}//end changes()

	/**
	 * Every field of the pair's two versions, the unchanged ones marked `changed: false`; null when the reader lacks either.
	 *
	 * @param DraftAccess $access The object, its schema and the reader.
	 * @param VersionPair $pair   The two version names.
	 *
	 * @return array<string, array<string, mixed>>|null Every field by name, or null.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
	 */
	public function allFields(DraftAccess $access, VersionPair $pair): ?array {
		$states = $this->states(access: $access, pair: $pair);
		if ($states === null) {
			return null;
		}

		return $this->filter->masked(access: $access, diff: $this->diff(schema: $access->schema)->withUnchanged(old: $states[0], new: $states[1]));
	}//end allFields()

	/**
	 * The object data at both versions, or null when the reader lacks either.
	 *
	 * @param DraftAccess $access The object and the reader.
	 * @param VersionPair $pair   The two version names.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>}|null The older and newer data, or null.
	 */
	private function states(DraftAccess $access, VersionPair $pair): ?array {
		$old = $this->sides->dataAt(access: $access, name: $pair->from);
		$new = $this->sides->dataAt(access: $access, name: $pair->to);
		if ($old === null || $new === null) {
			return null;
		}

		return $this->filter->sides(access: $access, old: $old, new: $new);
	}//end states()

	/**
	 * The diff over the schema's relation fields, naming references through the name cache.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return VersionDiff The diff.
	 */
	private function diff(Schema $schema): VersionDiff {
		return new VersionDiff(relations: self::relationFields(schema: $schema), display: $this->filter->displayName(...));
	}//end diff()

	/**
	 * The names of the schema's properties that reference other objects.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return list<string> The relation field names.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
	 */
	public static function relationFields(Schema $schema): array {
		$fields = [];
		foreach ($schema->getProperties() as $name => $property) {
			if (is_array($property) === true && (isset($property['$ref']) === true || isset($property['items']['$ref']) === true)) {
				$fields[] = (string) $name;
			}
		}

		return $fields;
	}//end relationFields()
}//end class
