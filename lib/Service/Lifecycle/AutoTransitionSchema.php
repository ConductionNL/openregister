<?php

/**
 * OpenRegister AutoTransitionSchema
 *
 * The register and schema references of an automatic move's object, as
 * recorded off the event, and the schema's slug.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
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

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;

/**
 * Where the object of a decision lives, and its schema's slug.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class AutoTransitionSchema {

	/**
	 * Capture the object's table and schema slug.
	 *
	 * @param RegisterSchemaRef $table The register and schema references, as recorded off the event.
	 * @param string            $slug  The schema's slug, for log lines.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		public readonly RegisterSchemaRef $table,
		public readonly string $slug,
	) {
	}//end __construct()
}//end class
