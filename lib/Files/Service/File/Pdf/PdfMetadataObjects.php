<?php

/**
 * PdfMetadataObjects
 *
 * The metadata objects of a loaded PDF: the trailer's /Info object and
 * the catalog's XMP /Metadata stream.
 *
 * SAPP does not expose a public accessor for the trailer; the protected
 * `_pdf_trailer_object` property is read via Reflection, contained to
 * this class.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File\Pdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Pdf;

use ddn\sapp\PDFDoc;
use ddn\sapp\PDFObject;
use ReflectionClass;

/**
 * Reaches the /Info object and the XMP stream of one loaded PDF, and strips the XMP stream.
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */
final class PdfMetadataObjects {

	/**
	 * Constructor.
	 *
	 * @param PDFDoc $doc The loaded PDF document.
	 */
	public function __construct(
		private readonly PDFDoc $doc,
	) {
	}//end __construct()

	/**
	 * Resolve the /Info object reference from the trailer.
	 *
	 * @return PDFObject|null The /Info object, or null when the trailer doesn't reference one.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function info(): ?PDFObject {
		return $this->trailerObject(key: 'Info');
	}//end info()

	/**
	 * Strip dc:* / xmp:* / pdf:* fields from the XMP /Metadata stream.
	 *
	 * Preserves custom namespaces. The stripped stream is re-registered
	 * on the document so it lands in the rebuild path.
	 *
	 * @param string $sentinel The value stripped fields are replaced with.
	 *
	 * @return bool True when the XMP stream was mutated.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function stripXmp(string $sentinel): bool {
		$metaObj = $this->metadata();
		$xmp     = self::xmpPacket(metaObj: $metaObj);
		if ($metaObj === null || $xmp === '') {
			return false;
		}

		$strippedXmp = (new XmpNamespaceStripper(sentinel: $sentinel))->strip(xmp: $xmp);
		if ($strippedXmp === $xmp) {
			return false;
		}

		$metaObj->set_stream(stream: $strippedXmp, raw: false);
		$this->doc->add_object(pdf_object: $metaObj);
		return true;
	}//end stripXmp()

	/**
	 * Resolve the catalog's /Metadata stream object.
	 *
	 * @return PDFObject|null The metadata object, or null when absent.
	 */
	private function metadata(): ?PDFObject {
		$rootObj = $this->trailerObject(key: 'Root');
		if ($rootObj === null) {
			return null;
		}

		$rootValue = $rootObj->get_value();
		if (isset($rootValue['Metadata']) === false) {
			return null;
		}

		return $this->referencedObject(reference: $rootValue['Metadata']);
	}//end metadata()

	/**
	 * The object a trailer entry references, or null when there is none.
	 *
	 * @param string $key The trailer entry, such as Info or Root.
	 *
	 * @return PDFObject|null The object, or null when absent.
	 */
	private function trailerObject(string $key): ?PDFObject {
		$trailer = $this->readTrailer();
		if ($trailer === null || isset($trailer[$key]) === false) {
			return null;
		}

		return $this->referencedObject(reference: $trailer[$key]);
	}//end trailerObject()

	/**
	 * Read the trailer dictionary.
	 *
	 * SAPP holds the trailer on a protected property. Until a public
	 * accessor lands upstream we use Reflection, contained to this method.
	 *
	 * @return mixed The trailer object, or null when there is none.
	 */
	private function readTrailer(): mixed {
		$ref      = new ReflectionClass(PDFDoc::class);
		$property = $ref->getProperty('_pdf_trailer_object');
		return $property->getValue($this->doc);
	}//end readTrailer()

	/**
	 * Resolve an indirect reference to its object.
	 *
	 * @param mixed $reference The reference value (e.g. trailer /Info).
	 *
	 * @return PDFObject|null The object, or null when the value references none or it is missing.
	 */
	private function referencedObject(mixed $reference): ?PDFObject {
		$oid = $reference->get_object_referenced();
		if ($oid === false || is_array($oid) === true) {
			return null;
		}

		$object = $this->doc->get_object(oid: (int) $oid);
		if ($object === false) {
			return null;
		}

		return $object;
	}//end referencedObject()

	/**
	 * The decoded XMP packet of the /Metadata stream, or '' when there is none.
	 *
	 * @param PDFObject|null $metaObj The /Metadata stream object.
	 *
	 * @return string The packet, or '' when absent.
	 */
	private static function xmpPacket(?PDFObject $metaObj): string {
		$xmp = $metaObj?->get_stream(raw: false);
		if (is_string($xmp) === false) {
			return '';
		}

		return $xmp;
	}//end xmpPacket()
}//end class
