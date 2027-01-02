<?php

/**
 * Finds the importing app's own schema by slug.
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
use OCA\OpenRegister\Db\SchemaMapperInterface;
use Psr\Log\LoggerInterface;

/**
 * The app-scoped schema lookup of an import that has no register schema ids.
 *
 * Only the importing app's own schema with the slug is reused. When another
 * app already owns the slug, a warning says the import creates its own schema
 * instead of colliding with it.
 *
 * Moved out of ImportHandler unchanged, log lines included.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
final class AppSchemaBySlug
{

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemaMapper Finds the schemas.
	 * @param LoggerInterface       $logger       The logger.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly LoggerInterface $logger
	) {
	}//end __construct()

	/**
	 * Application-scoped fallback: resolve via
	 * `SchemaMapper::findByApplicationAndSlug()`. Used only when the caller
	 * has no register context for this slug (see
	 * {@see resolveExistingSchemaForImport()}).
	 *
	 * @param array $data The schema data (MUST carry a non-empty `slug`).
	 * @param string $appId The importing application id.
	 *
	 * @return Schema|null The app-owned schema, or null (create a new one).
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function resolveSchemaByApplication(array $data, string $appId): ?Schema {
		$existingSchema = $this->schemaMapper->findByApplicationAndSlug(slug: $data['slug'], application: $appId);
		if ($existingSchema !== null) {
			return $existingSchema;
		}

		$this->warnIfSlugOwnedByAnotherApp(data: $data, appId: $appId);
		return null;
	}//end resolveSchemaByApplication()

	/**
	 * Visibility: if the importing app owns none but a DIFFERENT app already owns the slug,
	 * surface the collision instead of silently forking. The caller still (correctly) creates its own schema.
	 *
	 * @param array  $data  The schema data (MUST carry a non-empty `slug`).
	 * @param string $appId The importing application id.
	 *
	 * @return void
	 */
	private function warnIfSlugOwnedByAnotherApp(array $data, string $appId): void {
		$foreignApp = $this->owningAppOfSlug(slug: $data['slug']);
		if ($foreignApp !== null && $foreignApp !== '' && $foreignApp !== $appId) {
			$this->logger->warning(
				message: sprintf(
					"[ImportHandler] Schema slug '%s' is already owned by app '%s'; "
					. "app '%s' will create its OWN schema to avoid a cross-app collision.",
					$data['slug'],
					$foreignApp,
					$appId
				),
				context: ['file' => __FILE__, 'line' => __LINE__, 'slug' => $data['slug']]
			);
		}
	}//end warnIfSlugOwnedByAnotherApp()

	/**
	 * The app owning the pre-existing schema with a slug; null when it has none or there is no unambiguous row.
	 *
	 * @param mixed $slug The schema slug.
	 *
	 * @return string|null The owning app.
	 */
	private function owningAppOfSlug(mixed $slug): ?string {
		try {
			// Stays global: a diagnostic on the app-scoped path, reached only when the import has no register
			// schema ids.
			// Import read: the definition serves this step's own work (register-schema-read-rbac).
			return $this->schemaMapper->find($slug, _rbac: false, _multitenancy: false)->getApplication();
		} catch (\Throwable $ignore) {
			// No pre-existing schema (or ambiguous) — nothing to warn about.
			$this->logger->debug(
				message: '[ImportHandler] No unambiguous pre-existing schema to check the owning app of',
				context: [
					'slug' => $slug,
					'exception' => $ignore->getMessage(),
				]
			);
			return null;
		}
	}//end owningAppOfSlug()
}//end class
