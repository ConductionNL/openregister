<?php

/**
 * ArchiveMemberEnumerator
 *
 * Lists the members of a zip archive, and of zips nested one level inside it,
 * under stated bounds, without writing any member to the file system
 * (REQ-AMS-001). Shared with the upload malware scan.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Kernel\Contracts\Core\FileSettingsReaderInterface;
use OCP\Files\File;
use OCP\Files\IMimeTypeDetector;
use OCP\ITempManager;
use Psr\Log\LoggerInterface;
use Throwable;
use ZipArchive;

/**
 * Enumerates archive members and stops at the first bound exceeded.
 *
 * A member path that leaves the archive is listed as refused and never
 * resolved; an encrypted member is listed as encrypted and not opened. A
 * nested zip is read from the outer archive into a temporary file of its
 * already-bounded size, never extracted next to the archive.
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs
 */
class ArchiveMemberEnumerator {

	/**
	 * The MIME type of a zip.
	 *
	 * @var string
	 */
	private const ZIP_MIME = 'application/zip';

	/**
	 * Constructor.
	 *
	 * @param IMimeTypeDetector           $mimes    Detects a member's MIME type from its name.
	 * @param ITempManager                $temp     Temporary files for the archive and a nested zip.
	 * @param FileSettingsReaderInterface $settings The file settings holding the bounds.
	 * @param LoggerInterface             $logger   The logger.
	 */
	public function __construct(
		private readonly IMimeTypeDetector $mimes,
		private readonly ITempManager $temp,
		private readonly FileSettingsReaderInterface $settings,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Enumerate a Nextcloud file that is a zip archive.
	 *
	 * @param File $file The archive.
	 *
	 * @return ArchiveListing
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs
	 */
	public function enumerate(File $file): ArchiveListing {
		$path = $this->temp->getTemporaryFile('.zip');
		if ($path === false) {
			return new ArchiveListing();
		}

		$source = $file->fopen('r');
		$target = fopen($path, 'w');
		if ($source === false || $target === false) {
			return new ArchiveListing();
		}

		stream_copy_to_stream($source, $target);
		fclose($source);
		fclose($target);

		return $this->enumeratePath(path: $path);
	}//end enumerate()

	/**
	 * Enumerate a zip archive at a local path.
	 *
	 * @param string             $path   The archive's local path.
	 * @param ArchiveBounds|null $bounds The bounds; the file settings' when null.
	 *
	 * @return ArchiveListing An empty listing when the file is not a readable zip.
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs
	 */
	public function enumeratePath(string $path, ?ArchiveBounds $bounds=null): ArchiveListing {
		$walk = new ArchiveWalk(bounds: ($bounds ?? $this->bounds()), listing: new ArchiveListing());
		$zip  = new ZipArchive();
		if ($zip->open($path, ZipArchive::RDONLY) !== true) {
			return $walk->listing;
		}

		$this->walk(level: new ArchiveLevel(zip: $zip, walk: $walk));
		$zip->close();

		return $walk->listing;
	}//end enumeratePath()

	/**
	 * Whether a member path leaves the archive: absolute, a drive letter, a
	 * NUL byte or a `..` segment.
	 *
	 * @param string $name The member path as stored.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs
	 */
	public static function leavesTheArchive(string $name): bool {
		if ($name === '' || str_contains($name, "\0") === true || preg_match('#^([/\\\\]|[A-Za-z]:)#', $name) === 1) {
			return true;
		}

		return in_array('..', preg_split('#[/\\\\]#', $name), true);
	}//end leavesTheArchive()

	/**
	 * The configured bounds, else the defaults.
	 *
	 * @return ArchiveBounds
	 */
	private function bounds(): ArchiveBounds {
		try {
			$settings = $this->settings->getFileSettingsOnly();
		} catch (Throwable $failure) {
			$this->logger->warning(
				'[ArchiveMemberEnumerator] File settings unreadable, using the default bounds',
				['exception' => $failure->getMessage()]
			);
			return new ArchiveBounds();
		}

		return ArchiveBounds::fromSettings(fileSettings: $settings);
	}//end bounds()

	/**
	 * List one archive's members into the walk; false when a bound stopped it.
	 *
	 * @param ArchiveLevel $level The archive, its place and the walk.
	 *
	 * @return bool
	 */
	private function walk(ArchiveLevel $level): bool {
		for ($index = 0; $index < $level->zip->numFiles; $index++) {
			$stat = $level->zip->statIndex($index);
			if ($stat === false || str_ends_with((string) $stat['name'], '/') === true) {
				continue;
			}

			if ($this->member(level: $level, stat: $stat) === false) {
				return false;
			}
		}

		return true;
	}//end walk()

	/**
	 * List one member, and open it when it is a nested zip; false when a bound stopped the walk.
	 *
	 * @param ArchiveLevel         $level The archive the member is in.
	 * @param array<string, mixed> $stat  The member's statIndex() entry.
	 *
	 * @return bool
	 */
	private function member(ArchiveLevel $level, array $stat): bool {
		$name       = (string) $stat['name'];
		$path       = $level->prefix.$name;
		$size       = (int) ($stat['size'] ?? 0);
		$compressed = (int) ($stat['comp_size'] ?? 0);

		$level->walk->members++;
		if ($level->walk->members > $level->walk->bounds->maxMembers) {
			$level->walk->listing->stop(bound: 'maxMembers', member: $path);
			return false;
		}

		$entry = [
			'path'           => $path,
			'size'           => $size,
			'compressedSize' => $compressed,
			'mimeType'       => '',
			'status'         => ArchiveListing::LISTED,
			'depth'          => $level->depth,
		];
		if (self::leavesTheArchive(name: $name) === true) {
			$level->walk->listing->add(member: array_merge($entry, ['status' => ArchiveListing::REFUSED]));
			return true;
		}

		$entry['mimeType'] = $this->mimes->detectPath($name);
		if ((int) ($stat['encryption_method'] ?? 0) !== 0) {
			$level->walk->listing->add(member: array_merge($entry, ['status' => ArchiveListing::ENCRYPTED]));
			return true;
		}

		$bound = $level->walk->exceeds(size: $size, compressed: $compressed);
		if ($bound !== null) {
			$level->walk->listing->stop(bound: $bound, member: $path);
			return false;
		}

		$level->walk->listing->add(member: $entry);
		if ($entry['mimeType'] !== self::ZIP_MIME) {
			return true;
		}

		if ($level->depth + 1 > $level->walk->bounds->maxDepth) {
			$level->walk->listing->stop(bound: 'maxDepth', member: $path);
			return false;
		}

		return $this->nested(level: $level, name: $name);
	}//end member()

	/**
	 * Open a nested zip from a temporary copy and list its members.
	 *
	 * @param ArchiveLevel $level The outer archive.
	 * @param string       $name  The member's name in the outer archive.
	 *
	 * @return bool
	 */
	private function nested(ArchiveLevel $level, string $name): bool {
		$copy = $this->temp->getTemporaryFile('.zip');
		if ($copy === false) {
			return true;
		}

		$source = $level->zip->getStream($name);
		$target = fopen($copy, 'w');
		if ($source === false || $target === false) {
			return true;
		}

		stream_copy_to_stream($source, $target);
		fclose($source);
		fclose($target);

		$inner = new ZipArchive();
		if ($inner->open($copy, ZipArchive::RDONLY) !== true) {
			return true;
		}

		$complete = $this->walk(level: $level->inner(zip: $inner, path: $level->prefix.$name));
		$inner->close();

		return $complete;
	}//end nested()
}//end class
