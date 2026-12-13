<?php

/**
 * ExternalRecordRef — which external-register record a read asks for.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

/**
 * The record a read of {@see ExternalRegisterLookupInterface} asks for: the
 * register, the sourced schema and the key the host object holds.
 *
 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
 */
final class ExternalRecordRef {
	/**
	 * Name the record.
	 *
	 * @param string $register The register id or slug.
	 * @param string $schema   The sourced schema id or slug.
	 * @param string $key      The key, as the host object holds it.
	 *
	 * @spec openspec/changes/external-register-view-leaf/specs/object-source-providers/spec.md
	 */
	public function __construct(
		public readonly string $register,
		public readonly string $schema,
		public readonly string $key,
	) {
	}//end __construct()
}//end class
