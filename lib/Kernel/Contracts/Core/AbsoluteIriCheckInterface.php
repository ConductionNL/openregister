<?php

/**
 * AbsoluteIriCheckInterface: Core's port for the IRI check callers outside the component use of JsonLdContextService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Declares only what callers outside the component use of JsonLdContextService (the
 * semantic property-reference validator in Integrations); the rest of the class stays its own.
 */
interface AbsoluteIriCheckInterface {

	/**
	 * Whether a value is an absolute IRI (has a scheme, e.g. `https:`).
	 *
	 * @param mixed $value The candidate value.
	 *
	 * @return bool True when the value is an absolute IRI.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function isAbsoluteIri(mixed $value): bool;
}//end interface
