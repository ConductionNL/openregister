<?php

/**
 * Builds the object sharing endpoint for a controller outside Core.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSharingEndpointInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSharingEndpointsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Log\LoggerInterface;

/**
 * Builds an ObjectSharingEndpoint over the object service and logger.
 */
final class ObjectSharingEndpoints implements ObjectSharingEndpointsInterface {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService Resolves and reads the object.
	 * @param LoggerInterface           $logger        Records unexpected failures.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The endpoint for one controller.
	 *
	 * @param string $file    The controller's file: names the log lines and their context.
	 * @param string $failure The generic message of the 500.
	 *
	 * @return ObjectSharingEndpointInterface
	 */
	#[\Override]
	public function endpoint(string $file, string $failure): ObjectSharingEndpointInterface {
		return new ObjectSharingEndpoint(objectService: $this->objectService, logger: $this->logger, file: $file, failure: $failure);
	}//end endpoint()
}//end class
