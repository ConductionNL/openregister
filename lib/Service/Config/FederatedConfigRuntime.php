<?php

/**
 * OpenRegister FederatedConfigRuntime
 *
 * Where federated config sharing reads its organisation settings, logs, and learns who is acting.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use OCP\IAppConfig;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Where federated config sharing reads its organisation settings, logs, and learns who is acting.
 *
 * Groups collaborators of {@see FederatedConfigService} so its constructor stays small;
 * the container autowires it.
 *
 * @spec openspec/changes/federated-config-sharing/specs/federated-config-sharing/spec.md
 */
final class FederatedConfigRuntime {
	/**
	 * Bundle the collaborators.
	 *
	 * @param IAppConfig        $appConfig   Reads the org source allowlist and trust settings.
	 * @param LoggerInterface   $logger      The logger.
	 * @param IUserSession|null $userSession Names who installed a bundle in the log.
	 */
	public function __construct(
		public readonly IAppConfig $appConfig,
		public readonly LoggerInterface $logger,
		public readonly ?IUserSession $userSession = null,
	) {
	}//end __construct()
}//end class
