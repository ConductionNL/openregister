<?php

/**
 * Finds an app's own schema that no register lists yet.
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
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Picks the schema an import may adopt instead of creating a duplicate.
 *
 * A schema qualifies when its slug matches exactly, its application is the
 * importing app, and no register lists it yet. The newest version wins.
 *
 * Moved out of ImportHandler unchanged.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
final class OwnUnlinkedSchemas
{

	/**
	 * Constructor.
	 *
	 * @param RegisterSchemaCatalogInterface $catalog The register and schema mappers.
	 */
	public function __construct(
		private readonly RegisterSchemaCatalogInterface $catalog
	) {
	}//end __construct()

	/**
	 * The importing app's own schema row with this slug that no register
	 * lists, the highest version when there are several; null without one or
	 * without an app id.
	 *
	 * @param string      $slug  The schema slug.
	 * @param string|null $appId The importing application id.
	 *
	 * @return Schema|null The row to adopt, or null.
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-an-import-adopts-its-apps-own-unlinked-schema
	 */
	public function findOwnUnlinkedSchema(string $slug, ?string $appId): ?Schema {
		// Without an app id (null or '') or a slug there is nothing to adopt.
		if ((string)$appId === '' || $slug === '') {
			return null;
		}

		return $this->newestOwnUnlinkedSchema(slug: $slug, appId: (string)$appId);
	}//end findOwnUnlinkedSchema()

	/**
	 * The newest schema with exactly this slug that the app owns and that no configuration links.
	 *
	 * @param string $slug  The slug being imported.
	 * @param string $appId The importing application id.
	 *
	 * @return Schema|null The row to adopt, or null.
	 *
	 * @spec openspec/specs/schema-import/spec.md#requirement-an-import-adopts-its-apps-own-unlinked-schema
	 */
	private function newestOwnUnlinkedSchema(string $slug, string $appId): ?Schema {
		$best = null;
		foreach ($this->schemasWithExactSlug(slug: $slug) as $candidate) {
			if ($this->isOwnUnlinkedSchema(candidate: $candidate, appId: $appId) === true) {
				$best = self::newerSchema(best: $best, candidate: $candidate);
			}
		}

		return $best;
	}//end newestOwnUnlinkedSchema()

	/**
	 * The schema rows whose slug is exactly this one (at most 50), or none when the lookup fails.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return Schema[] The rows, without RBAC.
	 */
	private function schemasWithExactSlug(string $slug): array {
		try {
			$candidates = $this->catalog->schemas()->findBySlug(slug: $slug, query: new ListQuery(limit: 50), _rbac: false);
		} catch (\Throwable $e) {
			return [];
		}

		return array_values(array_filter($candidates, static fn (Schema $candidate): bool => $candidate->getSlug() === $slug));
	}//end schemasWithExactSlug()

	/**
	 * Whether a schema row belongs to the importing app and no register lists it.
	 *
	 * @param Schema $candidate The schema row.
	 * @param string $appId     The importing application id.
	 *
	 * @return bool True when the row may be adopted.
	 */
	private function isOwnUnlinkedSchema(Schema $candidate, string $appId): bool {
		return $candidate->getApplication() === $appId
			&& $this->catalog->registers()->getAllRegisterIdsWithSchema((int)$candidate->getId()) === [];
	}//end isOwnUnlinkedSchema()

	/**
	 * The higher-versioned of two schema rows; the first one found wins a tie.
	 *
	 * @param Schema|null $best      The best row so far.
	 * @param Schema      $candidate The next row.
	 *
	 * @return Schema The row to keep.
	 */
	private static function newerSchema(?Schema $best, Schema $candidate): Schema {
		if ($best === null || version_compare((string)($candidate->getVersion() ?? '0'), (string)($best->getVersion() ?? '0')) > 0) {
			return $candidate;
		}

		return $best;
	}//end newerSchema()
}//end class
