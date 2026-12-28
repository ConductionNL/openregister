<?php

/**
 * OpenRegister Schema Import — SourceUpdateCheck.
 *
 * Update from source, the check half: what an update of a provider-imported schema would change.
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
use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\MergeInstruction;
use OCA\OpenRegister\Service\SchemaImport\ProviderPreview;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use OCA\OpenRegister\Service\SchemaImport\ThreeWayMerge;

/**
 * Maps the schema's reference fresh, merges it three ways against importSource.baseline and the
 * current properties, classifies the merged result against the current schema and answers
 * {upstream, diff, classification, breaking}. Writes only importSource.lastCheck (design.md section 9).
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
class SourceUpdateCheck {

	/**
	 * Constructor.
	 *
	 * @param SourceCheckInputs $inputs  The schemas (lastCheck save) and the providers.
	 * @param ProviderPreview   $preview The fresh, guarded mapping of one reference.
	 */
	public function __construct(
		private readonly SourceCheckInputs $inputs,
		private readonly ProviderPreview $preview,
	) {
	}//end __construct()

	/**
	 * The update check of the schema with this id.
	 *
	 * @param int       $schemaId  The schema id.
	 * @param LastCheck $lastCheck The lastCheck builder for now.
	 *
	 * @return array<string, mixed> The check result, see check().
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When there is no such schema.
	 * @throws SchemaImportException When the schema was not imported from a known provider, or the reference is gone.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function checkById(int $schemaId, LastCheck $lastCheck): array {
		return $this->check(schema: $this->inputs->schemas->find($schemaId), lastCheck: $lastCheck);
	}//end checkById()

	/**
	 * The update a provider-imported schema would get, with its classification.
	 *
	 * @param Schema    $schema    The imported schema.
	 * @param LastCheck $lastCheck The lastCheck builder for now.
	 *
	 * @return array<string, mixed> {upstream: {version, fetchedAt, changed}, diff, classification: safe|breaking, breaking: [...]}.
	 *
	 * @throws SchemaImportException When the schema was not imported from a known provider, or the reference is gone.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function check(Schema $schema, LastCheck $lastCheck): array {
		$importSource = (array) (($schema->getConfiguration() ?? [])['importSource'] ?? []);
		$draft        = $this->draftFor(importSource: $importSource);
		$changed      = (new BaselineDiff())->differs(fresh: (array) $draft['properties'], importSource: $importSource);
		$upstream     = (array) ($draft['upstream'] ?? []);

		$this->saveLastCheck(schema: $schema, block: $lastCheck->checked(version: (string) ($upstream['version'] ?? ''), updateAvailable: $changed));

		$upstream = array_intersect_key($upstream, ['version' => true, 'fetchedAt' => true]) + ['changed' => $changed];
		return ['upstream' => $upstream] + $this->classified(schema: $schema, merge: $this->merge(schema: $schema, incoming: (array) $draft['properties']));
	}//end check()

	/**
	 * The fresh guarded draft of the schema's reference at its provider.
	 *
	 * @param array<string, mixed> $importSource The importSource block.
	 *
	 * @return array<string, mixed> The draft.
	 *
	 * @throws SchemaImportException When the provider is unknown (422) or the reference is gone.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function draftFor(array $importSource): array {
		$provider = $this->inputs->providers->get(id: (string) ($importSource['provider'] ?? ''));
		if ($provider === null) {
			$message = 'This schema was not imported from a schema provider; there is no source to update from.';
			throw new SchemaImportException(message: $message, httpStatus: 422);
		}

		$reference = new SourceReference(provider: $provider, reference: (string) ($importSource['reference'] ?? ''));
		return $this->preview->draft(source: $reference, options: new ImportOptions(record: []));
	}//end freshDraft()

	/**
	 * The three-way merge of baseline, current properties and the fresh mapping.
	 *
	 * @param Schema               $schema   The schema.
	 * @param array<string, mixed> $incoming The fresh properties.
	 *
	 * @return array<string, mixed> The merge result.
	 */
	private function merge(Schema $schema, array $incoming): array {
		$importSource = (array) (($schema->getConfiguration() ?? [])['importSource'] ?? []);
		$instruction  = new MergeInstruction(baseline: (array) ($importSource['baseline'] ?? []), current: $schema->getProperties(), incoming: $incoming);
		return (new ThreeWayMerge())->compute(merge: $instruction);
	}//end merge()

	/**
	 * The diff buckets plus the classification against the current schema of the merged result with
	 * the properties the source dropped taken out (the merge reports a removal and keeps it until applied).
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $merge  The merge result.
	 *
	 * @return array<string, mixed> {diff, classification, breaking}.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function classified(Schema $schema, array $merge): array {
		$current  = ['properties' => $schema->getProperties(), 'required' => $schema->getRequired()];
		$proposed = ['properties' => array_diff_key($merge['merged'], array_flip($merge['removed']))] + $current;
		$diff     = array_intersect_key($merge, array_flip(['added', 'removed', 'changed', 'keptLocal', 'conflicts']));

		return ['diff' => $diff] + (new SourceUpdateClassification(diff: $this->inputs->diff))->classify(current: $current, proposed: $proposed);
	}//end classified()

	/**
	 * Write only importSource.lastCheck.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $block  The lastCheck block.
	 *
	 * @return void
	 */
	private function saveLastCheck(Schema $schema, array $block): void {
		$configuration = ($schema->getConfiguration() ?? []);
		$configuration['importSource']['lastCheck'] = $block;
		$schema->setConfiguration($configuration);
		$this->inputs->schemas->update($schema);
	}//end saveLastCheck()

}//end class
