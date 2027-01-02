<?php

/**
 * OdtSanitizer
 *
 * XML-level sanitiser for OpenDocument Text documents (.odt). Operates on the
 * ZIP container copy: removes annotations (comments), accepts tracked changes,
 * scrubs meta.xml fields to a sentinel, flattens hyperlinks, and removes
 * person-identity placeholders.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File\Sanitizer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/office-document-sanitization/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Sanitizer;

use DOMDocument;
use DOMElement;
use DOMXPath;
use OCA\OpenRegister\Exception\SanitizationException;
use OCA\OpenRegister\Files\Service\File\SanitizationRemovedContent;
use OCA\OpenRegister\Files\Service\File\SanitizationReport;
use OCA\OpenRegister\Files\Service\File\SanitizationRevisionCounts;
use OCA\OpenRegister\Files\Service\File\SanitizationStructureCounts;
use ZipArchive;

/**
 * Sanitises an .odt ZIP container in-place.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File\Sanitizer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/office-document-sanitization/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) DOM / ZipArchive collaborators are intrinsic to ZIP-and-XML surgery.
 */
class OdtSanitizer implements MetadataMaskingSanitizerInterface {

	/**
	 * The ODT MIME type this strategy supports.
	 *
	 * @var string
	 */
	private const MIME = 'application/vnd.oasis.opendocument.text';

	/**
	 * The shared package-part steps, built with this sanitiser's sentinel.
	 *
	 * @var OfficePartSurgery
	 */
	private readonly OfficePartSurgery $surgery;

	/**
	 * Constructor.
	 *
	 * @param string $sentinel The sentinel string applied to scrubbed metadata.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	public function __construct(
		private readonly string $sentinel = 'DocuDesk Anonymisation',
	) {
		$this->surgery = new OfficePartSurgery(sentinel: $sentinel);
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @param string $mimeType The file MIME type.
	 *
	 * @return bool True for the ODT MIME type.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	#[\Override]
	public function supports(string $mimeType): bool {
		return $mimeType === self::MIME;
	}//end supports()

	/**
	 * {@inheritDoc}
	 *
	 * @param string $sourcePath Path to the source .odt.
	 * @param string $destPath Path to write the sanitised .odt.
	 *
	 * @throws SanitizationException On encryption / corrupt-zip / internal failure.
	 *
	 * @return SanitizationReport Per-category counts.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	#[\Override]
	public function sanitize(string $sourcePath, string $destPath): SanitizationReport {
		return $this->sanitizeMasked(paths: new SanitizationPaths(sourcePath: $sourcePath, destPath: $destPath), mask: MetadataMask::none());
	}//end sanitize()

	/**
	 * {@inheritDoc}
	 *
	 * @param SanitizationPaths $paths Where the run reads the document and writes the sanitised copy.
	 * @param MetadataMask      $mask  The run's substitution map.
	 *
	 * @throws SanitizationException On encryption / corrupt-zip / internal failure.
	 *
	 * @return SanitizationReport Per-category counts.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
	 */
	#[\Override]
	public function sanitizeMasked(SanitizationPaths $paths, MetadataMask $mask): SanitizationReport {
		$zip = $this->openPackage(sourcePath: $paths->sourcePath, destPath: $paths->destPath);

		$counts = self::tables()['zeroCounts'];
		$this->sanitizeContent(zip: $zip, counts: $counts);
		$counts['metadataFieldsScrubbed'] += $this->scrubMetadata(zip: $zip, mask: $mask);

		$zip->close();

		return $this->report(counts: $counts, mask: $mask);
	}//end sanitizeMasked()

