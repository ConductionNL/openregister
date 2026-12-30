<?php

/**
 * Resolves the slugs a seed object names in its reference properties to uuids.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-11-30-aggregation-dialect-repair/tasks.md#6-adjacent-repair-a--seed-ref-resolution
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use Closure;
use OCA\OpenRegister\Db\Schema;
use Psr\Log\LoggerInterface;

/**
 * Seed objects are written without the object save path, so a reference property that
 * names its target by slug used to land as the raw slug. This walks the schema's
 * reference properties (a property with a `$ref`, or an array whose items have one) and
 * replaces each slug with the uuid the lookup finds. A uuid is kept as it is; a slug the
 * lookup cannot find is kept as written, with a warning naming the property and the slug.
 *
 * @spec openspec/changes/archive/2026-11-30-aggregation-dialect-repair/tasks.md#6-adjacent-repair-a--seed-ref-resolution
 */
final class SeedReferenceResolver {

	/**
	 * A uuid, any version, any case.
	 */
	private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

	/**
	 * Constructor.
	 *
	 * @param Closure         $lookup Finds a uuid: fn (string $targetSchema, string $slug): ?string.
	 * @param LoggerInterface $logger Receives the unresolved references.
	 *
	 * @spec openspec/changes/archive/2026-11-30-aggregation-dialect-repair/tasks.md#6-adjacent-repair-a--seed-ref-resolution
	 */
	public function __construct(
		private readonly Closure $lookup,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The seed object with its reference slugs replaced by uuids where they resolve.
	 *
	 * @param array<string, mixed> $data   The seed object.
	 * @param Schema|null          $schema The schema the object belongs to: its properties, and its slug for the warning.
	 *
	 * @return array<string, mixed> The object.
	 *
	 * @spec openspec/changes/archive/2026-11-30-aggregation-dialect-repair/tasks.md#6-adjacent-repair-a--seed-ref-resolution
	 */
	public function resolve(array $data, ?Schema $schema): array {
		$schemaSlug = (string)$schema?->getSlug();
		foreach (($schema?->getProperties() ?? []) as $name => $property) {
			if (is_array($property) === false || array_key_exists($name, $data) === false) {
				continue;
			}

			$site         = $this->siteOf(property: $property, site: new SeedReferenceSite(schemaSlug: $schemaSlug, property: (string)$name));
			$data[$name] = $this->resolveProperty(value: $data[$name], site: $site);
		}

		return $data;
	}//end resolve()

	/**
	 * The site with the target a reference property points to, or null when the property is no reference.
	 *
	 * @param array<string, mixed> $property The property.
	 * @param SeedReferenceSite    $site     The schema and the property, without a target.
	 *
	 * @return SeedReferenceSite|null The site with its target, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-30-aggregation-dialect-repair/tasks.md#6-adjacent-repair-a--seed-ref-resolution
	 */
	private function siteOf(array $property, SeedReferenceSite $site): ?SeedReferenceSite {
		$target = $this->scalarTarget(property: $property);
		if ($target !== null) {
			return $site->withTarget(target: $target, list: false);
		}

		$target = $this->itemsTarget(property: $property);
		if ($target !== null) {
			return $site->withTarget(target: $target, list: true);
		}

		return null;
	}//end siteOf()

	/**
	 * One property's value resolved: a single reference, each item of an array reference, or
	 * the value as it is when the property is no reference.
	 *
	 * @param mixed                  $value The value.
	 * @param SeedReferenceSite|null $site  Where the reference points, or null when the property is no reference.
	 *
	 * @return mixed The value.
	 *
	 * @spec openspec/changes/archive/2026-11-30-aggregation-dialect-repair/tasks.md#6-adjacent-repair-a--seed-ref-resolution
	 */
	private function resolveProperty(mixed $value, ?SeedReferenceSite $site): mixed {
		if ($site === null) {
			return $value;
		}

		if ($site->list === false) {
			return $this->resolveValue(value: $value, site: $site);
		}

		if (is_array($value) === true) {
			return array_map(fn (mixed $item): mixed => $this->resolveValue(value: $item, site: $site), $value);
		}

		return $value;
	}//end resolveProperty()

	/**
	 * The schema a single reference property points to, or null when it is not one.
	 *
	 * @param array<string, mixed> $property The property.
	 *
	 * @return string|null The target schema reference.
	 *
	 * @spec openspec/changes/archive/2026-11-30-aggregation-dialect-repair/tasks.md#6-adjacent-repair-a--seed-ref-resolution
	 */
	private function scalarTarget(array $property): ?string {
		if ($this->referenceOf(value: $property['$ref'] ?? null) === null || ($property['type'] ?? null) === 'array') {
			return null;
		}

		return $this->referenceOf(value: $property['$ref']);
	}//end scalarTarget()

	/**
	 * The schema the items of an array reference property point to, or null when it is not one.
	 *
	 * @param array<string, mixed> $property The property.
	 *
	 * @return string|null The target schema reference.
	 *
	 * @spec openspec/changes/archive/2026-11-30-aggregation-dialect-repair/tasks.md#6-adjacent-repair-a--seed-ref-resolution
	 */
	private function itemsTarget(array $property): ?string {
		if (($property['type'] ?? null) !== 'array' || is_array($property['items'] ?? null) === false) {
			return null;
		}

		return $this->referenceOf(value: $property['items']['$ref'] ?? null);
	}//end itemsTarget()

	/**
	 * The schema a `$ref` names: its last path segment, the id of a stored schema whose
	 * `$ref` was saved as that id, or null for no reference.
	 *
	 * @param mixed $value The `$ref` value.
	 *
	 * @return string|null The slug or id.
	 *
	 * @spec openspec/changes/archive/2026-11-30-aggregation-dialect-repair/tasks.md#6-adjacent-repair-a--seed-ref-resolution
	 */
	private function referenceOf(mixed $value): ?string {
		if (is_int($value) === true && $value > 0) {
			return (string)$value;
		}

		if (is_string($value) === false) {
			return null;
		}

		return $this->lastSegment(value: $value);
	}//end referenceOf()

	/**
	 * The last path segment of a `$ref`, without `#` and trailing slashes, or null when empty.
	 *
	 * @param string $value The `$ref` value.
	 *
	 * @return string|null The slug or id.
	 *
	 * @spec openspec/changes/archive/2026-11-30-aggregation-dialect-repair/tasks.md#6-adjacent-repair-a--seed-ref-resolution
	 */
	private function lastSegment(string $value): ?string {
		$segments = explode('/', rtrim($value, '/#'));
		$slug     = trim((string)end($segments), '#');

		if ($slug === '') {
			return null;
		}

		return $slug;
	}//end lastSegment()

	/**
	 * One value resolved: a uuid or a non-string stays, a slug becomes the uuid it names.
	 *
	 * @param mixed             $value The value.
	 * @param SeedReferenceSite $site  The target schema, and the schema and property for the warning.
	 *
	 * @return mixed The value.
	 *
	 * @spec openspec/changes/archive/2026-11-30-aggregation-dialect-repair/tasks.md#6-adjacent-repair-a--seed-ref-resolution
	 */
	private function resolveValue(mixed $value, SeedReferenceSite $site): mixed {
		if (self::isSlug(value: $value) === false) {
			return $value;
		}

		$uuid = ($this->lookup)($site->target, $value);
		if (is_string($uuid) === true && $uuid !== '') {
			return $uuid;
		}

		$this->warnUnresolved(value: $value, site: $site);

		return $value;
	}//end resolveValue()

	/**
	 * Whether a value is a slug to look up: a non-blank string that is not already a uuid.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True when it should be looked up.
	 *
	 * @spec openspec/changes/archive/2026-11-30-aggregation-dialect-repair/tasks.md#6-adjacent-repair-a--seed-ref-resolution
	 */
	private static function isSlug(mixed $value): bool {
		return is_string($value) === true && trim($value) !== '' && preg_match(self::UUID, $value) !== 1;
	}//end isSlug()

	/**
	 * Logs a slug that named no object; the seed keeps it as written.
	 *
	 * @param string            $value The slug.
	 * @param SeedReferenceSite $site  The target schema, the schema and the property.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-aggregation-dialect-repair/tasks.md#6-adjacent-repair-a--seed-ref-resolution
	 */
	private function warnUnresolved(string $value, SeedReferenceSite $site): void {
		$this->logger->warning(
			message: sprintf(
				'[ImportHandler] Seed reference "%s" on property "%s" of schema "%s" did not resolve to a "%s" object; it was kept as written',
				$value,
				$site->property,
				$site->schemaSlug,
				$site->target
			),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end warnUnresolved()
}//end class
