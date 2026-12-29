<?php

/**
 * Earlier versions of a managed file, read through the versions app.
 *
 * The move carries a file's earlier versions to its copy oldest first. The
 * versions app is optional, and a storage may keep no versions at all, so
 * everything is reached through the container and answers "none" when the app
 * or its manager is absent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCP\App\IAppManager;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\IUserManager;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Lists, reads and detects support for earlier versions.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class DocumentVersions {

	/**
	 * The versions app's manager, by name: the app is optional.
	 */
	public const MANAGER = 'OCA\Files_Versions\Versions\IVersionManager';

	/**
	 * Constructor.
	 *
	 * @param IAppManager        $appManager  Says whether the versions app is enabled.
	 * @param IUserManager       $userManager Resolves the openregister account.
	 * @param ContainerInterface $container   Reaches the optional version manager.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly IUserManager $userManager,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Whether a folder's storage keeps earlier versions.
	 *
	 * @param Folder $folder The target root.
	 *
	 * @return bool False when the versions app is off, absent, or has no backend for the storage.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function keepsVersions(Folder $folder): bool {
		$manager = $this->manager();
		if ($manager === null || method_exists($manager, 'getBackendForStorage') === false) {
			return false;
		}

		try {
			$manager->getBackendForStorage($folder->getStorage());
		} catch (\Throwable $e) {
			return false;
		}

		return true;
	}//end keepsVersions()

	/**
	 * A file's earlier versions, oldest first, without the current bytes.
	 *
	 * @param File $file The file.
	 *
	 * @return list<object> The versions app's version objects (`getTimestamp()`).
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function versionsOf(File $file): array {
		$manager = $this->manager();
		$account = $this->userManager->get(DocumentStore::ACCOUNT);
		if ($manager === null || $account === null) {
			return [];
		}

		// The versions app lists the current bytes as a version too (revision = the file's mtime); that one
		// has no stored copy to read and is not an earlier version, so it is left out.
		$versions = self::earlierThan(versions: $manager->getVersionsForFile($account, $file), current: (int)$file->getMTime());
		usort($versions, static fn (object $a, object $b): int => ((int)$a->getTimestamp() <=> (int)$b->getTimestamp()));
		return $versions;
	}//end versionsOf()

	/**
	 * The versions that are not the current bytes, in the order the versions app gave them.
	 *
	 * @param iterable<mixed> $versions The versions app's list for the file.
	 * @param int             $current  The file's mtime, the revision of the current bytes.
	 *
	 * @return list<object>
	 */
	private static function earlierThan(iterable $versions, int $current): array {
		$earlier = [];
		foreach ($versions as $version) {
			if (is_object($version) === true && (int)$version->getTimestamp() !== $current) {
				$earlier[] = $version;
			}
		}

		return $earlier;
	}//end earlierThan()

	/**
	 * Open an earlier version's bytes.
	 *
	 * @param object $version A version from versionsOf().
	 *
	 * @return resource
	 *
	 * @throws RuntimeException When the version cannot be read.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function read(object $version) {
		[$stream, $cause] = $this->attemptRead(version: $version);
		if (is_resource($stream) === false) {
			throw new RuntimeException(self::unreadable(version: $version, cause: $cause), 0, $cause);
		}

		return $stream;
	}//end read()

	/**
	 * Ask the versions manager for a version's bytes.
	 *
	 * @param object $version A version from versionsOf().
	 *
	 * @return array{0: mixed, 1: \Throwable|null} What the manager returned (false without a manager
	 *                                             or on failure), and the failure.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function attemptRead(object $version): array {
		$manager = $this->manager();
		if ($manager === null) {
			return [false, null];
		}

		try {
			return [$manager->read($version), null];
		} catch (\Throwable $e) {
			return [false, $e];
		}
	}//end attemptRead()

	/**
	 * Name the version that cannot be read, so the move report says which one and why.
	 *
	 * @param object          $version The version.
	 * @param \Throwable|null $cause   What the versions app threw, if anything.
	 *
	 * @return string
	 */
	private static function unreadable(object $version, ?\Throwable $cause): string {
		$message = 'An earlier version cannot be read';
		if (method_exists($version, 'getTimestamp') === true) {
			$message .= ' (saved ' . gmdate(DATE_ATOM, (int)$version->getTimestamp()) . ')';
		}

		if ($cause === null) {
			return $message . '.';
		}

		return $message . ': its stored copy is missing or unreadable (' . $cause->getMessage() . ').';
	}//end unreadable()

	/**
	 * The version manager, or null when the versions app is off or absent.
	 *
	 * @return object|null
	 */
	private function manager(): ?object {
		if ($this->appManager->isInstalled('files_versions') === false || interface_exists(self::MANAGER) === false) {
			return null;
		}

		return $this->resolveManager();
	}//end manager()

	/**
	 * The version manager from the container, or null when it cannot be resolved.
	 *
	 * @return object|null
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function resolveManager(): ?object {
		try {
			$manager = $this->container->get(self::MANAGER);
		} catch (\Throwable $e) {
			return null;
		}

		if (is_object($manager) === false) {
			return null;
		}

		return $manager;
	}//end resolveManager()
}//end class