	/**
	 * The run's report from its counters.
	 *
	 * @param array<string, int> $counts The run's counters.
	 * @param MetadataMask       $mask   The run's substitution map.
	 *
	 * @return SanitizationReport
	 */
	private function report(array $counts, MetadataMask $mask): SanitizationReport {
		return new SanitizationReport(
			revisions: new SanitizationRevisionCounts(
				commentsRemoved: $counts['commentsRemoved'],
				trackedChangesAccepted: $counts['trackedChangesAccepted'],
				trackedChangesDropped: $counts['trackedChangesDropped'],
				revisionAttributesStripped: 0
			),
			structure: self::structureCounts(counts: $counts),
			sentinelApplied: $this->sentinel,
			removed: new SanitizationRemovedContent(unmaskableFields: $mask->reported())
		);
	}//end report()

	/**
	 * The structure counters of the report.
	 *
	 * @param array<string, int> $counts The run's counters.
	 *
	 * @return SanitizationStructureCounts
	 */
	private static function structureCounts(array $counts): SanitizationStructureCounts {
		return new SanitizationStructureCounts(
			hyperlinksFlattened: $counts['hyperlinksFlattened'],
			metadataFieldsScrubbed: $counts['metadataFieldsScrubbed'],
			customXmlPartsDropped: 0,
			fieldCodesStripped: $counts['fieldCodesStripped']
		);
	}//end structureCounts()

	/**
	 * Copy the source to the destination (when they differ) and open it.
	 *
	 * @param string $sourcePath Path to the source ODT.
	 * @param string $destPath Path the sanitized ODT is written to.
	 *
	 * @return ZipArchive The open destination archive.
	 *
	 * @throws SanitizationException When the copy fails or the package cannot be opened.
	 */
	private function openPackage(string $sourcePath, string $destPath): ZipArchive {
		$this->surgery->copyToDestination(sourcePath: $sourcePath, destPath: $destPath);

		$zip = self::openZip(path: $destPath);
		if ($zip->locateName('content.xml') === false) {
			$zip->close();
			throw new SanitizationException(
				reason: SanitizationException::REASON_ENCRYPTED,
				message: 'Document is encrypted or not a valid ODT package'
			);
		}

		return $zip;
	}//end openPackage()

	/**
	 * Open a ZIP archive.
	 *
	 * @param string $path The archive's path.
	 *
	 * @return ZipArchive The open archive.
	 *
	 * @throws SanitizationException When the archive cannot be opened.
	 */
	private static function openZip(string $path): ZipArchive {
		$zip = new ZipArchive();
		$code = $zip->open($path);
		if ($code !== true) {
			throw new SanitizationException(
				reason: SanitizationException::REASON_CORRUPT_ZIP,
				message: sprintf('Could not open ODT ZIP (code %d)', $code)
			);
		}

		return $zip;
	}//end openZip()


	/**
	 * Run the content.xml passes (one load / one save).
	 *
	 * @param ZipArchive $zip The open archive.
	 * @param array<string, int> $counts Mutable counter map.
	 *
	 * @return void
	 */
	private function sanitizeContent(ZipArchive $zip, array &$counts): void {
		$contentXml = $zip->getFromName('content.xml');
		if ($contentXml === false) {
			return;
		}

		$dom = $this->loadXml(xml: $contentXml);
		$xpath = $this->xpath(dom: $dom);

		$this->removeAnnotations(xpath: $xpath, counts: $counts);
		$this->acceptTrackedChanges(xpath: $xpath, counts: $counts);
		$this->flattenHyperlinks(xpath: $xpath, counts: $counts);
		$this->removeIdentityPlaceholders(xpath: $xpath, counts: $counts);

		$zip->addFromString('content.xml', $dom->saveXML());
	}//end sanitizeContent()

