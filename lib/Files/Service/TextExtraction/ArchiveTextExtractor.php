<?php

/**
 * OpenRegister ArchiveTextExtractor
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\TextExtraction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use OCA\OpenRegister\Service\File\ArchiveBounds;
use OCA\OpenRegister\Service\File\ArchiveListing;
use OCA\OpenRegister\Service\File\ArchiveMemberEnumerator;
use OCP\Files\File;
use Psr\Log\LoggerInterface;
use Throwable;
use ZipArchive;

/**
 * Reads the text of each member of a zip archive in memory, with the existing
 * extractors, under the bounds the enumerator applies.
 *
 * Members are never written to Nextcloud Files: a member exists only as the
 * text returned here. A member path is only ever used as a name inside the
 * archive, never against the file system.
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md
 */
class ArchiveTextExtractor {

	/**
	 * The MIME types of a zip archive.
	 *
	 * @var array<int, string>
	 */
	private const ZIP_TYPES = ['application/zip', 'application/x-zip-compressed'];

	/**
	 * Archive types that are reported, not opened.
	 *
	 * @var array<int, string>
	 */
	private const UNSUPPORTED_TYPES = [
		'application/x-tar',
		'application/x-gtar',
		'application/x-7z-compressed',
		'application/vnd.rar',
		'application/x-rar',
		'application/x-rar-compressed',
	];



