<?php

/**
 * Unpacks a GitHub repository tarball into the files a read wants.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use FilesystemIterator;
use OCP\ITempManager;
use PharData;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;

/**
 * Turns the bytes of `GET /repos/{o}/{r}/tarball/{ref}` into a `path => contents` map.
 *
 * GitHub's tarball holds one root folder, `<owner>-<repo>-<sha>/`; paths come
 * back without it. Makes no outbound call. Never partial: any failure, or
 * wanted files over the byte bound, answers null, so the caller can fall back
 * to a file-by-file read instead of merging two partial sets.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */
class GitHubArchiveExtractor {

	/**
	 * Constructor.
	 *
	 * @param ITempManager|null $tempManager Hands out temporary paths; the system temp folder when null.
	 */
	public function __construct(
		private readonly ?ITempManager $tempManager = null,
	) {
	}//end __construct()

	/**
	 * The wanted files of a tarball, or null when it cannot be read within the bound.
	 *
	 * @param string   $body     The tarball bytes.
	 * @param callable $wanted   `fn (string $path): bool` on paths without the archive root.
	 * @param int      $maxBytes The most bytes the archive, and the wanted files together, may hold.
	 *
	 * @return array<string, string>|null
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function extract(string $body, callable $wanted, int $maxBytes): ?array {
		if (self::withinBound(body: $body, maxBytes: $maxBytes) === false) {
			return null;
		}

		$archivePath = $this->temporaryFile();
		$extractDir  = $this->temporaryFolder();
		try {
			$written = self::written(archivePath: $archivePath, body: $body);
			return self::unpackedFiles(archivePath: $written, extractDir: (string)$extractDir, wanted: $wanted, maxBytes: $maxBytes);
		} catch (Throwable $e) {
			return null;
		} finally {
			self::cleanup(archivePath: $archivePath, extractDir: $extractDir);
		}//end try
	}//end extract()

	/**
	 * Whether a tarball is worth unpacking: not empty and not over the byte bound.
	 *
	 * @param string $body     The tarball bytes.
	 * @param int    $maxBytes The most bytes the archive may hold.
	 *
	 * @return bool
	 */
	private static function withinBound(string $body, int $maxBytes): bool {
		return $body !== '' && strlen($body) <= $maxBytes;
	}//end withinBound()

	/**
	 * The archive path once the bytes are written to it, or null when there is no path or the write fails.
	 *
	 * @param string|null $archivePath The temporary archive file.
	 * @param string      $body        The tarball bytes.
	 *
	 * @return string|null
	 */
	private static function written(?string $archivePath, string $body): ?string {
		if ($archivePath === null || file_put_contents($archivePath, $body) === false) {
			return null;
		}

		return $archivePath;
	}//end written()

	/**
	 * Unpack a written archive and answer the wanted files below its one root folder, or null.
	 *
	 * @param string|null $archivePath The written archive, null when writing failed.
	 * @param string      $extractDir  The unpack folder, '' when none could be made.
	 * @param callable    $wanted      Whether a relative path is wanted.
	 * @param int         $maxBytes    The most bytes the wanted files may hold together.
	 *
	 * @return array<string, string>|null Null when there is no single root folder or the files exceed the bound.
	 */
	private static function unpackedFiles(?string $archivePath, string $extractDir, callable $wanted, int $maxBytes): ?array {
		$root = self::extractedRoot(archivePath: $archivePath, extractDir: $extractDir);
		if ($root === null) {
			return null;
		}

		return self::collect(root: $root, wanted: $wanted, maxBytes: $maxBytes);
	}//end unpackedFiles()

	/**
	 * Unpack a written archive into the unpack folder and answer its one root folder, or null.
	 *
	 * @param string|null $archivePath The written archive, null when writing failed.
	 * @param string      $extractDir  The unpack folder, '' when none could be made.
	 *
	 * @return string|null Null when nothing was written, there is no unpack folder or no single root folder.
	 */
	private static function extractedRoot(?string $archivePath, string $extractDir): ?string {
		if ($archivePath === null || $extractDir === '') {
			return null;
		}

		(new PharData($archivePath))->extractTo($extractDir, null, true);
		return self::singleRoot(extractDir: $extractDir);
	}//end extractedRoot()

	/**
	 * A temporary file path ending in `.tar.gz`, or null.
	 *
	 * @return string|null
	 */
	private function temporaryFile(): ?string {
		if ($this->tempManager !== null) {
			$path = $this->tempManager->getTemporaryFile('.tar.gz');
			if (is_string($path) === false) {
				return null;
			}

			return $path;
		}

		$base = tempnam(sys_get_temp_dir(), 'or-archive-');
		if ($base === false) {
			return null;
		}

		unlink($base);
		return $base . '.tar.gz';
	}//end temporaryFile()

