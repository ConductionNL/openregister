<?php

/**
 * Where an anonymisation's profile comes from: the schema's archival annotation and the profile's name.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

/**
 * The schema side of an anonymisation: its archival annotation and the name its profile goes by in the report.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class AnonymisationProfileSource {
	/**
	 * Hold the profile source.
	 *
	 * @param array<string, mixed> $annotation  The schema's archival annotation.
	 * @param string               $profileName What to call the profile in the report.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function __construct(
		public readonly array $annotation,
		public readonly string $profileName = '',
	) {
	}//end __construct()
}//end class