	/**
	 * Remove office:annotation comments.
	 *
	 * @param DOMXPath $xpath The content xpath context.
	 * @param array<string, int> $counts Mutable counter map.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function removeAnnotations(DOMXPath $xpath, array &$counts): void {
		foreach (iterator_to_array($xpath->query('//office:annotation')) as $node) {
			$node->parentNode?->removeChild($node);
			$counts['commentsRemoved']++;
		}

		foreach (iterator_to_array($xpath->query('//office:annotation-end')) as $node) {
			$node->parentNode?->removeChild($node);
		}
	}//end removeAnnotations()

	/**
	 * Accept tracked changes: keep inserted content, drop deletions, remove container.
	 *
	 * @param DOMXPath $xpath The content xpath context.
	 * @param array<string, int> $counts Mutable counter map.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function acceptTrackedChanges(DOMXPath $xpath, array &$counts): void {
		// Inline change-start/change-end markers wrap inserted content; remove
		// the markers but keep the content between them.
		$counts['trackedChangesAccepted'] += self::removeAll(xpath: $xpath, query: '//text:change-start');
		self::removeAll(xpath: $xpath, query: '//text:change-end');

		// Inline text:change markers reference deleted ranges; drop them.
		$counts['trackedChangesDropped'] += self::removeAll(xpath: $xpath, query: '//text:change');

		// Remove the metadata container itself.
		self::removeAll(xpath: $xpath, query: '//text:tracked-changes');
	}//end acceptTrackedChanges()

	/**
	 * Remove every node the query matches.
	 *
	 * @param DOMXPath $xpath The xpath context.
	 * @param string   $query The query.
	 *
	 * @return int The number of nodes removed.
	 */
	private static function removeAll(DOMXPath $xpath, string $query): int {
		$nodes = iterator_to_array($xpath->query($query));
		foreach ($nodes as $node) {
			$node->parentNode?->removeChild($node);
		}

		return count($nodes);
	}//end removeAll()

	/**
	 * Flatten text:a hyperlinks to their inner content.
	 *
	 * @param DOMXPath $xpath The content xpath context.
	 * @param array<string, int> $counts Mutable counter map.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function flattenHyperlinks(DOMXPath $xpath, array &$counts): void {
		foreach (iterator_to_array($xpath->query('//text:a')) as $link) {
			$this->surgery->unwrap(node: $link);
			$counts['hyperlinksFlattened']++;
		}
	}//end flattenHyperlinks()

	/**
	 * Remove inline person-identity placeholders.
	 *
	 * @param DOMXPath $xpath The content xpath context.
	 * @param array<string, int> $counts Mutable counter map.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function removeIdentityPlaceholders(DOMXPath $xpath, array &$counts): void {
		foreach (['//text:author-name', '//text:author-initials', '//text:initial-creator'] as $query) {
			foreach (iterator_to_array($xpath->query($query)) as $node) {
				$node->parentNode?->removeChild($node);
				$counts['fieldCodesStripped']++;
			}
		}
	}//end removeIdentityPlaceholders()

	/**
	 * Scrub meta.xml fields to the sentinel.
	 *
	 * @param ZipArchive   $zip  The open archive.
	 * @param MetadataMask $mask The run's substitution map.
	 *
	 * @return int The number of metadata fields scrubbed, masked or removed; 0 without a meta.xml.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function scrubMetadata(ZipArchive $zip, MetadataMask $mask): int {
		$metaXml = $zip->getFromName('meta.xml');
		if ($metaXml === false) {
			return 0;
		}

		$dom       = $this->loadXml(xml: $metaXml);
		$scrubbed  = $this->surgery->scrubElements(dom: $dom, fields: self::fields(group: 'identityFields'));
		$scrubbed += $this->surgery->maskElements(part: new FieldsInPart(dom: $dom, fields: self::fields(group: 'descriptiveFields')), mask: $mask);
		$scrubbed += $this->scrubUserDefinedFields(dom: $dom, mask: $mask);

		$zip->addFromString('meta.xml', $dom->saveXML());
		return $scrubbed;
	}//end scrubMetadata()


	/**
	 * Scrub string-typed (or untyped) meta:user-defined fields to the
	 * sentinel; a masking run masks them and removes, naming them, the
	 * fields of any other value type.
	 *
	 * @param DOMDocument  $dom  The meta DOM.
	 * @param MetadataMask $mask The run's substitution map.
	 *
	 * @return int The number of fields scrubbed.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function scrubUserDefinedFields(DOMDocument $dom, MetadataMask $mask): int {
		$userDefined = iterator_to_array($dom->getElementsByTagNameNS(self::tables()['namespaces']['meta'], 'user-defined'));
		$stringTyped = array_filter($userDefined, self::isTextField(...));

		$count = $this->surgery->maskNodes(nodes: $stringTyped, mask: $mask);
		if ($mask->isActive() === false) {
			return $count;
		}

		$others = array_filter($userDefined, static fn (DOMElement $node): bool => self::isTextField(node: $node) === false);
		return $count + self::removeUnmaskable(nodes: $others, mask: $mask);
	}//end scrubUserDefinedFields()

	/**
	 * Whether a user-defined field holds a string (or untyped) value.
	 *
	 * @param DOMElement $node The meta:user-defined element.
	 *
	 * @return bool
	 */
	private static function isTextField(DOMElement $node): bool {
		return in_array($node->getAttributeNS(self::tables()['namespaces']['meta'], 'value-type'), ['', 'string'], true);
	}//end isTextField()

