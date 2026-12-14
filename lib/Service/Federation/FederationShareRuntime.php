<?php

/**
 * The runtime services of FederationShareService: token randomness, logging and the remote sender.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Federation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Federation;

use OCP\Security\ISecureRandom;
use Psr\Log\LoggerInterface;

/**
 * Token generator, logger and the optional OCM sender, bundled for FederationShareService.
 */
final class FederationShareRuntime {

	/**
	 * Constructor.
	 *
	 * @param ISecureRandom       $secureRandom Secure token generator.
	 * @param LoggerInterface     $logger       Logger.
	 * @param OcmShareSender|null $sender       Sends a share to another instance and tells it about status
	 *                                          changes; absent, shares stay local.
	 */
	public function __construct(
		public readonly ISecureRandom $secureRandom,
		public readonly LoggerInterface $logger,
		public readonly ?OcmShareSender $sender = null,
	) {
	}//end __construct()
}//end class
