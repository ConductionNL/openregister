<?php

/**
 * OpenRegister Schema Import — rewrites snapshot-era provenance into the provider block (design.md section 4, migration).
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

use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;

/**
 * An importSource with snapshotVersion and no provider gets provider (schemaorg or ggm by
 * dialect), upstream.version (the release at the end of snapshotVersion), upstream.url (the
 * preset's document or repository) and the preset's licence. Baseline, reference and every other
 * key stay as they are; snapshotVersion is kept for one release.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-009
 */
class SnapshotProvenanceMigration {

	/**
	 * Snapshot dialect to the preset that replaces it.
	 *
	 * @var array<string, string>
	 */
	private const PRESET_OF_DIALECT = [
		DialectDetector::DIALECT_SCHEMA_ORG => 'schemaorg',
		DialectDetector::DIALECT_GGM => 'ggm',
	];

	/**
	 * Constructor.
	 *
	 * @param SchemaProviderPresets $presets The presets.
	 */
	public function __construct(
		private readonly SchemaProviderPresets $presets
	) {
	}//end __construct()

	/**
	 * The migrated block, or null when the block needs no migration.
	 *
	 * @param array<string, mixed> $importSource The importSource block.
	 *
	 * @return array<string, mixed>|null The migrated block.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-009
	 */
	public function migrate(array $importSource): ?array {
		$provider = $this->presetFor(importSource: $importSource);
		if ($provider === null) {
			return null;
		}

		$upstream = ['url' => $this->documentUrl(provider: $provider), 'version' => $this->release(snapshot: (string) $importSource['snapshotVersion'])];
		return ['provider' => $provider->id, 'upstream' => $upstream, 'license' => $provider->license] + $importSource;
	}//end migrate()

	/**
	 * The preset for a snapshot-era block, or null when it has a provider or no snapshot.
	 *
	 * @param array<string, mixed> $importSource The block.
	 *
	 * @return SchemaProvider|null The preset.
	 */
	private function presetFor(array $importSource): ?SchemaProvider {
		if (isset($importSource['provider']) === true || is_string($importSource['snapshotVersion'] ?? null) === false) {
			return null;
		}

		$preset = self::PRESET_OF_DIALECT[(string) ($importSource['dialect'] ?? '')] ?? null;
		if ($preset === null) {
			return null;
		}

		return $this->presets->get($preset);
	}//end presetFor()

	/**
	 * The release at the end of a snapshot version ('schemaorg-current-https-27.01' is '27.01').
	 *
	 * @param string $snapshot The snapshot version.
	 *
	 * @return string The release.
	 */
	private function release(string $snapshot): string {
		if (preg_match('/([0-9][0-9.]*)$/', $snapshot, $match) === 1) {
			return $match[1];
		}

		return $snapshot;
	}//end release()

	/**
	 * The preset's document URL, or its repository on GitHub.
	 *
	 * @param SchemaProvider $provider The preset.
	 *
	 * @return string The URL.
	 */
	private function documentUrl(SchemaProvider $provider): string {
		$url = (string) ($provider->config['url'] ?? '');
		if ($url !== '') {
			return $url;
		}

		return 'https://github.com/' . (string) ($provider->config['repository'] ?? '');
	}//end documentUrl()

}//end class
