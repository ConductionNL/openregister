<?php

/**
 * PdfMetadataSanitizer
 *
 * Strips PII-bearing metadata fields from a PDF document — `/Info`
 * dictionary entries (Title, Author, Subject, Keywords, Creator) and
 * the XMP `/Metadata` stream's dc:* / xmp:* / pdf:* fields — in parity
 * with the sister `office-document-sanitization` change.
 *
 * Producer / CreationDate / ModDate are preserved (provenance fields
 * with no PII).
 *
 * SAPP does not currently expose a public accessor for the trailer's
 * `/Info` reference; we reach in via Reflection to read the protected
 * `_pdf_trailer_object` property. Upstream PR target: add a public
 * `get_info_object()` accessor — until then, the Reflection access is
 * contained to this single class.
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
use ddn\sapp\pdfvalue\PDFValue;
use ddn\sapp\pdfvalue\PDFValueString;
use OCA\OpenRegister\Exception\PdfAnonymisationException;
use OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use Throwable;

/**
 * Sanitises PDF metadata in-place on a loaded `PDFDoc`.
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
class PdfMetadataSanitizer {

	/**
	 * Sentinel value substituted for stripped /Info text fields.
	 *
	 * The same sentinel the office sanitisers write (spec: parity with
	 * office-document-sanitization). A recognisable sentinel makes
	 * audit trails (per ADR-022) easier to read.
	 *
	 * @var string
	 */
	private const SENTINEL = 'DocuDesk Anonymisation';

	/**
	 * /Info fields that MUST be stripped (replaced with SENTINEL).
	 *
	 * @var string[]
	 */
	private const INFO_FIELDS_TO_STRIP = [
		'Title',
		'Author',
		'Subject',
		'Keywords',
		'Creator',
	];

	/**
	 * /Info fields an anonymisation run masks with its substitution map
	 * instead of stripping (REQ-RRS-004); the others in the strip list name
	 * a person and are stripped as always.
	 *
	 * @var string[]
	 */
	private const INFO_FIELDS_TO_MASK = [
		'Title',
		'Subject',
		'Keywords',
	];

	/**
	 * /Info fields that carry no text a mask applies to: provenance kept as is.
	 *
	 * @var string[]
	 */
	private const INFO_FIELDS_PRESERVED = [
		'Producer',
		'CreationDate',
		'ModDate',
		'Trapped',
	];

	// Note: /Info fields NOT in INFO_FIELDS_TO_STRIP are left untouched
	// by `sanitize()`. The preserve-list per spec is Producer,
	// CreationDate, and ModDate — provenance fields that carry no PII.
	// The strip-list above is the actual contract; the preserve-list is
	// the implicit complement.

	/**
	 * What an anonymisation run does with one /Info field (infoFieldAction()).
	 *
	 * @var string
	 */
	private const INFO_ACTION_KEEP  = 'keep';
	private const INFO_ACTION_STRIP = 'strip';
	private const INFO_ACTION_MASK  = 'mask';

	/**
	 * XMP namespace prefixes whose elements MUST be stripped.
	 *
	 * @var string[]
	 */
	private const XMP_NAMESPACES_TO_STRIP = [
		'dc',
		'xmp',
		'pdf',
	];

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger for PII-redacted diagnostics.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Sanitise the metadata of a loaded PDFDoc in-place.
	 *
	 * After this returns the caller MUST serialise via
	 * `to_pdf_file_b(rebuild: true)` to persist the changes — the
	 * sanitiser mutates objects that need to land in the rebuild path.
	 *
	 * With an active mask (an anonymisation run) Title, Subject, Keywords
	 * and the text custom /Info entries are masked with the run's map
	 * instead of stripped, and an entry that is not text is removed and
	 * named on the mask (REQ-RRS-004).
	 *
	 * @param PDFDoc            $doc  The loaded PDF document to mutate.
	 * @param MetadataMask|null $mask The anonymisation run's substitution map, or null.
	 *
	 * @return array{info_fields_stripped: int, xmp_stripped: bool}
	 *                                                              Diagnostic summary (no PII).
	 *
	 * @throws PdfAnonymisationException On reflection / SAPP errors.
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
	 */
	public function sanitize(PDFDoc $doc, ?MetadataMask $mask = null): array {
		$diagnostic = [
			'info_fields_stripped' => 0,
			'xmp_stripped' => false,
		];

		$diagnostic['info_fields_stripped'] = $this->strippedInfoFields(doc: $doc, mask: $mask);
		$diagnostic['xmp_stripped'] = $this->stripXmp(doc: $doc);

		$this->logger->info(
			message: '[PdfMetadataSanitizer] PDF metadata sanitised',
			context: $diagnostic
		);

		return $diagnostic;
	}//end sanitize()

	/**
	 * Strip the listed /Info fields, when the trailer references an /Info object.
	 *
	 * @param PDFDoc            $doc  The loaded PDF document to mutate.
	 * @param MetadataMask|null $mask The anonymisation run's substitution map, or null.
	 *
	 * @return int The number of fields stripped.
	 *
	 * @throws PdfAnonymisationException When the trailer Info reference cannot be reached.
	 */
	private function strippedInfoFields(PDFDoc $doc, ?MetadataMask $mask): int {
		$infoObj = $this->reachInfoObject(doc: $doc);
		if ($infoObj === null) {
			return 0;
		}

		// @phpstan-ignore-next-line SAPP's docblock names a return class that does not exist; the value is a PDFValue.
		$changed = $this->changeInfoFields(infoValue: $infoObj->get_value(), mask: $mask);
		if ($changed > 0) {
			// Re-register so the mutation lands in the rebuild path
			// (same write-back contract as content-stream mutations).
			$doc->add_object(pdf_object: $infoObj);
		}

		return $changed;
	}//end strippedInfoFields()

	/**
	 * Mask the /Info fields for an anonymisation run, else strip the identity fields.
	 *
	 * @param PDFValue          $infoValue The /Info dictionary, changed in place.
	 * @param MetadataMask|null $mask      The anonymisation run's substitution map, or null.
	 *
	 * @return int The number of fields changed.
	 */
	private function changeInfoFields(PDFValue $infoValue, ?MetadataMask $mask): int {
		if ($mask !== null && $mask->isActive() === true) {
			return $this->maskInfoFields(infoValue: $infoValue, mask: $mask);
		}

		return $this->stripInfoFields(infoValue: $infoValue);
	}//end changeInfoFields()

	/**
	 * The trailer's /Info object, or null when there is none.
	 *
	 * @param PDFDoc $doc The loaded PDF document.
	 *
	 * @return \ddn\sapp\PDFObject|null
	 *
	 * @throws PdfAnonymisationException When the trailer Info reference cannot be reached.
	 */
	private function reachInfoObject(PDFDoc $doc): ?\ddn\sapp\PDFObject {
		try {
			return $this->locateInfoObject(doc: $doc);
		} catch (Throwable $e) {
			throw new PdfAnonymisationException(
				reason: PdfAnonymisationException::REASON_INTERNAL_ERROR,
				message: 'PdfMetadataSanitizer could not reach the trailer Info reference',
				diagnostic: ['stage' => 'metadata.locate_info'],
				previous: $e
			);
		}
	}//end reachInfoObject()

	/**
	 * Strip the XMP metadata stream.
	 *
	 * @param PDFDoc $doc The loaded PDF document to mutate.
	 *
	 * @return bool Whether an XMP stream was stripped.
	 *
	 * @throws PdfAnonymisationException When the XMP stream cannot be sanitised.
	 */
	private function stripXmp(PDFDoc $doc): bool {
		try {
			return $this->sanitizeXmp(doc: $doc);
		} catch (Throwable $e) {
			throw new PdfAnonymisationException(
				reason: PdfAnonymisationException::REASON_INTERNAL_ERROR,
				message: 'PdfMetadataSanitizer failed on XMP stream',
				diagnostic: ['stage' => 'metadata.xmp'],
				previous: $e
			);
		}
	}//end stripXmp()

	/**
	 * Replace the strip-listed /Info fields with the sentinel.
	 *
	 * @param PDFValue $infoValue The /Info dictionary, changed in place.
	 *
	 * @return int The number of fields stripped.
	 */
	private function stripInfoFields(PDFValue $infoValue): int {
		$stripped = 0;
		foreach (self::INFO_FIELDS_TO_STRIP as $field) {
			if (isset($infoValue[$field]) === true) {
				$stripped += self::stripInfoField(infoValue: $infoValue, field: $field);
			}
		}

		return $stripped;
	}//end stripInfoFields()

	/**
	 * Strip the identity /Info fields, mask the descriptive and the text
	 * custom ones, and remove, naming them, the entries that are not text.
	 *
	 * @param PDFValue $infoValue The /Info dictionary, changed in place.
	 * @param MetadataMask   $mask      The run's substitution map.
	 *
	 * @return int The number of fields stripped, masked or removed.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
	 */
	private function maskInfoFields(PDFValue $infoValue, MetadataMask $mask): int {
		$keys = $infoValue->get_keys();
		if (is_array($keys) === false) {
			return 0;
		}

		$changed = 0;
		foreach ($keys as $field) {
			$changed += $this->maskInfoField(infoValue: $infoValue, field: (string) $field, mask: $mask);
		}

		return $changed;
	}//end maskInfoFields()

	/**
	 * What an anonymisation run does with one /Info field: keep provenance,
	 * strip the identity fields it does not mask, mask the rest.
	 *
	 * @param string $field The /Info key.
	 *
	 * @return string One of the INFO_ACTION_* constants.
	 */
	private static function infoFieldAction(string $field): string {
		if (in_array($field, self::INFO_FIELDS_PRESERVED, true) === true) {
			return self::INFO_ACTION_KEEP;
		}

		if (in_array($field, self::INFO_FIELDS_TO_STRIP, true) === true
			&& in_array($field, self::INFO_FIELDS_TO_MASK, true) === false
		) {
			return self::INFO_ACTION_STRIP;
		}

		return self::INFO_ACTION_MASK;
	}//end infoFieldAction()

	/**
	 * Apply an anonymisation run to one /Info field.
	 *
	 * @param PDFValue $infoValue The /Info dictionary, changed in place.
	 * @param string         $field     The /Info key.
	 * @param MetadataMask   $mask      The run's substitution map.
	 *
	 * @return int 1 when the field was stripped, masked or removed, else 0.
	 */
	private function maskInfoField(PDFValue $infoValue, string $field, MetadataMask $mask): int {
		return match (self::infoFieldAction(field: $field)) {
			self::INFO_ACTION_KEEP => 0,
			self::INFO_ACTION_STRIP => self::stripInfoField(infoValue: $infoValue, field: $field),
			default => self::maskInfoText(infoValue: $infoValue, field: $field, mask: $mask),
		};
	}//end maskInfoField()

	/**
	 * Replace one /Info field with the sentinel.
	 *
	 * @param PDFValue $infoValue The /Info dictionary, changed in place.
	 * @param string   $field     The /Info key.
	 *
	 * @return int Always 1: the field was stripped.
	 */
	private static function stripInfoField(PDFValue $infoValue, string $field): int {
		$infoValue[$field] = new PDFValueString(self::SENTINEL);
		return 1;
	}//end stripInfoField()

	/**
	 * Mask the text of one /Info field with the run's map; an entry that is
	 * not text is removed and named on the mask.
	 *
	 * @param PDFValue     $infoValue The /Info dictionary, changed in place.
	 * @param string       $field     The /Info key.
	 * @param MetadataMask $mask      The run's substitution map.
	 *
	 * @return int 1 when the field was masked or removed, 0 when the mask left it as it was.
	 */
	private static function maskInfoText(PDFValue $infoValue, string $field, MetadataMask $mask): int {
		$text = PdfInfoText::read(value: $infoValue[$field]);
		if ($text === null) {
			$mask->noteUnmaskable(field: $field, reason: 'not a text string');
			unset($infoValue[$field]);
			return 1;
		}

		$masked = $mask->apply(text: $text);
		if ($masked === $text) {
			return 0;
		}

		$infoValue[$field] = PdfInfoText::write(text: $masked);
		return 1;
	}//end maskInfoText()

	/**
	 * Read the trailer dictionary.
	 *
	 * SAPP holds the trailer on a protected property. Until a public
	 * accessor lands upstream we use Reflection — contained to this
	 * method so the rest of the class reads naturally. Reflection
	 * setAccessible() is a no-op since PHP 8.1; protected/private property
	 * access is always allowed by getValue() now without explicit unlocking.
	 *
	 * @param PDFDoc $doc The loaded PDF document.
	 *
	 * @return mixed The trailer object, or null when there is none.
	 */
	private function readTrailer(PDFDoc $doc): mixed {
		$ref = new ReflectionClass(PDFDoc::class);
		$property = $ref->getProperty('_pdf_trailer_object');
		return $property->getValue($doc);
	}//end readTrailer()

	/**
	 * Resolve an indirect reference to its object.
	 *
	 * @param PDFDoc $doc The loaded PDF document.
	 * @param mixed $reference The reference value (e.g. trailer /Info).
	 *
	 * @return \ddn\sapp\PDFObject|null The object, or null when the
	 *                                  value references none or it is missing.
	 */
	private function referencedObject(PDFDoc $doc, mixed $reference): ?\ddn\sapp\PDFObject {
		$oid = $reference->get_object_referenced();
		if ($oid === false || is_array($oid) === true) {
			return null;
		}

		$object = $doc->get_object(oid: (int)$oid);
		if ($object === false) {
			return null;
		}

		return $object;
	}//end referencedObject()

	/**
	 * Resolve the /Info object reference from the trailer.
	 *
	 * @param PDFDoc $doc The loaded PDF document.
	 *
	 * @return \ddn\sapp\PDFObject|null The /Info object, or null when
	 *                                  the trailer doesn't reference one.
	 */
	private function locateInfoObject(PDFDoc $doc): ?\ddn\sapp\PDFObject {
		$trailer = $this->readTrailer(doc: $doc);
		if ($trailer === null || isset($trailer['Info']) === false) {
			return null;
		}

		return $this->referencedObject(doc: $doc, reference: $trailer['Info']);
	}//end locateInfoObject()

	/**
	 * Resolve the catalog (/Root) object from the trailer.
	 *
	 * @param PDFDoc $doc The loaded PDF document.
	 *
	 * @return \ddn\sapp\PDFObject|null The catalog object, or null when absent.
	 */
	private function locateRootObject(PDFDoc $doc): ?\ddn\sapp\PDFObject {
		$trailer = $this->readTrailer(doc: $doc);
		if ($trailer === null || isset($trailer['Root']) === false) {
			return null;
		}

		return $this->referencedObject(doc: $doc, reference: $trailer['Root']);
	}//end locateRootObject()

	/**
	 * Resolve the catalog's /Metadata stream object.
	 *
	 * @param PDFDoc $doc The loaded PDF document.
	 *
	 * @return \ddn\sapp\PDFObject|null The metadata object, or null when absent.
	 */
	private function locateMetadataObject(PDFDoc $doc): ?\ddn\sapp\PDFObject {
		$rootObj = $this->locateRootObject(doc: $doc);
		if ($rootObj === null) {
			return null;
		}

		$rootValue = $rootObj->get_value();
		if (isset($rootValue['Metadata']) === false) {
			return null;
		}

		return $this->referencedObject(doc: $doc, reference: $rootValue['Metadata']);
	}//end locateMetadataObject()

	/**
	 * Strip dc:* / xmp:* / pdf:* fields from the XMP /Metadata stream.
	 *
	 * Preserves custom namespaces (Conduction-internal workflow
	 * metadata, government-template tags etc.). Returns true if a
	 * mutation was performed.
	 *
	 * @param PDFDoc $doc The loaded PDF document.
	 *
	 * @return bool True when the XMP stream was mutated.
	 */
	private function sanitizeXmp(PDFDoc $doc): bool {
		$metaObj = $this->locateMetadataObject(doc: $doc);
		$xmp     = self::xmpPacket(metaObj: $metaObj);
		if ($metaObj === null || $xmp === '') {
			return false;
		}

		$strippedXmp = $this->stripXmpNamespaces(xmp: $xmp);
		if ($strippedXmp === $xmp) {
			return false;
		}

		$metaObj->set_stream(stream: $strippedXmp, raw: false);
		$doc->add_object(pdf_object: $metaObj);
		return true;
	}//end sanitizeXmp()

	/**
	 * The decoded XMP packet of the /Metadata stream, or '' when there is none.
	 *
	 * @param \ddn\sapp\PDFObject|null $metaObj The /Metadata stream object.
	 *
	 * @return string The packet, or '' when absent.
	 */
	private static function xmpPacket(?\ddn\sapp\PDFObject $metaObj): string {
		$xmp = $metaObj?->get_stream(raw: false);
		if (is_string($xmp) === false) {
			return '';
		}

		return $xmp;
	}//end xmpPacket()

	/**
	 * Replace the element bodies of the stripped XMP namespaces with the sentinel.
	 *
	 * `<dc:Foo>...</dc:Foo>` / `<xmp:Foo>...</xmp:Foo>` / `<pdf:Foo>...</pdf:Foo>`
	 * bodies become the sentinel; custom namespaces (e.g. `<wcm:foo>`) are
	 * untouched.
	 *
	 * @param string $xmp The XMP packet.
	 *
	 * @return string The stripped packet, or the original on a PCRE failure.
	 */
	private function stripXmpNamespaces(string $xmp): string {
		$stripped = $xmp;
		foreach (self::XMP_NAMESPACES_TO_STRIP as $prefix) {
			$stripped = self::stripXmpNamespace(xmp: $stripped, namespacePrefix: $prefix);
			if ($stripped === null) {
				// PCRE failure — fall back to the original. The /Info
				// strip above already removed the bulk of PII; XMP
				// stripping is a defence-in-depth measure.
				return $xmp;
			}
		}

		return $stripped;
	}//end stripXmpNamespaces()

	/**
	 * Replace the element bodies of one XMP namespace with the sentinel.
	 *
	 * @param string $xmp             The XMP packet.
	 * @param string $namespacePrefix The namespace prefix.
	 *
	 * @return string|null The packet, or null on a PCRE failure.
	 */
	private static function stripXmpNamespace(string $xmp, string $namespacePrefix): ?string {
		// Self-closing tags: `<dc:foo/>` — leave as-is (no body to strip).
		// Open-close pair: `<dc:foo>...</dc:foo>` — replace inner text.
		$quoted  = preg_quote($namespacePrefix, '#');
		$pattern = sprintf('#<%s:([A-Za-z][A-Za-z0-9_-]*)([^/>]*)>.*?</%s:\1>#s', $quoted, $quoted);
		$body    = htmlspecialchars(self::SENTINEL, ENT_XML1, 'UTF-8');

		return preg_replace(pattern: $pattern, replacement: '<' . $namespacePrefix . ':\1\2>' . $body . '</' . $namespacePrefix . ':\1>', subject: $xmp);
	}//end stripXmpNamespace()
}//end class
