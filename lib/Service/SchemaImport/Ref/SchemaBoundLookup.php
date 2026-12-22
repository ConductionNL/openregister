<?php

/**
 * OpenRegister Schema Import — finds the local schema an upstream URL was imported as, in the schema table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Ref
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

namespace OCA\OpenRegister\Service\SchemaImport\Ref;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaListingInterface;

/**
 * A local schema is bound to an upstream URL when its configuration.importSource.upstream.url
 * equals it, or (UploadSchema imports) its source column does.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
 */
class SchemaBoundLookup implements BoundSchemaLookup {

	/**
	 * Upstream URL to slug, read once per instance.
	 *
	 * @var array<string, string>|null
	 */
	private ?array $byUpstream = null;

	/**
	 * Constructor.
	 *
	 * @param SchemaListingInterface $schemas The schema listing.
	 */
	public function __construct(
		private readonly SchemaListingInterface $schemas
	) {
	}//end __construct()

	/**
	 * The slug of the local schema imported from this URL, or null.
	 *
	 * @param string $url The resolved upstream URL.
	 *
	 * @return string|null The slug.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-003
	 */
	#[\Override]
	public function slugForUpstreamUrl(string $url): ?string {
		$slug = $this->upstreamMap()[$url] ?? null;
		if ($slug !== null) {
			return $slug;
		}

		$bySource = $this->schemas->findAll(limit: 1, filters: ['source' => $url]);
		if ($bySource === []) {
			return null;
		}

		return $bySource[0]->getSlug();
	}//end slugForUpstreamUrl()

	/**
	 * Upstream URL to slug for every schema with an importSource block.
	 *
	 * @return array<string, string> The map.
	 */
	private function upstreamMap(): array {
		if ($this->byUpstream !== null) {
			return $this->byUpstream;
		}

		$this->byUpstream = [];
		foreach ($this->schemas->findAllWithConfigurationKey(key: 'importSource') as $schema) {
			$this->remember(schema: $schema);
		}

		return $this->byUpstream;
	}//end upstreamMap()

	/**
	 * Remember a schema's upstream URL, when it has one.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return void
	 */
	private function remember(Schema $schema): void {
		$url = (($schema->getConfiguration() ?? [])['importSource']['upstream']['url'] ?? null);
		if (is_string($url) === true && $url !== '' && $schema->getSlug() !== null) {
			$this->byUpstream[$url] = (string) $schema->getSlug();
		}
	}//end remember()

}//end class
