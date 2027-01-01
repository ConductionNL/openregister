<?php

/**
 * Where a seed reference sits: the schema, the property and the schema it points at.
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
 * @spec openspec/changes/archive/2026-11-30-aggregation-dialect-repair/tasks.md#6-adjacent-repair-a--seed-ref-resolution
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

/**
 * One reference property of a seed schema, and once its target is known, that target and
 * whether the property holds a list of references or a single one. SeedReferenceResolver
 * passes it from the property walk to the lookup and the warning.
 *
 * @spec openspec/changes/archive/2026-11-30-aggregation-dialect-repair/tasks.md#6-adjacent-repair-a--seed-ref-resolution
 */
final class SeedReferenceSite {

	/**
	 * The slug of the schema the referred object lives in; empty until withTarget().
	 *
	 * @var string
	 */
	public string $target = '';

	/**
	 * Whether the property holds a list of references rather than one.
	 *
	 * @var boolean
	 */
	public bool $list = false;

	/**
	 * A site without a target yet.
	 *
	 * @param string $schemaSlug The slug of the schema the property belongs to.
	 * @param string $property   The property's name.
	 *
	 * @spec openspec/changes/archive/2026-11-30-aggregation-dialect-repair/tasks.md#6-adjacent-repair-a--seed-ref-resolution
	 */
	public function __construct(
		public readonly string $schemaSlug,
		public readonly string $property,
	) {
	}//end __construct()

	/**
	 * The same site, pointing at a target schema.
	 *
	 * @param string $target The target schema's slug.
	 * @param bool   $list   Whether the property holds a list of references.
	 *
	 * @return self A copy with the target set; this site is unchanged.
	 *
	 * @spec openspec/changes/archive/2026-11-30-aggregation-dialect-repair/tasks.md#6-adjacent-repair-a--seed-ref-resolution
	 */
	public function withTarget(string $target, bool $list): self {
		$site         = clone $this;
		$site->target = $target;
		$site->list   = $list;

		return $site;
	}//end withTarget()
}//end class
