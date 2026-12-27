<?php

/**
 * Which listed objects an import has, and how one that is skipped or fails is reported.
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

use OCA\OpenRegister\Exception\HookStoppedException;
use Psr\Log\LoggerInterface;

/**
 * The bookkeeping of the listed objects pass.
 *
 * Collects the listed objects from `components.objects` and the legacy
 * top-level `objects`, first occurrence wins; skips one without a slug to find
 * it by; and counts, names and logs one that failed on both passes.
 *
 * Moved out of ImportHandler unchanged, log lines included.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ListedObjectsPass
{

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly LoggerInterface $logger
	) {
	}//end __construct()

	/**
	 * The seed objects a configuration lists, from `components.objects` and the top-level `objects`.
	 *
	 * Both authoring locations seed; the lists are merged and de-duplicated by
	 * `@self` identity (uuid, else register/schema/slug), so a re-import never
	 * duplicates.
	 *
	 * @param array $data The configuration data.
	 *
	 * @return list<array> The seed objects, first occurrence kept.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function listedSeedObjects(array $data): array {
		$candidates = array_merge(
			$this->seedCandidates(seedBucket: ($data['components']['objects'] ?? null)),
			$this->seedCandidates(seedBucket: ($data['objects'] ?? null))
		);

		return $this->firstOccurrences(candidates: $candidates);
	}//end listedSeedObjects()

	/**
	 * Skip and count a listed object without `@self.slug`: there is nothing to find it by.
	 *
	 * @param ImportRun            $run        The import run.
	 * @param array<string, mixed> $objectData The listed object.
	 *
	 * @return bool True when the object was skipped.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function skipSluglessListedObject(ImportRun $run, array $objectData): bool {
		if (empty($objectData['@self']['slug'] ?? null) === false) {
			return false;
		}

		$run->result['skipped']['objects']++;
		$this->logger->warning(
			message: '[ImportHandler] Listed object skipped: it has no @self.slug to find it by',
			context: ['file' => __FILE__, 'line' => __LINE__, 'app' => $run->appId, 'uuid' => ($objectData['@self']['id'] ?? null)]
		);
		return true;
	}//end skipSluglessListedObject()

	/**
	 * Record a listed object that failed twice: counted, named and logged.
	 *
	 * @param ImportRun            $run     The import; its result is updated in place.
	 * @param array<string, mixed> $failure The entry {@see failedObjectEntry()} built.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function recordFailedObject(ImportRun $run, array $failure): void {
		$run->result['skipped']['objects']++;
		$run->result['failed']['objects'][] = $failure;
		$this->warnFailedObject(run: $run, failure: $failure);
	}//end recordFailedObject()

	/**
	 * The `failed.objects` entry of a listed object whose save failed.
	 *
	 * @param array<string, mixed> $objectData The listed object, with `@self`.
	 * @param \Throwable           $error      Why the save failed.
	 *
	 * @return array{slug: string, register: mixed, schema: mixed, error: string, refusedByListener: bool}
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public static function failedObjectEntry(array $objectData, \Throwable $error): array {
		return [
			'slug' => (string)($objectData['@self']['slug'] ?? ''),
			'register' => $objectData['@self']['register'] ?? null,
			'schema' => $objectData['@self']['schema'] ?? null,
			'error' => $error->getMessage(),
			'refusedByListener' => ($error instanceof HookStoppedException),
		];
	}//end failedObjectEntry()

	/**
	 * The seed candidates without later duplicates of the same `@self` identity.
	 *
	 * A candidate without an identity is always kept.
	 *
	 * @param list<array> $candidates The seed candidates, in order.
	 *
	 * @return list<array> The seed objects, first occurrence kept.
	 */
	private function firstOccurrences(array $candidates): array {
		$seedObjects = [];
		$seedSeen = [];
		foreach ($candidates as $seedCandidate) {
			$seedKey = $this->seedIdentity(seedSelf: $seedCandidate['@self'] ?? []);
			if ($seedKey !== '' && isset($seedSeen[$seedKey]) === true) {
				continue;
			}

			if ($seedKey !== '') {
				$seedSeen[$seedKey] = true;
			}

			$seedObjects[] = $seedCandidate;
		}

		return $seedObjects;
	}//end firstOccurrences()

	/**
	 * The seed objects of one authoring location: its array entries, when it is a list.
	 *
	 * @param mixed $seedBucket `components.objects` or the top-level `objects`.
	 *
	 * @return list<array> The seed candidates, in order.
	 */
	private function seedCandidates(mixed $seedBucket): array {
		if (is_array($seedBucket) === false) {
			return [];
		}

		$candidates = [];
		foreach ($seedBucket as $seedCandidate) {
			if (is_array($seedCandidate) === true) {
				$candidates[] = $seedCandidate;
			}
		}

		return $candidates;
	}//end seedCandidates()

	/**
	 * The identity a seed object is de-duplicated by: its uuid (or `id`), else register/schema/slug.
	 *
	 * @param array $seedSelf The object's `@self`.
	 *
	 * @return string The identity, '' when it has none.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 * @spec openspec/specs/import-resilient-per-entity-and-no-user-context/spec.md#requirement-top-level-objects-array-is-an-accepted-seed-object-source
	 */
	private function seedIdentity(array $seedSelf): string {
		$seedKey = (string)($seedSelf['uuid'] ?? $seedSelf['id'] ?? '');
		if ($seedKey === '') {
			$seedKey = trim(($seedSelf['register'] ?? '') . '/' . ($seedSelf['schema'] ?? '') . '/' . ($seedSelf['slug'] ?? ''), '/');
		}

		return $seedKey;
	}//end seedIdentity()

	/**
	 * Log, at warning level, an object whose import failed and is skipped.
	 *
	 * @param ImportRun $run     The import run.
	 * @param array     $failure The failure: slug, register, schema and error.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function warnFailedObject(ImportRun $run, array $failure): void {
		$this->logger->warning(
			message: "[ImportHandler] Skipping object '{$failure['slug']}' - import failed: " . $failure['error'],
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'appId' => $run->appId,
				'objectSlug' => $failure['slug'],
				'registerSlug' => $failure['register'],
				'schemaSlug' => $failure['schema'],
				'error' => $failure['error'],
			]
		);
	}//end warnFailedObject()
}//end class
