<?php

/**
 * OpenRegister Schema Import — ProviderPreview.
 *
 * Maps one provider reference the way an import would, through the guard
 * rails of OpenRegisterMapper, and answers what the user is about to create:
 * the guarded properties, the required names, every warning with its path,
 * the references and a proposed slug. A preview never writes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport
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

namespace OCA\OpenRegister\Service\SchemaImport;

/**
 * The preview of one provider reference, guarded as the import will store it.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
 */
class ProviderPreview {
	/**
	 * The draft keys the import needs and the preview leaves out.
	 *
	 * @var array<int, string>
	 */
	private const DRAFT_ONLY = ['upstream', 'jsonld', 'configuration'];

	/**
	 * Constructor.
	 *
	 * @param ProviderImportService $imports The provider importer router.
	 * @param OpenRegisterMapper    $mapper  The guard rails and the slug proposal.
	 */
	public function __construct(
		private readonly ProviderImportService $imports,
		private readonly OpenRegisterMapper $mapper,
	) {
	}//end __construct()

	/**
	 * Preview one reference of a provider.
	 *
	 * @param SourceReference $source  The provider and the reference.
	 * @param ImportOptions   $options The include list, slug and title overrides.
	 *
	 * @return array<string, mixed> title, description, slug, properties, required, warnings, references, license, counts.
	 *
	 * @throws \OCA\OpenRegister\Exception\SchemaImportException When no importer reads the provider or the reference is unknown.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function preview(SourceReference $source, ImportOptions $options): array {
		return array_diff_key($this->draft(source: $source, options: $options), array_flip(self::DRAFT_ONLY));
	}//end preview()

	/**
	 * The preview plus what the import stores beside it: the upstream facts and the JSON-LD block.
	 *
	 * @param SourceReference $source  The provider and the reference.
	 * @param ImportOptions   $options The include list, slug and title overrides.
	 *
	 * @return array<string, mixed> The preview keys plus upstream, jsonld and configuration.
	 *
	 * @throws \OCA\OpenRegister\Exception\SchemaImportException When no importer reads the provider or the reference is unknown.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function draft(SourceReference $source, ImportOptions $options): array {
		$imported = $this->imports->preview(source: $source, options: $options);
		$guarded  = $this->mapper->guard(properties: $imported->properties, required: $this->requiredOf(properties: $imported->properties));

		$draft = [
			'title' => ($options->title ?? $imported->title),
			'description' => $imported->description,
			'slug' => ($this->mapper->chosenSlug(chosen: $options->slug) ?? $this->mapper->proposeSlug(provider: $source->provider, title: $imported->title)),
			'properties' => $guarded->properties,
			'required' => $guarded->required,
			'warnings' => array_merge($imported->warnings, $guarded->warnings),
			'references' => $imported->references,
			'license' => $imported->license,
		];
		return $this->withCounts(draft: $draft, imported: $imported);
	}//end draft()

	/**
	 * The draft with its counts, the upstream facts and the JSON-LD block.
	 *
	 * @param array<string, mixed> $draft    The draft without them.
	 * @param ImportedSchema       $imported The importer's result.
	 *
	 * @return array<string, mixed> The complete draft.
	 */
	private function withCounts(array $draft, ImportedSchema $imported): array {
		$draft['counts'] = [
			'properties' => count($draft['properties']),
			'warnings' => count($draft['warnings']),
			'references' => count($draft['references']),
		];

		$stored = ['upstream' => (array) ($imported->importSource['upstream'] ?? []), 'jsonld' => $imported->jsonld];

		return $draft + $stored + ['configuration' => $imported->configuration];
	}//end withCounts()

	/**
	 * The names the importer marked required on the property itself.
	 *
	 * @param array<string, mixed> $properties The mapped properties.
	 *
	 * @return array<int, string> The names, in property order.
	 */
	private function requiredOf(array $properties): array {
		$marked = array_filter(
			$properties,
			static fn (mixed $definition): bool => is_array($definition) === true && ($definition['required'] ?? false) === true
		);
		return array_map('strval', array_keys($marked));
	}//end requiredOf()
}//end class
