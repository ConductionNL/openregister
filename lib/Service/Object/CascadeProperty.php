<?php

/**
 * OpenRegister CascadeProperty
 *
 * One `cascade: true` property of a root's schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * A cascade property's name and its schema definition.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final readonly class CascadeProperty {
	/**
	 * Constructor.
	 *
	 * @param string               $name       The property name in the root's schema.
	 * @param array<string, mixed> $definition The property's schema definition.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		public string $name,
		public array $definition,
	) {
	}//end __construct()
}//end class