	/**
	 * Constructor.
	 *
	 * @param ArchiveMemberEnumerator $enumerator Lists the members under the bounds.
	 * @param ArchiveMemberReader     $reader     Turns one member's bytes into text.
	 * @param LoggerInterface         $logger     Logger; never given member text.
	 */
	public function __construct(
		private readonly ArchiveMemberEnumerator $enumerator,
		private readonly ArchiveMemberReader $reader,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether this extractor opens a file of this type (a zip).
	 *
	 * The instance form of {@see self::isZip()}, so a service holding the
	 * extractor asks it rather than reaching the class by name.
	 *
	 * @param string $mimeType The MIME type.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public function opens(string $mimeType): bool {
		return self::isZip(mimeType: $mimeType);
	}//end opens()

	/**
	 * Whether a file of this type is indexed as an archive: opened member by
	 * member, or reported as an archive that is not opened.
	 *
	 * @param string $mimeType The MIME type.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-what-could-not-be-opened-is-reported-req-ams-003
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public function handles(string $mimeType): bool {
		return self::isZip(mimeType: $mimeType) === true || self::isUnsupportedArchive(mimeType: $mimeType) === true;
	}//end handles()

	/**
	 * Whether a file of this type is an archive this class opens.
	 *
	 * @param string $mimeType The MIME type.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md
	 */
	public static function isZip(string $mimeType): bool {
		return in_array($mimeType, self::ZIP_TYPES, true);
	}//end isZip()

	/**
	 * Whether a file of this type is an archive that is reported, not opened.
	 *
	 * @param string $mimeType The MIME type.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md
	 */
	public static function isUnsupportedArchive(string $mimeType): bool {
		return in_array($mimeType, self::UNSUPPORTED_TYPES, true);
	}//end isUnsupportedArchive()

	/**
	 * The text of each member of an archive file.
	 *
	 * @param File $file The archive.
	 *
	 * @return ArchiveExtraction The member texts and what could not be read.
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
	 */
	public function extractFile(File $file): ArchiveExtraction {
		$mimeType = (string) $file->getMimeType();
		if (self::isZip(mimeType: $mimeType) === false) {
			return new ArchiveExtraction(archiveType: $mimeType, supported: false);
		}

		return $this->extractZip(file: $file, mimeType: $mimeType);
	}//end extractFile()

	/**
	 * The member texts of a zip file, read from a local copy that is removed afterwards.
	 *
	 * @param File   $file     The zip archive.
	 * @param string $mimeType Its mime type.
	 *
	 * @return ArchiveExtraction The member texts and what could not be read.
	 */
	private function extractZip(File $file, string $mimeType): ArchiveExtraction {
		$path = tempnam(sys_get_temp_dir(), 'or-archive-');
		if ($path === false) {
			return $this->unreadable(archiveType: $mimeType, name: (string) $file->getName());
		}

		try {
			if ($this->copyToPath(file: $file, path: $path) === false) {
				return $this->unreadable(archiveType: $mimeType, name: (string) $file->getName());
			}

			return $this->extractPath(path: $path, archiveType: $mimeType);
		} finally {
			// NOSEMGREP: php.lang.security.unlink-use.unlink-use -- The path is the tempnam() file this method created.
			unlink($path);
		}
	}//end extractZip()

	/**
	 * Copy a Nextcloud file's content to a local path.
	 *
	 * @param File   $file The source file.
	 * @param string $path The local target path.
	 *
	 * @return bool False when either side could not be opened.
	 */
	private function copyToPath(File $file, string $path): bool {
		$source = $file->fopen('r');
		$target = fopen($path, 'w');
		if ($source === false || $target === false) {
			return false;
		}

		stream_copy_to_stream($source, $target);
		fclose($source);
		fclose($target);
		return true;
	}//end copyToPath()

	/**
	 * The text of each member of a zip archive on disk.
	 *
	 * @param string             $path        The archive path.
	 * @param string             $archiveType The archive MIME type.
	 * @param ArchiveBounds|null $bounds      The bounds; the file settings when null.
	 *
	 * @return ArchiveExtraction The member texts and what could not be read.
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-what-could-not-be-opened-is-reported-req-ams-003
	 */
	public function extractPath(string $path, string $archiveType='application/zip', ?ArchiveBounds $bounds=null): ArchiveExtraction {
		$extraction = new ArchiveExtraction(archiveType: $archiveType);
		$listing    = $this->enumerator->enumeratePath(path: $path, bounds: $bounds);
		$zip        = self::openZip(path: $path);
		if ($zip === null) {
			$extraction->addUnread(path: '', reason: 'unreadable');
			return $extraction;
		}

		$this->readListing(
			listing: $listing,
			reading: new ArchiveReading(containers: new ArchiveContainers(outer: $zip), extraction: $extraction)
		);

		self::noteStop(listing: $listing, extraction: $extraction);

		return $extraction;
	}//end extractPath()

	/**
	 * Record the member the listing stopped at, when a bound stopped it, as not read.
	 *
	 * @param ArchiveListing    $listing    The members under the bounds.
	 * @param ArchiveExtraction $extraction The extraction to note it on.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-what-could-not-be-opened-is-reported-req-ams-003
	 */
	private static function noteStop(ArchiveListing $listing, ArchiveExtraction $extraction): void {
		if ($listing->stoppedAt() !== null) {
			$extraction->addUnread(path: $listing->stoppedMember(), reason: 'over-bound:'.$listing->stoppedAt());
		}
	}//end noteStop()

	/**
	 * The zip archive at a path, opened read-only, or null when it cannot be opened.
	 *
	 * @param string $path The archive path.
	 *
	 * @return ZipArchive|null The open archive.
	 */
	private static function openZip(string $path): ?ZipArchive {
		$zip = new ZipArchive();
		if ($zip->open($path, ZipArchive::RDONLY) !== true) {
			return null;
		}

		return $zip;
	}//end openZip()

	/**
	 * Read every listed member into the reading's extraction, then close its containers.
	 *
	 * @param ArchiveListing $listing The members under the bounds.
	 * @param ArchiveReading $reading The open archive and the extraction.
	 *
	 * @return void
	 */
	private function readListing(ArchiveListing $listing, ArchiveReading $reading): void {
		try {
			foreach ($listing->members() as $member) {
				$this->readMember(member: $member, reading: $reading);
			}
		} finally {
			$reading->containers->close();
		}
	}//end readListing()

	/**
	 * Read one listed member into the extraction.
	 *
	 * @param array<string, mixed> $member  The listed member.
	 * @param ArchiveReading       $reading The open archives and the extraction.
	 *
	 * @return void
	 */
	private function readMember(array $member, ArchiveReading $reading): void {
		$status = (string) $member['status'];
		if ($status !== ArchiveListing::LISTED) {
			$reading->extraction->addUnread(path: (string) $member['path'], reason: $status);
			return;
		}

		if (self::isZip(mimeType: (string) $member['mimeType']) === true) {
			// A nested archive is a container: its own members are listed after it.
			$reading->containers->openNested(path: (string) $member['path']);
			return;
		}

		$this->readLeaf(member: $member, reading: $reading);
	}//end readMember()

	/**
	 * Read one listed member that is not a container into the extraction.
	 *
	 * @param array<string, mixed> $member  The listed member.
	 * @param ArchiveReading       $reading The open archives and the extraction.
	 *
	 * @return void
	 */
	private function readLeaf(array $member, ArchiveReading $reading): void {
		$path   = (string) $member['path'];
		$text   = $this->safeMemberText(bytes: $reading->containers->read(path: $path), mimeType: (string) $member['mimeType']);
		$reason = $this->unreadReason(text: $text);
		if ($reason !== null) {
			$reading->extraction->addUnread(path: $path, reason: $reason);
			return;
		}

		if (trim($text) !== '') {
			$reading->extraction->addText(path: $path, text: $text);
		}
	}//end readLeaf()

	/**
	 * Why a member's text is missing: `unreadable` when reading failed,
	 * `unsupported` for a type without an extractor, null when there is text.
	 *
	 * @param string|null|false $text The member text, as safeMemberText() returns it.
	 *
	 * @return string|null The reason, or null.
	 */
	private function unreadReason(string|null|false $text): ?string {
		if ($text === false) {
			return 'unreadable';
		}

		if ($text === null) {
			return 'unsupported';
		}

		return null;
	}//end unreadReason()

	/**
	 * The text of a member's bytes, with a failing extractor logged.
	 *
	 * @param string|null $bytes    The member bytes, null when they could not be read.
	 * @param string      $mimeType Its detected MIME type.
	 *
	 * @return string|null|false The text, null for a type without an extractor, false when reading failed.
	 */
	private function safeMemberText(?string $bytes, string $mimeType): string|null|false {
		if ($bytes === null) {
			return false;
		}

		try {
			return $this->memberText(bytes: $bytes, mimeType: $mimeType);
		} catch (Throwable $failure) {
			$this->logger->warning(
				'[ArchiveTextExtractor] An archive member could not be read',
				['mimeType' => $mimeType, 'exception' => get_class($failure)]
			);
			return false;
		}
	}//end safeMemberText()

	/**
	 * The text of a member's bytes, read the way its type asks.
	 *
	 * @param string $bytes    The member bytes.
	 * @param string $mimeType Its detected MIME type.
	 *
	 * @return string|null The text, or null for a type without an extractor.
	 *
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
	 */
	public function memberText(string $bytes, string $mimeType): ?string {
		return $this->reader->memberText(bytes: $bytes, mimeType: $mimeType);
	}//end memberText()

	/**
	 * An extraction that could not open the archive at all.
	 *
	 * @param string $archiveType The archive MIME type.
	 * @param string $name        The archive name.
	 *
	 * @return ArchiveExtraction
	 */
	private function unreadable(string $archiveType, string $name): ArchiveExtraction {
		$extraction = new ArchiveExtraction(archiveType: $archiveType);
		$extraction->addUnread(path: $name, reason: 'unreadable');
		return $extraction;
	}//end unreadable()
}//end class
