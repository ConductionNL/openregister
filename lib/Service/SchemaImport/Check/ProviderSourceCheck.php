<?php

/**
 * OpenRegister Schema Import — ProviderSourceCheck.
 *
 * Checks the imported schemas of one provider against what the provider serves now.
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

use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\ImportOptions;
use OCA\OpenRegister\Service\SchemaImport\ProviderImportService;
use OCA\OpenRegister\Service\SchemaImport\ProviderPreview;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;

/**
 * Per provider, in the order given (the orchestrator puts budget-skipped schemas first):
 * a tree, release or schema.org provider reads its version once and every schema whose
 * upstream matches it is done without a further request; every other schema is mapped fresh
 * under the budget and compared with its baseline. Unreachable, rate limited or refused
 * credentials stop the provider for the rest of the run. Never writes and never applies.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
class ProviderSourceCheck {

	/**
	 * Kinds whose provider-wide version (commit, release, vocabulary version) covers every document.
	 *
	 * @var array<int, string>
	 */
	public const VERSIONED_KINDS = ['json-schema-tree', 'ggm-release'];

	/**
	 * Error codes that stop the provider for the rest of the run.
	 *
	 * @var array<int, string>
	 */
	public const STOPPING_ERRORS = ['provider_unreachable', 'provider_auth_failed'];

	/**
	 * Constructor.
	 *
	 * @param ProviderImportService $imports The importers, for the provider-wide version.
	 * @param ProviderPreview       $preview The fresh, guarded mapping of one reference.
	 */
	public function __construct(
		private readonly ProviderImportService $imports,
		private readonly ProviderPreview $preview,
	) {
	}//end __construct()

	/**
	 * The lastCheck block of every schema of the provider, by the keys of $sources.
	 *
	 * @param ProviderCheckRun                    $run     The provider in this run.
	 * @param array<int, array<string, mixed>>    $sources The importSource blocks, in check order.
	 *
	 * @return array<int, array<string, mixed>> The lastCheck blocks.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
	 */
	public function check(ProviderCheckRun $run, array $sources): array {
		$this->readProviderVersion(run: $run);
		$results = [];
		foreach ($sources as $key => $importSource) {
			$results[$key] = $this->checkOne(run: $run, importSource: $importSource);
		}

		return $results;
	}//end check()

	/**
	 * Read the provider-wide version once, for the kinds that have one.
	 *
	 * @param ProviderCheckRun $run The provider in this run.
	 *
	 * @return void
	 */
	private function readProviderVersion(ProviderCheckRun $run): void {
		if ($this->hasProviderVersion(run: $run) === false || $run->budget->spend() === false) {
			return;
		}

		try {
			$run->upstream = $this->imports->upstreamVersion(provider: $run->provider);
		} catch (SchemaFetchException $e) {
			$this->stopOn(run: $run, error: $e->errorCode);
		} catch (SchemaImportException) {
			$run->upstream = null;
		}
	}//end readProviderVersion()

	/**
	 * Whether the provider's kind has one version for all its documents.
	 *
	 * @param ProviderCheckRun $run The provider in this run.
	 *
	 * @return bool True for trees, releases and schema.org.
	 */
	private function hasProviderVersion(ProviderCheckRun $run): bool {
		return in_array($run->provider->kind, self::VERSIONED_KINDS, true) === true || $run->provider->preset === 'schemaorg';
	}//end hasProviderVersion()

	/**
	 * The lastCheck block of one schema.
	 *
	 * @param ProviderCheckRun     $run          The provider in this run.
	 * @param array<string, mixed> $importSource The schema's importSource block.
	 *
	 * @return array<string, mixed> The block.
	 */
	private function checkOne(ProviderCheckRun $run, array $importSource): array {
		$stoppedBy = $run->budget->stoppedBy();
		if ($stoppedBy !== null) {
			return $run->lastCheck->failed(importSource: $importSource, error: $stoppedBy);
		}

		if ($run->upstream !== null && $this->sameUpstream(stored: (array) ($importSource['upstream'] ?? []), now: $run->upstream) === true) {
			return $run->lastCheck->unchanged(importSource: $importSource, upstream: $run->upstream);
		}

		return $this->compareFresh(run: $run, importSource: $importSource);
	}//end checkOne()

	/**
	 * Whether the stored upstream is the one the provider is at: commit, else ETag, else version.
	 *
	 * @param array<string, mixed> $stored The schema's importSource.upstream.
	 * @param UpstreamVersion      $now    What the provider is at now.
	 *
	 * @return bool True when nothing changed upstream.
	 */
	private function sameUpstream(array $stored, UpstreamVersion $now): bool {
		foreach (['commit' => $now->commit, 'etag' => $now->etag, 'version' => $now->version] as $field => $value) {
			if ($value !== null && $value !== '' && isset($stored[$field]) === true) {
				return (string) $stored[$field] === $value;
			}
		}

		return false;
	}//end sameUpstream()

	/**
	 * Map the schema's reference fresh (once per reference) and compare it with the baseline.
	 *
	 * @param ProviderCheckRun     $run          The provider in this run.
	 * @param array<string, mixed> $importSource The schema's importSource block.
	 *
	 * @return array<string, mixed> The block.
	 */
	private function compareFresh(ProviderCheckRun $run, array $importSource): array {
		$reference = (string) ($importSource['reference'] ?? '');
		if (isset($run->fresh[$reference]) === false) {
			if ($run->budget->spend() === false) {
				return $run->lastCheck->skipped(importSource: $importSource);
			}

			$error = $this->readFresh(run: $run, reference: $reference);
			if ($error !== null) {
				return $run->lastCheck->failed(importSource: $importSource, error: $error);
			}
		}

		$fresh = $run->fresh[$reference];
		$changed = (new BaselineDiff())->differs(fresh: $fresh['properties'], importSource: $importSource);
		return $run->lastCheck->checked(version: $fresh['version'], updateAvailable: $changed);
	}//end compareFresh()

	/**
	 * Read one reference fresh into the run, or answer the error code.
	 *
	 * @param ProviderCheckRun $run       The provider in this run.
	 * @param string           $reference The reference.
	 *
	 * @return string|null The error code, or null when the mapping was read.
	 */
	private function readFresh(ProviderCheckRun $run, string $reference): ?string {
		try {
			$draft = $this->preview->draft(source: new SourceReference(provider: $run->provider, reference: $reference), options: new ImportOptions(record: [
			]));
		} catch (SchemaFetchException $e) {
			return $this->stopOn(run: $run, error: $e->errorCode);
		} catch (SchemaImportException $e) {
			return $this->importErrorOf(exception: $e);
		}

		$version = (string) ($draft['upstream']['version'] ?? ($run->upstream?->version ?? ''));
		$run->fresh[$reference] = ['version' => $version, 'properties' => (array) ($draft['properties'] ?? [])];
		return null;
	}//end readFresh()

	/**
	 * The error code of a mapping that failed: a 404 is a reference the provider no longer has.
	 *
	 * @param SchemaImportException $exception The failure.
	 *
	 * @return string reference_not_found or mapping_failed.
	 */
	private function importErrorOf(SchemaImportException $exception): string {
		if ($exception->getHttpStatus() === 404) {
			return 'reference_not_found';
		}

		return 'mapping_failed';
	}//end importErrorOf()

	/**
	 * Stop the provider when the error says it will not answer this run; answer the error code.
	 *
	 * @param ProviderCheckRun $run   The provider in this run.
	 * @param string           $error The error code.
	 *
	 * @return string The error code.
	 */
	private function stopOn(ProviderCheckRun $run, string $error): string {
		if (in_array($error, self::STOPPING_ERRORS, true) === true) {
			$run->budget->stop(error: $error);
		}

		return $error;
	}//end stopOn()

}//end class
