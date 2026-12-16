<?php

/**
 * GitHubClientInterface: the GitHub calls for configuration publishing, sync and issues.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use OCA\OpenRegister\Kernel\Contracts\GitHub\GitHubFilesInterface;
use OCA\OpenRegister\Kernel\Contracts\GitHub\GitHubIssuesInterface;
use OCA\OpenRegister\Kernel\Contracts\GitHub\GitHubRepositoriesInterface;
use OCA\OpenRegister\Kernel\Contracts\GitHub\GitHubTokensInterface;

/**
 * Every role together. Callers depend on the thinnest role that covers their use.
 */
interface GitHubClientInterface extends GitHubTokensInterface, GitHubIssuesInterface, GitHubRepositoriesInterface, GitHubFilesInterface {
}//end interface
