<?php

/**
 * Core port: the slug of an object a configuration import seeds.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * What the configuration import (Configuration) asks of the object slug rules (Core).
 *
 * Implemented by Service/Object/SaveObject/ObjectSlugHandler, so a seed object gets
 * its slug by the same rules as a save, without the import naming the Core class.
 *
 * @spec openspec/specs/object-lifecycle/spec.md#requirement-object-slugs-must-be-unique-within-a-register-and-schema-and-a-colliding-slug-must-not-be-written
 */
interface SeedObjectSlugsInterface {

	/**
	 * Whether the schema declares the property its objects take their slug from.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return bool
	 */
	public function isManaged(Schema $schema): bool;

	/**
	 * The slug an explicit `slug` in the data asks for, normalised, or null when it asks none.
	 *
	 * @param string|null $clientSlug The `slug` the data carries.
	 *
	 * @return string|null
	 */
	public function clientCandidate(string|null $clientSlug): string|null;

	/**
	 * The slug the schema's slug property gives this data, or null when the schema declares none.
	 *
	 * @param array<string, mixed> $objectData The object's data.
	 * @param Schema               $schema     The schema.
	 *
	 * @return string|null
	 */
	public function candidate(array $objectData, Schema $schema): string|null;

	/**
	 * Decide and set the slug of an object a seed-data import creates.
	 *
	 * @param ObjectEntity $entity     The entity being seeded (uuid already set).
	 * @param Schema       $schema     Its schema.
	 * @param string|null  $clientSlug An explicit `slug` in the seed data.
	 *
	 * @return void
	 */
	public function applyOnSeedTo(ObjectEntity $entity, Schema $schema, string|null $clientSlug): void;

	/**
	 * A slug with the date-time suffix a collision gets.
	 *
	 * @param string      $slug  The slug.
	 * @param string|null $stamp The suffix to use; now when null.
	 *
	 * @return string
	 */
	public function withSuffix(string $slug, string|null $stamp=null): string;

	/**
	 * Whether a slug is the candidate with a date-time suffix.
	 *
	 * @param string $slug      The stored slug.
	 * @param string $candidate The candidate.
	 *
	 * @return bool
	 */
	public function isSuffixOf(string $slug, string $candidate): bool;
}//end interface
