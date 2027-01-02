<?php

/**
 * OpenRegister SliceRequest
 *
 * Which attached slice is asked for, and in which format.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl;
namespace OCA\OpenRegister\Service\Shacl;

/**
 * The uuid of an attached slice and the format (`turtle` or `jsonld`) it is asked in.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-shapes-export/spec.md
 */
final class SliceRequest {

	/**
	 * Constructor.
	 *
	 * @param string $uuid   The slice's uuid in `configuration.shacl.shapes`.
	 * @param string $format `turtle` or `jsonld`.
	 */
	public function __construct(
		public readonly string $uuid,
		public readonly string $format,
	) {
	}//end __construct()
}//end class