	/**
	 * Remove user-defined fields a mask cannot rewrite, naming each one.
	 *
	 * @param array<DOMElement> $nodes The non-text meta:user-defined elements.
	 * @param MetadataMask      $mask  The run's substitution map.
	 *
	 * @return int The number of fields removed.
	 */
	private static function removeUnmaskable(array $nodes, MetadataMask $mask): int {
		foreach ($nodes as $node) {
			$mask->noteUnmaskable(
				field: $node->getAttributeNS(self::tables()['namespaces']['meta'], 'name'),
				reason: 'not a text value (' . $node->getAttributeNS(self::tables()['namespaces']['meta'], 'value-type') . ')'
			);
			$node->parentNode?->removeChild($node);
		}

		return count($nodes);
	}//end removeUnmaskable()


	/**
	 * Load XML into a namespace-aware DOMDocument (XXE-safe).
	 *
	 * @param string $xml The XML string.
	 *
	 * @throws SanitizationException When the part is not well-formed XML.
	 *
	 * @return DOMDocument The loaded document.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function loadXml(string $xml): DOMDocument {
		return $this->surgery->loadXml(xml: $xml, failureMessage: 'An ODT part was not well-formed XML');
	}//end loadXml()

	/**
	 * Build an xpath context with the ODF namespaces registered.
	 *
	 * @param DOMDocument $dom The document.
	 *
	 * @return DOMXPath The namespace-aware xpath context.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function xpath(DOMDocument $dom): DOMXPath {
		$xpath = new DOMXPath($dom);
		foreach (self::tables()['namespaces'] as $prefix => $uri) {
			$xpath->registerNamespace($prefix, $uri);
		}

		return $xpath;
	}//end xpath()

	/**
	 * The surgery tables, read once per process from odt-sanitizer-tables.json beside this class.
	 *
	 * `namespaces` maps the ODF prefixes the surgery passes use to their URIs; `zeroCounts` holds the
	 * report counters a run starts from; `identityFields` lists the meta.xml person-identity fields,
	 * scrubbed to the sentinel, and `descriptiveFields` the descriptive fields a masking run masks,
	 * each as a namespace prefix and a local name.
	 *
	 * @return array<string, array<mixed>> The tables, keyed `namespaces`, `zeroCounts`, `identityFields` and `descriptiveFields`.
	 */
	private static function tables(): array {
		static $tables = null;
		if ($tables === null) {
			$tables = json_decode((string) file_get_contents(__DIR__ . '/odt-sanitizer-tables.json'), true, 4, JSON_THROW_ON_ERROR);
		}

		return $tables;
	}//end tables()

	/**
	 * One meta.xml field group as namespace URI and local name pairs.
	 *
	 * @param string $group The group: `identityFields` or `descriptiveFields`.
	 *
	 * @return list<array{0: string, 1: string}> The fields.
	 */
	private static function fields(string $group): array {
		$namespaces = self::tables()['namespaces'];
		return array_map(static fn (array $field): array => [$namespaces[$field[0]], $field[1]], self::tables()[$group]);
	}//end fields()
}//end class
