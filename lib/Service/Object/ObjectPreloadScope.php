<?php

/**
 * ObjectPreloadScope: where a bulk preload looks for objects first.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * The register and the schemas a preload searches before every table.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final readonly class ObjectPreloadScope {
	/**
	 * Constructor.
	 *
	 * @param int|null       $registerId The register to look in first.
	 * @param list<int>|null $schemaIds  The schemas to look in before the register.
	 */
	public function __construct(
		public ?int $registerId,
		public ?array $schemaIds=null,
	) {
	}//end __construct()

	/**
	 * Whether the preload names schemas to search first.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function namesSchemas(): bool {
		return $this->schemaIds !== null && $this->schemaIds !== [];
	}//end namesSchemas()
}//end class
