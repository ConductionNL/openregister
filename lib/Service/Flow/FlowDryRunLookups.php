<?php

/**
 * What a dry run looks up before it walks: the flow, its document, the object and its caller.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IUserSession;

/**
 * What a dry run looks up before it walks: the flow, its document and the object.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class FlowDryRunLookups {
	/**
	 * Bundle the services.
	 *
	 * @param FlowServiceInterface           $flows    Finds the flow within the caller's organisation.
	 * @param FlowLocator                    $locator  Builds the flow document the engine walks.
	 * @param ObjectOperationsInterface      $objects  Reads the object with the caller's access.
	 * @param IUserSession|null              $session  The signed-in caller, whom the dry run acts as.
	 */
	public function __construct(
		public readonly FlowServiceInterface $flows,
		public readonly FlowLocator $locator,
		public readonly ObjectOperationsInterface $objects,
		public readonly ?IUserSession $session = null,
	) {
	}//end __construct()
}//end class
