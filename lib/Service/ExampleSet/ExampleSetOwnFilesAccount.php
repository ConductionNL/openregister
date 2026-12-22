<?php

/**
 * ExampleSetOwnFilesAccount
 *
 * Sets up OpenRegister's own files account before any other account in this
 * process, so the file events of a set's files are raised. Split out of
 * {@see ExampleSetFiles}.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface;
use OCP\Files\IRootFolder;
use OCP\Files\ISetupManager;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Sets up OpenRegister's own files account first.
 */
final class ExampleSetOwnFilesAccount {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the files account and Nextcloud's setup services lazily.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Set up OpenRegister's own files account before any other account in this process.
	 *
	 * Nextcloud raises its file events (NodeCreatedEvent and the rest) only for
	 * files under the account whose files a process set up first; see
	 * {@see ExampleSetFiles::setUpOwnAccountFirst()}. In a web request the
	 * signed-in account is already set up and this changes nothing. It never
	 * throws.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
	 */
	public function setUp(): void {
		try {
			$account = $this->container->get(FileAccountInterface::class)->getUser();
			if (interface_exists(ISetupManager::class) === true) {
				$this->container->get(ISetupManager::class)->setupForUser($account);
				return;
			}

			// Before Nextcloud 34: the user folder is set up on its first real use.
			$this->container->get(IRootFolder::class)->getUserFolder($account->getUID())->getStorage();
		} catch (Throwable) {
			return;
		}
	}//end setUp()
}//end class
