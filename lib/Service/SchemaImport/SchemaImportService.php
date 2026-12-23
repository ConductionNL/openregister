<?php

/**
 * OpenRegister Schema Import — SchemaImportService.
 *
 * The orchestration seam between the pure dialect importers and the REST
 * surface. Owns the dialect registry (so DCAT/SKOS/ZGW importers are follow-up
 * registrations, not refactors), constructs the bundled-snapshot importers,
 * resolves the dialect of an uploaded document, runs discovery/import, and
 * drives the guarded update-from-source three-way merge against the stored
 * import baseline.
 *
 * Snapshot construction and the merge are pure; this class adds no DB access of
 * its own (persistence stays in the controller's SchemaMapper plumbing), so it
 * is unit-testable with bundled or fixture snapshots.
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

use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\Rdf\RdfImporter;

/**
 * Registers dialect importers and orchestrates standards imports.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
class SchemaImportService implements SchemaImportServiceInterface {

	/**
	 * The provider id an upload records in its provenance (Rdf\RdfUpload::PROVIDER_ID).
	 *
	 * @var string
	 */
	private const UPLOAD_PROVIDER = 'upload';

	/**
	 * Registered importers keyed by dialect.
	 *
	 * @var array<string, SchemaDialectImporter>
	 */
	private array $importers = [];

	/**
	 * The deprecated dialect routes, aliased onto the preset providers.
	 *
	 * @var PresetDialectAliases
	 */
	private readonly PresetDialectAliases $aliases;

	/**
	 * Constructor.
	 *
	 * Registers the bundled Schema.org and GGM importers over the committed,
	 * versioned snapshot resources (BundledImporters). Tests point an importer
	 * at fixtures by registering it over the bundled one.
	 *
	 * @param DialectDetector $detector The dialect detector.
	 * @param ThreeWayMerge   $merge    The pure three-way merge.
	 * @param RdfImporter|null $rdfImporter The live RDF importer (dialect rdf), injected by the container.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BundledImporters is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function __construct(
		private readonly DialectDetector $detector,
		private readonly ThreeWayMerge $merge,
		?RdfImporter $rdfImporter=null,
	) {
		$this->aliases = new PresetDialectAliases();
		foreach (BundledImporters::bundled() as $importer) {
			$this->register(importer: $importer);
		}

		if ($rdfImporter !== null) {
			$this->register(importer: $rdfImporter);
		}
	}//end __construct()

	/**
	 * Register a dialect importer (pluggability seam).
	 *
	 * @param SchemaDialectImporter $importer The importer to register.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function register(SchemaDialectImporter $importer): void {
		$this->importers[$importer->dialect()] = $importer;
	}//end register()

	/**
	 * The registered dialect keys for standards import.
	 *
	 * @return array<int, string> The dialect keys.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function importableDialects(): array {
		return array_keys($this->importers);
	}//end importableDialects()

	/**
	 * Resolve a registered importer by dialect, or fail with 404.
	 *
	 * @param string $dialect The dialect key.
	 *
	 * @return SchemaDialectImporter The importer.
	 *
	 * @throws SchemaImportException When no importer handles the dialect.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function importerFor(string $dialect): SchemaDialectImporter {
		if (isset($this->importers[$dialect]) === false) {
			throw new SchemaImportException(
				message: sprintf('No importer registered for dialect "%s". Available: %s.', $dialect, implode(', ', $this->importableDialects())),
				httpStatus: 404
			);
		}

		return $this->importers[$dialect];
	}//end importerFor()

	/**
	 * Discover importable types/objecttypes for a dialect.
	 *
	 * @param string $dialect The dialect key.
	 * @param string $query The search term.
	 *
	 * @return array<string, mixed> { snapshotVersion: string, results: array }
	 *
	 * @throws SchemaImportException When the dialect is unknown.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	#[\Override]
	public function discover(string $dialect, string $query): array {
		$result = $this->aliases->browse(importer: $this->importerFor(dialect: $dialect), query: $query);
		return [
			'dialect' => $dialect,
			'snapshotVersion' => $result->upstreamVersion->version,
			'results' => $result->items,
		];
	}//end discover()

	/**
	 * The bundled snapshot version metadata for a dialect.
	 *
	 * @param string $dialect The dialect key.
	 *
	 * @return array<string, mixed> { dialect, snapshotVersion }
	 *
	 * @throws SchemaImportException When the dialect is unknown.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	#[\Override]
	public function snapshotInfo(string $dialect): array {
		$version = $this->aliases->upstreamVersion(importer: $this->importerFor(dialect: $dialect));
		return [
			'dialect' => $dialect,
			'snapshotVersion' => $version->version,
			'upstreamVersion' => $version->toArray(),
		];
	}//end snapshotInfo()

	/**
	 * Import a type/objecttype from a dialect's snapshot.
	 *
	 * @param string $dialect The dialect key.
	 * @param string $reference The type reference.
	 * @param ImportOptions $options Import options.
	 *
	 * @return ImportedSchema The mapped schema.
	 *
	 * @throws SchemaImportException When the dialect or reference is unknown.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	#[\Override]
	public function import(string $dialect, string $reference, ImportOptions $options): ImportedSchema {
		$importer = $this->importerFor(dialect: $dialect);
		return $importer->import($this->aliases->reference(importer: $importer, reference: $reference), $options);
	}//end import()

	/**
	 * Import a GGM objecttype from an uploaded export (normalised intermediate).
	 *
	 * @param GgmUpload     $upload  The normalised GGM intermediate, the objecttype id/name to import and a provenance label.
	 * @param ImportOptions $options Import options.
	 *
	 * @return ImportedSchema The mapped schema.
	 *
	 * @throws SchemaImportException When the objecttype is unknown to the upload.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 *
	 */
	#[\Override]
	public function importGgmUpload(GgmUpload $upload, ImportOptions $options): ImportedSchema {
		return (new GgmUploadImport(aliases: $this->aliases))->import(upload: $upload, options: $options);
	}//end importGgmUpload()

	/**
	 * Resolve the effective dialect for an upload: explicit wins, else detect,
	 * else fail with 422 listing the supported dialects.
	 *
	 * @param array<string, mixed> $document The decoded document.
	 * @param string|null $explicitDialect The explicit dialect parameter, or null.
	 *
	 * @return string The resolved dialect.
	 *
	 * @throws SchemaImportException When the dialect cannot be resolved (422).
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DialectDetector is a stateless helper over its arguments; there is nothing to inject.
	 * SchemaImportException is built through its named constructor.
	 */
	#[\Override]
	public function resolveUploadDialect(array $document, ?string $explicitDialect): string {
		if ($explicitDialect !== null && $explicitDialect !== '') {
			return $this->supportedExplicitDialect(explicitDialect: $explicitDialect);
		}

		$detected = $this->detector->detect($document);
		if ($detected === null) {
			throw SchemaImportException::undetectableDialect(DialectDetector::supportedDialects());
		}

		return $detected;
	}//end resolveUploadDialect()

	/**
	 * Return an explicit upload dialect when it is one of the supported ones.
	 *
	 * @param string $explicitDialect The explicit, non-empty dialect parameter.
	 *
	 * @return string The dialect.
	 *
	 * @throws SchemaImportException When the dialect is not supported (422).
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DialectDetector is a stateless helper over its arguments; there is nothing to inject.
	 * SchemaImportException is built through its named constructor.
	 */
	private function supportedExplicitDialect(string $explicitDialect): string {
		if (in_array($explicitDialect, DialectDetector::supportedDialects(), true) === false) {
			throw SchemaImportException::undetectableDialect(DialectDetector::supportedDialects());
		}

		return $explicitDialect;
	}//end supportedExplicitDialect()

	/**
	 * Compute the classified update-from-source diff for an imported schema.
	 *
	 * @param SourceUpdate $update The stored import source (with baseline), the schema's current properties and the
	 *                             conflict property names confirmed by the caller.
	 *
	 * @return array<string, mixed> The merge result (added/removed/changed/keptLocal/conflicts/merged/applied).
	 *
	 * @throws SchemaImportException When the schema has no recorded import source.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	#[\Override]
	public function previewUpdateFromSource(SourceUpdate $update): array {
		$fresh = $this->freshImport(importSource: $update->importSource);
		$baseline = $this->baselineOf(importSource: $update->importSource);
		$merge = new MergeInstruction(
			baseline: $baseline,
			current: $update->currentProperties,
			incoming: $fresh->properties,
			resolved: $update->resolvedConflicts
		);
		return $this->merge->compute($merge) + ['incomingSource' => $fresh->importSource, 'jsonld' => $fresh->jsonld];
	}//end previewUpdateFromSource()

	/**
	 * Import the recorded source of an imported schema afresh.
	 *
	 * @param array<string, mixed> $importSource The stored configuration.importSource block.
	 *
	 * @return ImportedSchema The freshly-imported schema.
	 *
	 * @throws SchemaImportException When the schema has no recorded import source, or came from an upload.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-010
	 */
	private function freshImport(array $importSource): ImportedSchema {
		$dialect = (string)($importSource['dialect'] ?? '');
		$reference = (string)($importSource['reference'] ?? '');
		if ($dialect === '' || $reference === '') {
			throw new SchemaImportException(message: 'Schema has no recorded import source to update from.', httpStatus: 422);
		}

		// An upload has no live source to read again: the user has to supply the file.
		if (($importSource['provider'] ?? null) === self::UPLOAD_PROVIDER) {
			throw new SchemaImportException(message: 'This schema came from an uploaded file. Upload the file again to update it.', httpStatus: 422);
		}

		return $this->import(dialect: $dialect, reference: $reference, options: new ImportOptions(record: []));
	}//end freshImport()

	/**
	 * The imported baseline property definitions, or none when not recorded as a map.
	 *
	 * @param array<string, mixed> $importSource The stored configuration.importSource block.
	 *
	 * @return array<string, array<string,mixed>> The baseline.
	 */
	private function baselineOf(array $importSource): array {
		$baseline = ($importSource['baseline'] ?? []);
		if (is_array($baseline) === false) {
			return [];
		}

		return $baseline;
	}//end baselineOf()
}//end class
