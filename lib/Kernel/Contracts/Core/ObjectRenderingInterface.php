<?php

/**
 * Core port: what callers outside Core read of object rendering.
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

/**
 * The rendering facts a caller outside Core needs (core.md section 3.2).
 *
 * Implemented by Service/Object/RenderObject, whose METADATA_COPIES refers here.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectRenderingInterface {

	/**
	 * The schema configuration keys that copy a property into `@self` metadata.
	 *
	 * @var array<string, string> configuration key => `@self` field
	 */
	public const METADATA_COPIES = [
		'objectNameField'        => 'name',
		'objectDescriptionField' => 'description',
		'objectSummaryField'     => 'summary',
		'objectImageField'       => 'image',
	];
}//end interface
