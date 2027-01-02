<?php

/**
 * Burns regions into the images inside a DOCX or ODT file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Kernel\Contracts\Files\ImageBurnerInterface;
use ZipArchive;

/**
 * Replaces the affected media parts of an office file with burned rasters.
 *
 * The images of a DOCX live under `word/media/`, those of an ODT under
 * `Pictures/`. A region's `page` is the 1-based position of the image among
 * those media parts in archive order, so a detector or an OCR provider that
 * walked the same parts addresses the same image. Each affected part is
 * re-encoded in its own format under its own name, so the document's
 * references to it stay valid; every other part is copied unchanged.
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
 */
class OfficeMediaBurner {

	/**
	 * The media folder of each office type.
	 */
	public const MEDIA_FOLDERS = [
		'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'word/media/',
		'application/vnd.oasis.opendocument.text' => 'Pictures/',
	];

	/**
	 * The image type of each media extension the burner can re-encode.
	 */
	private const EXTENSIONS = [
		'png' => 'image/png',
		'jpg' => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'webp' => 'image/webp',
		'tif' => 'image/tiff',
		'tiff' => 'image/tiff',
	];

	/**
	 * Constructor.
	 *
	 * @param ImageBurnerInterface $burner The burner of one raster.
	 */
	public function __construct(
		private readonly ImageBurnerInterface $burner,
	) {
	}//end __construct()

	/**
	 * Whether a type is an office file whose media this burner handles.
	 *
	 * @param string $mimeType The type.
	 *
	 * @return bool True for DOCX and ODT.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function handles(string $mimeType): bool {
		return isset(self::MEDIA_FOLDERS[$mimeType]);
	}//end handles()

	/**
	 * The media parts of an office file, in archive order.
	 *
	 * @param OfficeDocument $document The office file and its type.
	 * @param string         $fileName Its name, for the refusal.
	 *
	 * @throws ImageRegionNotBurnableException When the file is not a readable archive.
	 *
	 * @return list<string> The part names; position n-1 is page n.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function mediaParts(OfficeDocument $document, string $fileName): array {
		$zip = $this->open(bytes: $document->bytes, fileName: $fileName);
		try {
			return $this->partsOf(zip: $zip['archive'], folder: (self::MEDIA_FOLDERS[$document->mimeType] ?? ''));
		} finally {
			$zip['archive']->close();
			unlink($zip['path']);
		}
	}//end mediaParts()

	/**
	 * Burn the regions into the media parts they address.
	 *
	 * @param string            $bytes    The office file.
	 * @param string            $mimeType Its type (DOCX or ODT).
	 * @param list<ImageRegion> $regions  The decided regions; `page` names the media part.
	 * @param string            $fileName Its name, for the refusal.
	 *
	 * @throws ImageRegionNotBurnableException When a region addresses no image, or an image that cannot be burned.
	 *
	 * @return string The office file with the affected media replaced.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function burn(string $bytes, string $mimeType, array $regions, string $fileName): string {
		$folder = $this->mediaFolderOf(mimeType: $mimeType, fileName: $fileName);
		$zip = $this->open(bytes: $bytes, fileName: $fileName);
		try {
			$parts = $this->partsOf(zip: $zip['archive'], folder: $folder);
			$byPart = $this->regionsByPart(regions: $regions, media: ['parts' => $parts, 'fileName' => $fileName]);
			$this->burnParts(archive: $zip['archive'], burn: ['byPart' => $byPart, 'fileName' => $fileName]);

			$zip['archive']->close();
			return (string)file_get_contents($zip['path']);
		} finally {
			$this->removeTemporary(path: $zip['path']);
		}
	}//end burn()

	/**
	 * The media folder of an office type.
	 *
	 * @param string $mimeType The type.
	 * @param string $fileName The file name, for the refusal.
	 *
	 * @throws ImageRegionNotBurnableException When the type has no media folder this burner knows.
	 *
	 * @return string The folder, with a trailing slash.
	 */
	private function mediaFolderOf(string $mimeType, string $fileName): string {
		$folder = (self::MEDIA_FOLDERS[$mimeType] ?? null);
		if ($folder === null) {
			throw new ImageRegionNotBurnableException(fileName: $fileName, reason: sprintf('%s files have no media folder this burner knows.', $mimeType));
		}

		return $folder;
	}//end mediaFolderOf()

	/**
	 * Delete a temporary file if it is still there.
	 *
	 * @param string $path The temporary file.
	 *
	 * @return void
	 */
	private function removeTemporary(string $path): void {
		if (is_file($path) === true) {
			unlink($path);
		}
	}//end removeTemporary()

