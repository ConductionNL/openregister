<?php

/**
 * The record an anonymisation reads: its uuid and its properties.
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
 * One record as stored: its uuid and its properties.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class AnonymisationRecord {
	/**
	 * Hold the record.
	 *
	 * @param string               $objectUuid The record.
	 * @param array<string, mixed> $payload    Its properties.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function __construct(
		public readonly string $objectUuid,
		public readonly array $payload,
	) {
	}//end __construct()
}//end class