	/**
	 * A fresh temporary folder, or null.
	 *
	 * @return string|null
	 */
	private function temporaryFolder(): ?string {
		if ($this->tempManager !== null) {
			$path = $this->tempManager->getTemporaryFolder();
			if (is_string($path) === false) {
				return null;
			}

			return rtrim($path, '/');
		}

		$path = sys_get_temp_dir() . '/or-extract-' . bin2hex(random_bytes(8));
		if (mkdir($path, 0700) === false) {
			return null;
		}

		return $path;
	}//end temporaryFolder()

	/**
	 * The archive's one root folder, or null when it has none or several.
	 *
	 * @param string $extractDir Where the archive was unpacked.
	 *
	 * @return string|null
	 */
	private static function singleRoot(string $extractDir): ?string {
		$roots = array_values(
			array_filter(
				(array)scandir($extractDir),
				static fn ($entry): bool => self::isSubfolder(extractDir: $extractDir, entry: $entry)
			)
		);

		if (count($roots) !== 1) {
			return null;
		}

		return $extractDir . '/' . $roots[0];
	}//end singleRoot()

	/**
	 * Whether a directory entry names a real subfolder (not `.` or `..`).
	 *
	 * @param string $extractDir The folder the entry was listed in.
	 * @param mixed  $entry      The entry name.
	 *
	 * @return bool
	 */
	private static function isSubfolder(string $extractDir, mixed $entry): bool {
		return is_string($entry) === true && $entry !== '.' && $entry !== '..' && is_dir($extractDir . '/' . $entry) === true;
	}//end isSubfolder()

	/**
	 * The wanted files below a root, sorted by path, or null when they exceed the bound.
	 *
	 * @param string   $root     The archive's root folder.
	 * @param callable $wanted   Whether a relative path is wanted.
	 * @param int      $maxBytes The most bytes the wanted files may hold together.
	 *
	 * @return array<string, string>|null
	 */
	private static function collect(string $root, callable $wanted, int $maxBytes): ?array {
		$files = [];
		$bytes = 0;
		foreach (self::wantedFiles(root: $root, wanted: $wanted) as $relative => $pathname) {
			$contents = file_get_contents($pathname);
			$bytes   += strlen((string)$contents);
			if ($contents === false || $bytes > $maxBytes) {
				return null;
			}

			$files[$relative] = $contents;
		}

		ksort($files, SORT_STRING);
		return $files;
	}//end collect()

	/**
	 * The wanted plain files below a root, as relative path => full path, read lazily.
	 *
	 * @param string   $root   The archive's root folder.
	 * @param callable $wanted Whether a relative path is wanted.
	 *
	 * @return iterable<string, string>
	 */
	private static function wantedFiles(string $root, callable $wanted): iterable {
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $info) {
			if (self::isPlainFile(info: $info) === false) {
				continue;
			}

			$relative = ltrim(str_replace('\\', '/', substr($info->getPathname(), strlen($root))), '/');
			if ($wanted($relative) === true) {
				yield $relative => $info->getPathname();
			}
		}
	}//end wantedFiles()

	/**
	 * Whether an iterated entry is a regular file and not a symlink.
	 *
	 * @param mixed $info The iterated entry.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true SplFileInfo $info
	 */
	private static function isPlainFile(mixed $info): bool {
		return $info instanceof SplFileInfo && $info->isFile() === true && $info->isLink() === false;
	}//end isPlainFile()

	/**
	 * Remove the temporary archive and the unpacked tree.
	 *
	 * @param string|null $archivePath The archive file.
	 * @param string|null $extractDir  The unpack folder.
	 *
	 * @return void
	 */
	private static function cleanup(?string $archivePath, ?string $extractDir): void {
		if ($archivePath !== null && is_file($archivePath) === true) {
			unlink($archivePath);
		}

		self::removeTree(dir: $extractDir);
	}//end cleanup()

	/**
	 * Remove an unpacked tree, deepest entries first; nothing when there is none.
	 *
	 * @param string|null $dir The unpack folder.
	 *
	 * @return void
	 */
	private static function removeTree(?string $dir): void {
		if ($dir === null || is_dir($dir) === false) {
			return;
		}

		$entries = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($entries as $info) {
			self::removeEntry(info: $info);
		}

		rmdir($dir);
	}//end removeTree()

	/**
	 * Remove one entry of an unpacked tree: a real folder with rmdir, anything else with unlink.
	 *
	 * @param mixed $info The iterated entry.
	 *
	 * @return void
	 */
	private static function removeEntry(mixed $info): void {
		if (($info instanceof SplFileInfo) === false) {
			return;
		}

		if ($info->isDir() === true && $info->isLink() === false) {
			rmdir($info->getPathname());
			return;
		}

		unlink($info->getPathname());
	}//end removeEntry()
}//end class
