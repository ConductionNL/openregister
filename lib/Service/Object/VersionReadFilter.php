<?php

/**
 * Withhold from a version diff what the object withholds from its reader.
 *
 * Both sides of a comparison are raw object data: the object now, a state
 * rebuilt from the audit trail, or a draft merged onto the object. Before they
 * are compared, a property the reader may not read (a read rule, a lifecycle
 * hidden field) is dropped from both sides and a `writeOnly` property is
 * stripped, so neither its old nor its new value reaches the diff. After the
 * comparison the explicit-reveal values are masked, as they are on the object
 * and in its history. A relation's display name comes from the name cache,
 * which answers only the names of objects the reader may read. The probe is the one HistoryEntryRedactor uses: the
 * object's own data, every key either side holds, and the record's metadata
 * as `@self`, so property rules match as they do on the object read.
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

use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectNameCacheInterface;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealRules;

/**
 * The reader's view of the two sides of a version comparison.
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
 */
class VersionReadFilter {

	/**
	 * Constructor.
	 *
	 * @param PropertyAccessInterface  $properties The property read rules and `writeOnly` flags.
	 * @param ObjectNameCacheInterface $names      The names of the objects the reader may read.
	 */
	public function __construct(
		private readonly PropertyAccessInterface $properties,
		private readonly ObjectNameCacheInterface $names,
	) {
	}//end __construct()

	/**
	 * Both sides without the properties the reader may not read and without `writeOnly` ones.
	 *
	 * @param DraftAccess          $access The object, its schema and the reader.
	 * @param array<string, mixed> $old    The older side's data.
	 * @param array<string, mixed> $new    The newer side's data.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The two sides as the reader may see them.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
	 */
	public function sides(DraftAccess $access, array $old, array $new): array {
		$hidden = $this->hiddenProperties(access: $access, keys: array_keys($old + $new));

		return [$this->readable(access: $access, data: $old, hidden: $hidden), $this->readable(access: $access, data: $new, hidden: $hidden)];
	}//end sides()

	/**
	 * A diff with every explicit-reveal value masked.
	 *
	 * @param DraftAccess                         $access The object, its schema and the reader.
	 * @param array<string, array<string, mixed>> $diff   The fields by name, `{old, new}` each.
	 *
	 * @return array<string, mixed> The diff as the reader may see it.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
	 */
	public function masked(DraftAccess $access, array $diff): array {
		return ExplicitRevealRules::maskChanges(schema: $access->schema, changed: $diff);
	}//end masked()

	/**
	 * The display name of a referenced object, or null when the reader may not read it.
	 *
	 * The name cache answers only the names of objects the reader may read, so
	 * the diff never reveals the name of an object the reader could not open.
	 *
	 * @param string $id The referenced object's id.
	 *
	 * @return string|null The name, or null when unknown or not readable.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-the-system-must-support-version-comparison-with-visual-diffs
	 */
	public function displayName(string $id): ?string {
		return ($this->names->getMultipleObjectNames(identifiers: [$id])[$id] ?? null);
	}//end displayName()

	/**
	 * The property names the reader may not read on this object.
	 *
	 * @param DraftAccess     $access The object, its schema and the reader.
	 * @param array<int, int|string> $keys   Every key either side holds.
	 *
	 * @return list<string> The hidden property names.
	 */
	private function hiddenProperties(DraftAccess $access, array $keys): array {
		$probe = $access->object->getObject();
		foreach ($keys as $key) {
			$key = (string) $key;
			if (str_starts_with($key, '@') === false && array_key_exists($key, $probe) === false) {
				$probe[$key] = null;
			}
		}

		// Property rules match on the record's own metadata, as on the object read.
		$probe['@self'] = $access->object->getObjectArray();
		$visible        = $this->properties->filterReadableProperties(schema: $access->schema, object: $probe);

		$hidden = [];
		foreach (array_keys($probe) as $key) {
			$key = (string) $key;
			if (str_starts_with($key, '@') === false && array_key_exists($key, $visible) === false) {
				$hidden[] = $key;
			}
		}

		return $hidden;
	}//end hiddenProperties()

	/**
	 * One side without the hidden and the `writeOnly` properties.
	 *
	 * @param DraftAccess          $access The object, its schema and the reader.
	 * @param array<string, mixed> $data   The side's data.
	 * @param list<string>         $hidden The property names the reader may not read.
	 *
	 * @return array<string, mixed> The side as the reader may see it.
	 */
	private function readable(DraftAccess $access, array $data, array $hidden): array {
		return $this->properties->stripWriteOnlyProperties(schema: $access->schema, object: array_diff_key($data, array_flip($hidden)));
	}//end readable()
}//end class
