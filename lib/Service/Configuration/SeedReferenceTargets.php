<?php

/**
 * The stored or fresh UUID of every seed another seed references.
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
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use Closure;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Resolves `@ref:<slug>` seed-reference tokens to the UUIDs of their targets.
 *
 * Seed objects declare relationships to sibling seed objects by slug using
 * the `@ref:<slug>` token (or the disambiguated `@ref:<schema-slug>:<slug>`
 * form) in any property value. The referenced schema properties are normally
 * constrained to `format: uuid`, so a literal slug token would fail
 * validation when the object is saved. This runs before the object-import
 * loop and:
 *
 *  1. Assigns every referenced target object a stable UUID, reusing the
 *     UUID of an already-imported object with the same register+schema+slug
 *     (so re-imports stay idempotent), otherwise its declared id or a fresh
 *     v4 UUID, and writes it into `@self.id` so the save keeps that exact id.
 *  2. Replaces every `@ref:` token in object property values with the
 *     resolved target UUID.
 *
 * Unresolvable or ambiguous tokens are left untouched and logged as a
 * warning, so the subsequent schema validation surfaces them rather than
 * silently dropping the relationship. Objects that are never referenced are
 * left exactly as-is.
 *
 * Moved out of ImportHandler unchanged. The import still decides which
 * register and schema a seed is stored under, and passes that answer in.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class SeedReferenceTargets
{

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService Finds an already-stored seed.
	 * @param LoggerInterface           $logger        The logger.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly LoggerInterface $logger
	) {
	}//end __construct()

	/**
	 * Resolve the `@ref:` tokens of a configuration's seed objects.
	 *
	 * @param array   $data    The configuration data.
	 * @param Closure $tableOf Gives the register and schema a seed is stored under, or null when it is not stored:
	 *                         `fn (array $seed): ?RegisterSchema`.
	 *
	 * @return array The data with target `@self.id` populated and `@ref:` tokens resolved.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function resolve(array $data, Closure $tableOf): array {
		$objects = ($data['components']['objects'] ?? null);
		$index = $this->seedReferenceIndex(objects: $objects);
		if ($index === null) {
			return $data;
		}

		$targetIds = $this->referenceTargetIds(targets: $this->referencedSeeds(objects: $objects, index: $index), tableOf: $tableOf);
		foreach ($targetIds as $position => $uuid) {
			$objects[$position]['@self']['id'] = $uuid;
			$index->record(self: $objects[$position]['@self']);
		}

		$data['components']['objects'] = $index->replaceInObjects(objects: $objects);
		return $data;
	}//end resolve()

	/**
	 * Look up the UUID of an already-imported object with the given
	 * register + schema + slug, so re-imports reuse the same identity.
	 *
	 * @param RegisterSchema $table The resolved register and schema.
	 * @param string         $slug  The seed object slug.
	 *
	 * @return string|null The existing object UUID, or null when none exists.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function findExistingSeedUuid(RegisterSchema $table, string $slug): ?string {
		try {
			$results = $this->objectService->searchObjects(query: $this->seedSlugQuery(table: $table, slug: $slug), _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			return null;
		}

		if (is_array($results) === false || count($results) === 0) {
			return null;
		}

		return $this->storedSeedUuid(existing: $results[0]);
	}//end findExistingSeedUuid()

	/**
	 * The reference index of the listed seed objects, or null when there is nothing to resolve.
	 *
	 * Only genuine reference targets get a pre-resolved identity, and the
	 * work is skipped entirely when no object references another.
	 *
	 * @param mixed $objects The raw `components.objects` list.
	 *
	 * @return SeedReferenceIndex|null The index, or null when the list is absent or references nothing.
	 */
	private function seedReferenceIndex(mixed $objects): ?SeedReferenceIndex {
		if (is_array($objects) === false) {
			return null;
		}

		$index = new SeedReferenceIndex(logger: $this->logger);
		$index->collectFromObjects(objects: $objects);
		if ($index->isEmpty() === true) {
			return null;
		}

		return $index;
	}//end seedReferenceIndex()

	/**
	 * The UUID each referenced seed target is stored under, by its position in the list.
	 *
	 * A target that resolves to no UUID is left out. The index is not read
	 * here, so resolving every target before recording them gives the same
	 * UUIDs, in the same order, as resolving and recording one by one.
	 *
	 * @param array   $targets The referenced seed objects, by position.
	 * @param Closure $tableOf Gives the register and schema a seed is stored under.
	 *
	 * @return array<int|string, mixed> The UUIDs, by position.
	 */
	private function referenceTargetIds(array $targets, Closure $tableOf): array {
		$targetIds = [];
		foreach ($targets as $position => $targetData) {
			$uuid = $this->targetUuid(targetData: $targetData, table: $tableOf($targetData));
			if ($uuid !== null) {
				$targetIds[$position] = $uuid;
			}
		}

		return $targetIds;
	}//end referenceTargetIds()

	/**
	 * The seed objects another seed refers to, under their list positions.
	 *
	 * @param array              $objects The seed objects.
	 * @param SeedReferenceIndex $index   The references collected from them.
	 *
	 * @return array The referenced objects.
	 */
	private function referencedSeeds(array $objects, SeedReferenceIndex $index): array {
		return array_filter(
			$objects,
			static fn (mixed $seed): bool => is_array($seed) === true && $index->isReferenced(self: $seed['@self'] ?? null) === true
		);
	}//end referencedSeeds()

	/**
	 * The UUID a referenced seed target is stored under.
	 *
	 * Prefers the UUID already persisted for its register+schema+slug, so
	 * re-imports stay idempotent and references match the id the import loop
	 * keeps on update; then an explicit seed id; then a freshly minted one.
	 *
	 * A target whose register or schema cannot be resolved is skipped by the
	 * import loop and never stored, so it gets no UUID: a referrer would
	 * otherwise point at an id that never exists, and the token is logged as
	 * unresolved instead.
	 *
	 * @param array               $targetData The referenced seed object.
	 * @param RegisterSchema|null $table      Where it is stored, or null when it is not stored.
	 *
	 * @return mixed The UUID, or null when the target will not be stored.
	 */
	private function targetUuid(array $targetData, ?RegisterSchema $table): mixed {
		if ($table === null) {
			return null;
		}

		$uuid = $this->findExistingSeedUuid(table: $table, slug: $targetData['@self']['slug']);
		if (empty($uuid) === false) {
			return $uuid;
		}

		return $this->declaredOrFreshSeedUuid(targetData: $targetData);
	}//end targetUuid()

	/**
	 * The id a seed declares, or a fresh one.
	 *
	 * @param array $targetData The seed object.
	 *
	 * @return mixed The UUID.
	 */
	private function declaredOrFreshSeedUuid(array $targetData): mixed {
		$uuid = $targetData['@self']['id'] ?? null;
		if (empty($uuid) === false) {
			return $uuid;
		}

		return Uuid::v4()->toRfc4122();
	}//end declaredOrFreshSeedUuid()

	/**
	 * The search for the one stored object with this register, schema and slug.
	 *
	 * @param RegisterSchema $table The resolved register and schema.
	 * @param string         $slug  The seed object slug.
	 *
	 * @return array The search query.
	 */
	private function seedSlugQuery(RegisterSchema $table, string $slug): array {
		return [
			'@self' => [
				'register' => (int)$table->register->getId(),
				'schema' => (int)$table->schema->getId(),
				'slug' => $slug,
			],
			'_limit' => 1,
		];
	}//end seedSlugQuery()

	/**
	 * The uuid of a stored seed found by findExistingSeedUuid().
	 *
	 * @param mixed $existing The first search result: an object entity or its serialised array.
	 *
	 * @return string|null The non-empty uuid, or null when it carries none.
	 */
	private function storedSeedUuid(mixed $existing): ?string {
		if ($existing instanceof ObjectEntity) {
			$existing = $existing->jsonSerialize();
		}

		if (is_array($existing) === false) {
			return null;
		}

		return $this->nonEmptyUuid(uuid: $existing['@self']['id'] ?? $existing['id'] ?? null);
	}//end storedSeedUuid()

	/**
	 * The uuid when it is a non-empty string.
	 *
	 * @param mixed $uuid The candidate uuid.
	 *
	 * @return string|null The uuid, or null.
	 */
	private function nonEmptyUuid(mixed $uuid): ?string {
		if (is_string($uuid) === true && $uuid !== '') {
			return $uuid;
		}

		return null;
	}//end nonEmptyUuid()
}//end class
