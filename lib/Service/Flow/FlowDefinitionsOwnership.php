<?php

/**
 * OpenRegister flow definitions ownership
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\DefaultOrganisationInterface;

/**
 * Who a flow FlowDefinitions stores belongs to: the caller, or the active or default organisation.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
final class FlowDefinitionsOwnership {
	/**
	 * Bundle the ownership services.
	 *
	 * @param FlowCaller                        $caller   The caller's ownership.
	 * @param ActiveOrganisationReaderInterface $active   The active organisation a new shipped flow goes to.
	 * @param DefaultOrganisationInterface      $defaults The default organisation, when there is no active one.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function __construct(
		public readonly FlowCaller $caller,
		public readonly ActiveOrganisationReaderInterface $active,
		public readonly DefaultOrganisationInterface $defaults,
	) {
	}//end __construct()
}//end class
