<?php

/**
 * OpenRegister GitHubTransport
 *
 * The HTTP client and logger every part of the GitHub handler talks to GitHub through.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Configuration
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Configuration;

use OCP\Http\Client\IClient;
use Psr\Log\LoggerInterface;

/**
 * The HTTP client and logger every part of the GitHub handler talks to GitHub through.
 *
 * @spec openspec/specs/configuration-import/spec.md
 */
final class GitHubTransport
{
	/**
	 * Bundle the client and the logger.
	 *
	 * @param IClient         $client HTTP client.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/configuration-import/spec.md
	 */
	public function __construct(
		public readonly IClient $client,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
