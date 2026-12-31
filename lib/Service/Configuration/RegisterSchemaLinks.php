<?php

/**
 * RegisterSchemaLinks: prepares an imported register's schema list and type.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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

use Psr\Log\LoggerInterface;

/**
 * Before a register component is written, its listed schema slugs become the
 * ids of the schemas this import created, and it inherits the configuration's
 * `x-openregister.type` when it has no type of its own.
 *
 * There is no database fallback for a schema slug: it may fail on
 * organisation or multi-tenancy filters during cross-instance imports. A
 * listed schema that the import did not create is left out with a warning
 * that names why.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class RegisterSchemaLinks {

	/**
	 * Constructor.
	 *
	 * @param array           $schemasMap The schemas this import created, by slug.
	 * @param LoggerInterface $logger     Records found and missing schemas.
	 */
	public function __construct(
		private readonly array $schemasMap,
		private readonly LoggerInterface $logger
	) {
	}//end __construct()

	/**
	 * Link a register component's listed schemas, and give it the configuration's type when it has none.
	 *
	 * A per-register `type` takes precedence, so one configuration file can mix
	 * register types; consuming apps filter mock data via `filters[type]=mock`.
	 *
	 * @param ImportRun       $run       The import.
	 * @param ImportComponent $component The register component.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function prepare(ImportRun $run, ImportComponent $component): void {
		if (($component->data['schemas'] ?? null) !== null && is_array($component->data['schemas']) === true) {
			$component->data['schemas'] = $this->schemaIds(run: $run, schemaSlugs: $component->data['schemas']);
		}

		$this->inheritType(run: $run, component: $component);
	}//end prepare()

	/**
	 * Give a register without its own `type` the configuration's non-empty `x-openregister.type`.
	 *
	 * @param ImportRun       $run       The import.
	 * @param ImportComponent $component The register component.
	 *
	 * @return void
	 */
	private function inheritType(ImportRun $run, ImportComponent $component): void {
		$parentType = ($run->data['x-openregister']['type'] ?? null);
		if (isset($component->data['type']) === false && $parentType !== null && $parentType !== '') {
			$component->data['type'] = (string)$parentType;
		}
	}//end inheritType()

	/**
	 * Why a register's schema is missing: rejected by the schema import phase, or never created.
	 *
	 * @param ImportRun $run        The import run, with the failed schemas.
	 * @param mixed     $schemaSlug The slug of the missing schema.
	 *
	 * @return string The reason, ending in a space.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public static function missingSchemaReason(ImportRun $run, mixed $schemaSlug): string {
		foreach ($run->result['failed']['schemas'] as $failedSchema) {
			if ($failedSchema['slug'] === $schemaSlug || $failedSchema['key'] === $schemaSlug) {
				return 'It was REJECTED by the schema import phase (' . $failedSchema['error'] . '). ';
			}
		}

		return 'This schema should have been created in the TWO-PASS schema import phase. ';
	}//end missingSchemaReason()

	/**
	 * The ids of the schemas a register lists, taken from the schemas this import created.
	 *
	 * @param ImportRun $run         The import.
	 * @param array     $schemaSlugs The schema slugs the register lists.
	 *
	 * @return array The ids of the schemas found in the schema map.
	 */
	private function schemaIds(ImportRun $run, array $schemaSlugs): array {
		$schemaIds = [];
		foreach ($schemaSlugs as $schemaSlug) {
			if (($this->schemasMap[$schemaSlug] ?? null) === null) {
				$this->warnMissing(run: $run, schemaSlug: $schemaSlug);
				continue;
			}

			$schemaId = $this->schemasMap[$schemaSlug]->getId();
			$found    = ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => $schemaId];
			$this->logger->debug(message: "[ImportHandler] Schema '{$schemaSlug}' found in schemasMap", context: $found);
			$schemaIds[] = $schemaId;
		}

		return $schemaIds;
	}//end schemaIds()

	/**
	 * Warn that a register lists a schema this import did not create, naming the rejection when there was one.
	 *
	 * Since pass 1 restores the schema map on every path, a missing schema has
	 * exactly ONE cause: the schema pass rejected it.
	 *
	 * @param ImportRun $run        The import.
	 * @param mixed     $schemaSlug The schema slug the register lists.
	 *
	 * @return void
	 */
	private function warnMissing(ImportRun $run, mixed $schemaSlug): void {
		$msg = 'Schema with slug %s not found in schemasMap during register import. ';
		$msg .= self::missingSchemaReason(run: $run, schemaSlug: $schemaSlug);
		$msg .= 'This register will be created without this schema reference.';
		$this->logger->warning(
			message: '[ImportHandler] ' . sprintf($msg, $schemaSlug),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end warnMissing()
}//end class
