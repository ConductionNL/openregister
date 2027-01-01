<?php

/**
 * Fetching a whole configuration package from a repository.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use RuntimeException;

/**
 * A brokered read of several paths of one repository at one ref.
 *
 * Every method is described on the implementation of FederatedConfigServiceInterface.
 */
interface ConfigPackageFetchInterface {

	/**
	 * Read a package's files out of a GitHub repository at a ref: one tarball
	 * download where possible, else the tree and one read per file; a brokered
	 * read the broker refuses is retried anonymously.
	 *
	 * @param string              $repo         The `owner/repo`.
	 * @param string|null         $ref          A branch, tag or commit; the default branch when null.
	 * @param array<int, string>  $paths        Exact paths, and prefixes ending in `/`; [] reads every file.
	 * @param string|null         $credentialId Optional broker credential.
	 * @param BrokerIdentity|null $identity     The app and acting user a brokered read names.
	 *
	 * @return array{files: array<string, string>, truncated: bool, source: string}
	 *
	 * @throws RuntimeException When the repository or the ref is not a safe GitHub coordinate.
	 */
	public function fetchPackage(
		string $repo,
		?string $ref = null,
		array $paths = [],
		?string $credentialId = null,
		?BrokerIdentity $identity = null
	): array;
}//end interface
