<?php

/**
 * OpenRegister Schema Import — SchemaSourceCheck.
 *
 * The nightly check: marks imported schemas whose source changed, provider by provider.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Check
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

namespace OCA\OpenRegister\Service\SchemaImport\Check;

use OCA\OpenRegister\Db\Schema;
use Throwable;

/**
 * Loads every schema with an importSource, groups them by provider (schemas the last run
 * skipped for budget first), lets ProviderSourceCheck decide each lastCheck and saves only
 * that block. A disabled or deleted provider is left alone. Never applies an update.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
class SchemaSourceCheck {

	/**
	 * App config key that switches the nightly check off when 'false'.
	 */
	public const SETTING = 'schema_import_nightly_check';

	/**
	 * App config key of the last run's summary: run time and counts per provider.
	 */
	public const SUMMARY = 'schema_import_nightly_summary';

	/**
	 * Constructor.
	 *
	 * @param SourceCheckInputs   $inputs    The schemas and the providers.
	 * @param ProviderSourceCheck $providers The check of one provider.
	 */
	public function __construct(
		private readonly SourceCheckInputs $inputs,
		private readonly ProviderSourceCheck $providers,
	) {
	}//end __construct()

	/**
	 * Check every imported schema and save its lastCheck.
	 *
	 * @param string $at ISO 8601 time of the run.
	 *
	 * @return array<string, array{checked: int, marked: int, skipped: int, errors: int}> Counts per provider id.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function run(string $at): array {
		$summary = [];
		foreach ($this->byProvider() as $providerId => $schemas) {
			$provider = $this->inputs->providers->get(id: (string) $providerId);
			if ($provider === null || $provider->enabled === false) {
				continue;
			}

			$run    = new ProviderCheckRun(provider: $provider, lastCheck: new LastCheck(at: $at));
			$blocks = $this->providers->check(run: $run, sources: array_map(fn (Schema $schema): array => $this->importSourceOf(schema: $schema), $schemas));
			$summary[(string) $providerId] = $this->saveAll(schemas: $schemas, blocks: $blocks);
		}

		return $summary;
	}//end run()

	/**
	 * The imported schemas by provider id, budget-skipped ones first within a provider.
	 *
	 * @return array<string, array<int, Schema>> The groups.
	 */
	private function byProvider(): array {
		$groups = [];
		foreach ($this->inputs->schemas->findAllWithConfigurationKey(key: 'importSource', _multitenancy: false) as $schema) {
			$providerId = (string) ($this->importSourceOf(schema: $schema)['provider'] ?? '');
			if ($providerId !== '') {
				$groups[$providerId][] = $schema;
			}
		}

		return array_map(fn (array $schemas): array => $this->skippedFirst(schemas: $schemas), $groups);
	}//end byProvider()

	/**
	 * The schemas with those the last run skipped for budget first, order kept otherwise.
	 *
	 * @param array<int, Schema> $schemas The schemas of one provider.
	 *
	 * @return array<int, Schema> The ordered schemas.
	 */
	private function skippedFirst(array $schemas): array {
		$skipped = array_filter(
			$schemas,
			fn (Schema $schema): bool => ($this->importSourceOf(schema: $schema)['lastCheck']['skipped'] ?? null) === 'budget'
		);
		return array_values($skipped + array_diff_key($schemas, $skipped));
	}//end skippedFirst()

	/**
	 * The schema's importSource block.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<string, mixed> The block.
	 */
	private function importSourceOf(Schema $schema): array {
		return (array) (($schema->getConfiguration() ?? [])['importSource'] ?? []);
	}//end importSourceOf()

	/**
	 * Save every schema's lastCheck and count the outcomes.
	 *
	 * @param array<int, Schema>               $schemas The schemas.
	 * @param array<int, array<string, mixed>> $blocks  Their lastCheck blocks, by the same keys.
	 *
	 * @return array{checked: int, marked: int, skipped: int, errors: int} The counts.
	 */
	private function saveAll(array $schemas, array $blocks): array {
		$counts = ['checked' => 0, 'marked' => 0, 'skipped' => 0, 'errors' => 0];
		foreach ($schemas as $key => $schema) {
			$block = $blocks[$key];
			$counts[$this->outcomeOf(block: $block)]++;
			$this->save(schema: $schema, block: $block);
		}

		return $counts;
	}//end saveAll()

	/**
	 * The counter a lastCheck block falls under.
	 *
	 * @param array<string, mixed> $block The block.
	 *
	 * @return string checked, marked, skipped or errors.
	 */
	private function outcomeOf(array $block): string {
		if (isset($block['error']) === true) {
			return 'errors';
		}

		if (isset($block['skipped']) === true) {
			return 'skipped';
		}

		if (($block['updateAvailable'] ?? false) === true) {
			return 'marked';
		}

		return 'checked';
	}//end outcomeOf()

	/**
	 * Write only importSource.lastCheck; a schema that cannot be saved keeps its old block.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $block  The lastCheck block.
	 *
	 * @return void
	 */
	private function save(Schema $schema, array $block): void {
		$configuration = ($schema->getConfiguration() ?? []);
		$configuration['importSource']['lastCheck'] = $block;
		try {
			$schema->setConfiguration($configuration);
			$this->inputs->schemas->update($schema);
		} catch (Throwable) {
			return;
		}
	}//end save()

}//end class
