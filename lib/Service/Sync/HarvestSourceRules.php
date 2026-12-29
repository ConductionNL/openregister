<?php

/**
 * HarvestSourceRules: what a harvest source allows a run to take and write.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Sync
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sync;

use OCA\OpenRegister\Db\Source;

/**
 * Pure reads of a harvest source: the per-run cap, the protected fields and the guarded payload.
 *
 * Stateless, so the sync record resolver and the pipeline apply the same rules
 * without the resolver reaching into the pipeline service and its mappers.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sync
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
final class HarvestSourceRules {

	/**
	 * The most items one run of a source takes: its maxItemsPerRun, within 1 and the ceiling.
	 *
	 * @param Source $source The source.
	 *
	 * @return int The cap.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public static function maxItemsPerRun(Source $source): int {
		$configured = ($source->getMaxItemsPerRun() ?? HarvestPipelineService::DEFAULT_MAX_ITEMS_PER_RUN);

		return max(1, min((int)$configured, HarvestPipelineService::MAX_ITEMS_PER_RUN));
	}//end maxItemsPerRun()

	/**
	 * A payload with the source's protectedFields removed and its provenance set.
	 *
	 * @param Source               $source     The source.
	 * @param array<string, mixed> $payload    The mapped payload.
	 * @param string               $externalId The item's external id.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md#requirement-protected-fields-and-provenance-are-never-taken-from-the-source-req-haf-008
	 */
	public static function guarded(Source $source, array $payload, string $externalId): array {
		foreach (self::protectedFieldsOf(source: $source) as $field) {
			unset($payload[$field]);
		}

		$stamps = self::provenanceStamps(source: $source, values: ['externalIdProperty' => $externalId, 'sourceProperty' => (string)$source->getUuid()]);

		return array_replace($payload, $stamps);
	}//end guarded()

	/**
	 * The values the source's provenance settings stamp, keyed by the property each setting names.
	 *
	 * A setting that names no property stamps nothing; when both name one property, the source uuid wins.
	 *
	 * @param Source                $source The source harvested from.
	 * @param array<string, string> $values The value per provenance setting: the external id, then the source uuid.
	 *
	 * @return array<string, string> The stamps.
	 */
	private static function provenanceStamps(Source $source, array $values): array {
		$provenance = ($source->getProvenance() ?? []);
		$stamps     = [];
		foreach ($values as $setting => $value) {
			$property = ($provenance[$setting] ?? null);
			if (self::isPropertyName(name: $property) === true) {
				$stamps[$property] = $value;
			}
		}

		return $stamps;
	}//end provenanceStamps()

	/**
	 * Whether a provenance setting names a property: a non-empty string.
	 *
	 * @param mixed $name The setting.
	 *
	 * @return bool
	 */
	private static function isPropertyName(mixed $name): bool {
		return is_string($name) === true && $name !== '';
	}//end isPropertyName()

	/**
	 * The property names a harvest never writes: protectedFields plus the provenance properties.
	 *
	 * @param Source $source The source.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md#requirement-protected-fields-and-provenance-are-never-taken-from-the-source-req-haf-008
	 */
	public static function protectedFieldsOf(Source $source): array {
		$fields = [];
		foreach (($source->getProtectedFields() ?? []) as $field) {
			if (is_string($field) === true && $field !== '') {
				$fields[] = $field;
			}
		}

		return $fields;
	}//end protectedFieldsOf()
}//end class
