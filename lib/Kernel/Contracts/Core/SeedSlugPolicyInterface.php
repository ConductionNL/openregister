<?php

/**
 * SeedSlugPolicyInterface: the object slug rules a configuration import applies to its seed objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObject\SlugRequest;

/**
 * The Configuration area decides a seed object's slug through this port; Core's
 * ObjectSlugHandler holds the slug rules (#4037).
 */
interface SeedSlugPolicyInterface {

	/**
	 * Whether the schema manages object slugs (`objectSlugField` is set).
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return bool True when slugs are managed.
	 */
	public function isManaged(Schema $schema): bool;

	/**
	 * The slug a client asked for, normalised, or null when it sent none.
	 *
	 * @param string|null $clientSlug The slug as sent.
	 *
	 * @return string|null The normalised slug.
	 */
	public function clientCandidate(string|null $clientSlug): string|null;

	/**
	 * The slug an object would like to have from its data, before any uniqueness check.
	 *
	 * @param array  $objectData The object's business data.
	 * @param Schema $schema     The schema.
	 *
	 * @return string|null The candidate, or null when there is none.
	 */
	public function candidate(array $objectData, Schema $schema): string|null;

	/**
	 * Set the slug of an entity being seeded.
	 *
	 * @param SlugRequest $request The entity, its schema and the seed's explicit slug.
	 *
	 * @return void
	 */
	public function applyOnSeed(SlugRequest $request): void;

	/**
	 * The slug with a UTC date-time suffix.
	 *
	 * @param string      $slug  The slug.
	 * @param string|null $stamp A `YmdHis` stamp to use instead of now.
	 *
	 * @return string The suffixed slug.
	 */
	public function withSuffix(string $slug, string|null $stamp=null): string;

	/**
	 * Whether a slug is a suffixed variant of a candidate.
	 *
	 * @param string $slug      The stored slug.
	 * @param string $candidate The unsuffixed candidate.
	 *
	 * @return bool True when $slug is $candidate with a date-time suffix.
	 */
	public function isSuffixOf(string $slug, string $candidate): bool;
}//end interface
