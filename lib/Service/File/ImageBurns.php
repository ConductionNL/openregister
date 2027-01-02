<?php

/**
 * Burns decided regions into images and into the images inside documents.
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
 * @spec openspec/specs/image-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Kernel\Contracts\Files\ImageBurnerInterface;
use OCA\OpenRegister\Service\Anonymisation\PipelineSteps;
use OCP\Files\File;


/**
 * Burns decided regions into a standalone image, a PDF page image or an office file's media, and writes the `_anonymized` sibling.
 *
 * Split out of ImageRedactionService so that class stays under the coupling bound.
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 */
final class ImageBurns {

	/**
	 * Constructor.
	 *
	 * @param ImageRedactionTools $tools The image burner and the office media burner.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md
	 */
	public function __construct(
		private readonly ImageRedactionTools $tools,
	) {
	}//end __construct()

	/**
	 * Burn the regions into the pixels and write the `_anonymized` sibling.
	 *
	 * Nothing is written unless every region was burned. For a DOCX or ODT the
	 * region's `page` is the 1-based position of the image among the document's
	 * media parts, and only those parts are replaced. For a PDF it is the 1-based
	 * page, whose one image XObject is replaced by the burned raster.
	 *
	 * @param File              $file    The image.
	 * @param list<ImageRegion> $regions The decided regions.
	 *
	 * @return File The anonymised sibling.
	 *
	 * @throws ImageRegionNotBurnableException When a region cannot be burned; no output is left behind.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-decided-regions-are-burned-into-the-pixels-req-ais-003
	 */
	public function redactImage(File $file, array $regions): File {
		$mimeType = (string)$file->getMimeType();
		if ($this->burnsEmbeddedImages(mimeType: $mimeType) === true) {
			$burned = $this->burnEmbeddedImages(bytes: (string)$file->getContent(), mimeType: $mimeType, regions: $regions, fileName: $file->getName());
			return $this->writeSibling(file: $file, bytes: $burned);
		}

		self::assertBurnableImage(file: $file, mimeType: $mimeType);
		$burned = $this->tools->burner->burn(
			image: new TypedImage(bytes: (string)$file->getContent(), mimeType: $mimeType),
			regions: new FileRegions(regions: $regions, fileName: $file->getName())
		);

		return $this->writeSibling(file: $file, bytes: $burned);
	}//end redactImage()

	/**
	 * Refuse a file whose type is neither an image nor a document with embedded images.
	 *
	 * @param File   $file     The file.
	 * @param string $mimeType Its mime type.
	 *
	 * @return void
	 *
	 * @throws ImageRegionNotBurnableException When the type is not an image type.
	 *
	 * @spec exclude Private step of redactImage(); the type guard.
	 */
	private static function assertBurnableImage(File $file, string $mimeType): void {
		if (in_array($mimeType, PipelineSteps::IMAGE_TYPES, true) === false) {
			throw new ImageRegionNotBurnableException(
				fileName: $file->getName(),
				reason: sprintf('burning image content inside %s files is not supported yet.', $mimeType)
			);
		}
	}//end assertBurnableImage()

	/**
	 * Burn the regions into the media of an office file's bytes.
	 *
	 * The text path writes the `_anonymized` DOCX or ODT first; this burns the
	 * decided image regions into that output, so text and images come out of one
	 * call. Nothing is returned unless every region was burned.
	 *
	 * @param string            $bytes    The office file, after its text was replaced.
	 * @param string            $mimeType Its type (DOCX or ODT).
	 * @param list<ImageRegion> $regions  The decided regions; `page` is the image's position among the media parts.
	 * @param string            $fileName The source name, for the refusal.
	 *
	 * @throws ImageRegionNotBurnableException When a region cannot be burned.
	 *
	 * @return string The office file with the affected media replaced.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
	 */
	public function burnOfficeMedia(string $bytes, string $mimeType, array $regions, string $fileName): string {
		return $this->mediaBurner()->burn(bytes: $bytes, mimeType: $mimeType, regions: $regions, fileName: $fileName);
	}//end burnOfficeMedia()

	/**
	 * The media burner: the injected one, else the default over this service's image burner.
	 *
	 * @return OfficeMediaBurner
	 */
	private function mediaBurner(): OfficeMediaBurner {
		return ($this->tools->media ?? new OfficeMediaBurner(burner: $this->tools->burner));
	}//end mediaBurner()

	/**
	 * Whether a type is a document whose embedded images this seam burns: DOCX, ODT or PDF.
	 *
	 * @param string $mimeType The type.
	 *
	 * @return bool True when the images inside such a file are burned.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
	 */
	public function burnsEmbeddedImages(string $mimeType): bool {
		return $this->mediaBurner()->handles(mimeType: $mimeType) === true || $mimeType === ImageBurnerInterface::PDF_TYPE;
	}//end burnsEmbeddedImages()

	/**
	 * Burn the regions into the images inside a document's bytes.
	 *
	 * The text path writes the `_anonymized` document first; this burns the
	 * decided image regions into that output, so text and images come out of one
	 * call. A DOCX or ODT goes through its media parts, a PDF through the image
	 * XObject of each addressed page. Nothing is returned unless every region was burned.
	 *
	 * @param string            $bytes    The document, after its text was replaced.
	 * @param string            $mimeType Its type (DOCX, ODT or PDF).
	 * @param list<ImageRegion> $regions  The decided regions.
	 * @param string            $fileName The source name, for the refusal.
	 *
	 * @throws ImageRegionNotBurnableException When the type has no images this seam burns, or a region cannot be burned.
	 *
	 * @return string The document with the affected images replaced.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-every-redaction-path-reaches-the-seam-req-ais-004
	 */
	public function burnEmbeddedImages(string $bytes, string $mimeType, array $regions, string $fileName): string {
		if ($mimeType === ImageBurnerInterface::PDF_TYPE) {
			return $this->tools->burner->burnPdfPages(bytes: $bytes, regions: new FileRegions(regions: $regions, fileName: $fileName));
		}

		if ($this->mediaBurner()->handles(mimeType: $mimeType) === false) {
			throw new ImageRegionNotBurnableException(fileName: $fileName, reason: sprintf('%s files hold no images this seam burns.', $mimeType));
		}

		return $this->burnOfficeMedia(bytes: $bytes, mimeType: $mimeType, regions: $regions, fileName: $fileName);
	}//end burnEmbeddedImages()

	/**
	 * Write the `_anonymized` sibling, overwriting an earlier one.
	 *
	 * @param File   $file  The source file.
	 * @param string $bytes The redacted content.
	 *
	 * @return File The sibling.
	 */
	private function writeSibling(File $file, string $bytes): File {
		$burned = $bytes;

		$parent = $file->getParent();
		$name = $this->anonymizedName(name: $file->getName());
		if ($parent->nodeExists($name) === true) {
			$existing = $parent->get($name);
			if ($existing instanceof File) {
				$existing->putContent($burned);
				return $existing;
			}
		}

		return $parent->newFile($name, $burned);
	}//end writeSibling()

	/**
	 * `<name>_anonymized.<ext>`, the name the text path writes.
	 *
	 * @param string $name The file name.
	 *
	 * @return string The output name.
	 */
	private function anonymizedName(string $name): string {
		$extension = pathinfo($name, PATHINFO_EXTENSION);
		$out = pathinfo($name, PATHINFO_FILENAME) . '_anonymized';
		if ($extension !== '') {
			$out .= '.' . $extension;
		}

		return $out;
	}//end anonymizedName()
}//end class
