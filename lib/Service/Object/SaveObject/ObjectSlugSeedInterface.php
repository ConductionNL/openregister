<?php

/**
 * ObjectSlugSeedInterface: the slug decisions a seed import asks of the slug handler.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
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

namespace OCA\OpenRegister\Service\Object\SaveObject;

use OCA\OpenRegister\Db\Schema;

/**
 * The part of the object slug handler that the configuration import's seed slugs use.
 *
 * Lives in the Kernel so the Configuration component reaches the handler through a
 * contract and not through the Core class.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
interface ObjectSlugSeedInterface {
	/**
	 * Whether a schema manages its objects' slugs.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return bool True when `objectSlugField` is a non-empty string.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function isManaged(Schema $schema): bool;

	/**
	 * The normalised slug a client sent.
	 *
	 * @param string|null $clientSlug The slug as sent.
	 *
	 * @return string|null The normalised slug, or null when the client sent none.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function clientCandidate(string|null $clientSlug): string|null;

	/**
	 * The slug a schema derives from object data.
	 *
	 * @param array  $objectData The object data.
	 * @param Schema $schema     The schema.
	 *
	 * @return string|null The candidate, or null when there is none.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function candidate(array $objectData, Schema $schema): string|null;

	/**
	 * Set the slug of an object that a seed import creates.
	 *
	 * @param SlugRequest $request The entity, its schema and the slug the seed carries.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function applyOnSeed(SlugRequest $request): void;

	/**
	 * A slug with a time stamp suffix.
	 *
	 * @param string      $slug  The slug.
	 * @param string|null $stamp The 14 digit stamp, or null for the current one.
	 *
	 * @return string The suffixed slug.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function withSuffix(string $slug, string|null $stamp=null): string;

	/**
	 * Whether a slug is the candidate with a stamp suffix.
	 *
	 * @param string $slug      The stored slug.
	 * @param string $candidate The candidate it may be a suffixed variant of.
	 *
	 * @return bool True when the slug is a suffixed variant of the candidate.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function isSuffixOf(string $slug, string $candidate): bool;
}//end interface