	/**
	 * Burn each media part's regions into it and write the result back into the archive.
	 *
	 * @param ZipArchive                                                      $archive The open archive.
	 * @param array{byPart: array<string, list<ImageRegion>>, fileName: string} $burn    The regions per media part, and the file name for the refusal.
	 *
	 * @throws ImageRegionNotBurnableException When a part is in a format that cannot be burned.
	 *
	 * @return void
	 */
	private function burnParts(ZipArchive $archive, array $burn): void {
		$fileName = $burn['fileName'];
		foreach ($burn['byPart'] as $part => $partRegions) {
			$image  = new TypedImage(
				bytes: (string)$archive->getFromName($part),
				mimeType: $this->imageTypeOf(part: ['name' => $part, 'region' => $partRegions[0]], fileName: $fileName)
			);
			$burned = $this->burner->burn(image: $image, regions: new FileRegions(regions: $partRegions, fileName: $fileName));
			$archive->addFromString($part, $burned);
		}
	}//end burnParts()

	/**
	 * The image type of a media part, from its extension.
	 *
	 * @param array{name: string, region: ImageRegion} $part     The media part name, and the first region on it for the refusal.
	 * @param string                                   $fileName The file name, for the refusal.
	 *
	 * @throws ImageRegionNotBurnableException When the extension is not a burnable image type.
	 *
	 * @return string The MIME type.
	 */
	private function imageTypeOf(array $part, string $fileName): string {
		$type = (self::EXTENSIONS[strtolower(pathinfo($part['name'], PATHINFO_EXTENSION))] ?? null);
		if ($type === null) {
			throw new ImageRegionNotBurnableException(
				fileName: $fileName,
				reason: sprintf('the image %s is in a format that cannot be burned.', $part['name']),
				region: $part['region']
			);
		}

		return $type;
	}//end imageTypeOf()

	/**
	 * Group the regions by the media part they address, as standalone regions.
	 *
	 * @param list<ImageRegion>                           $regions The regions.
	 * @param array{parts: list<string>, fileName: string} $media   The media parts in archive order, and the file name for the refusal.
	 *
	 * @throws ImageRegionNotBurnableException When a region addresses no image.
	 *
	 * @return array<string, list<ImageRegion>> The regions per part, each with page null.
	 */
	private function regionsByPart(array $regions, array $media): array {
		['parts' => $parts, 'fileName' => $fileName] = $media;

		$byPart = [];
		foreach ($regions as $region) {
			$part = self::partOf(region: $region, parts: $parts, fileName: $fileName);
			$byPart[$part][] = $this->standalone(region: $region);
		}

		return $byPart;
	}//end regionsByPart()

	/**
	 * The media part a region's `page` addresses (1-based).
	 *
	 * @param ImageRegion $region   The region.
	 * @param array       $parts    The media part names, in document order.
	 * @param string      $fileName The document's file name, for the refusal.
	 *
	 * @return string The part name.
	 *
	 * @throws ImageRegionNotBurnableException When the region addresses no image of the document.
	 *
	 * @spec exclude Private step of regionsByPart(); the lookup and its refusal.
	 */
	private static function partOf(ImageRegion $region, array $parts, string $fileName): string {
		$part = ($parts[(($region->page ?? 0) - 1)] ?? null);
		if ($part === null) {
			throw new ImageRegionNotBurnableException(
				fileName: $fileName,
				reason: sprintf('the document has %d images, so the region addresses none of them.', count($parts)),
				region: $region
			);
		}

		return $part;
	}//end partOf()

	/**
	 * The region without its page, as the image burner takes it.
	 *
	 * @param ImageRegion $region The region.
	 *
	 * @return ImageRegion The same region with page null.
	 */
	private function standalone(ImageRegion $region): ImageRegion {
		return new ImageRegion(
			page: null,
			box: $region->box,
			entityType: $region->entityType,
			finding: new RegionFinding(confidence: $region->confidence, source: $region->source, relationId: $region->relationId)
		);
	}//end standalone()

	/**
	 * The files directly or deeper under a folder of the archive, in archive order.
	 *
	 * @param ZipArchive $zip    The archive.
	 * @param string     $folder The folder, with a trailing slash.
	 *
	 * @return list<string> The part names.
	 */
	private function partsOf(ZipArchive $zip, string $folder): array {
		$parts = [];
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = (string)$zip->getNameIndex($i);
			if (str_starts_with($name, $folder) === true && str_ends_with($name, '/') === false) {
				$parts[] = $name;
			}
		}

		return $parts;
	}//end partsOf()

	/**
	 * Open the bytes as an archive in a temporary file.
	 *
	 * @param string $bytes    The office file.
	 * @param string $fileName Its name, for the refusal.
	 *
	 * @throws ImageRegionNotBurnableException When the bytes are not a readable archive.
	 *
	 * @return array{archive: ZipArchive, path: string} The open archive and its temporary path.
	 */
	private function open(string $bytes, string $fileName): array {
		$path = (string)tempnam(sys_get_temp_dir(), 'or-media-');
		file_put_contents($path, $bytes);
		$zip = new ZipArchive();
		if ($bytes === '' || $zip->open($path) !== true) {
			unlink($path);
			throw new ImageRegionNotBurnableException(fileName: $fileName, reason: 'the document is corrupt or not a readable archive.');
		}

		return ['archive' => $zip, 'path' => $path];
	}//end open()
}//end class
