<?php

/**
 * Hands out an object sharing endpoint for one controller.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-star-an-object-without-changing-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Hands out an object sharing endpoint for one controller, so the controller
 * names the port and not the Core class behind it.
 */
interface ObjectSharingEndpointsInterface {

	/**
	 * The endpoint for one controller.
	 *
	 * @param string $file    The controller's file: names the log lines and their context.
	 * @param string $failure The generic message of the 500.
	 *
	 * @return ObjectSharingEndpointInterface
	 */
	public function endpoint(string $file, string $failure): ObjectSharingEndpointInterface;
}//end interface
