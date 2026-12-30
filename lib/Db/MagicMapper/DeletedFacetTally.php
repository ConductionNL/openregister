<?php

/**
 * DeletedFacetTally: how many deleted objects of a trash walk sit in each register and schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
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

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The register and schema buckets of the deleted objects one trash walk found.
 *
 * The deleted page offers them as pickers (nextcloud-vue's endpoint source reads
 * `[{ value, count }]` per field), so a reader filters by a register or schema
 * the bin actually holds. The buckets count every object of the walk, not only
 * the page, and the most common value comes first.
 *
 * @spec openspec/changes/declarative-pages-own-gap-3/specs/openregister-app-manifest/spec.md#requirement-the-deleted-items-and-avg-pages-are-declared-pages
 */
final class DeletedFacetTally
{

	/**
	 * The buckets of a walk's objects.
	 *
	 * @param list<ObjectEntity> $objects The deleted objects the walk found.
	 *
	 * @return array{register: list<array{value: string, count: int}>, schema: list<array{value: string, count: int}>}
	 *         Per field, one bucket per id with how many objects carry it.
	 *
	 * @spec openspec/changes/declarative-pages-own-gap-3/specs/openregister-app-manifest/spec.md#requirement-the-deleted-items-and-avg-pages-are-declared-pages
	 */
	public static function of(array $objects): array {
		return [
			'register'  => self::buckets(values: array_map(static fn (ObjectEntity $object): ?string => $object->getRegister(), $objects)),
			'schema'    => self::buckets(values: array_map(static fn (ObjectEntity $object): ?string => $object->getSchema(), $objects)),
			'deletedBy' => self::buckets(values: array_map(static fn (ObjectEntity $object): ?string => self::deleter(object: $object), $objects)),
		];
	}//end of()

	/**
	 * Who an object's deletion marker names as the deleter, or null.
	 *
	 * @param ObjectEntity $object A deleted object.
	 *
	 * @return string|null The deleter's user id.
	 */
	private static function deleter(ObjectEntity $object): ?string {
		return DeletionMoment::deleter(marker: $object->getDeleted());
	}//end deleter()

	/**
	 * Count the non-empty values, most common first, ties by value.
	 *
	 * @param list<string|null> $values One value per object.
	 *
	 * @return list<array{value: string, count: int}> The buckets.
	 */
	private static function buckets(array $values): array {
		$present = array_filter($values, static fn (?string $value): bool => $value !== null && $value !== '');
		$counts  = array_count_values(array_map('strval', $present));
		uksort($counts, static fn (int|string $a, int|string $b): int => [$counts[$b], (string) $a] <=> [$counts[$a], (string) $b]);

		return array_map(
			static fn (int|string $value, int $count): array => ['value' => (string) $value, 'count' => $count],
			array_keys($counts),
			array_values($counts)
		);
	}//end buckets()
}//end class
