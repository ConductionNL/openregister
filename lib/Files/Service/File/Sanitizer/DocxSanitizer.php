<?php

/**
 * DocxSanitizer
 *
 * XML-level sanitiser for OOXML Word documents (.docx). Operates on a ZIP
 * container copy: strips comments, accepts tracked changes (insert) / drops
 * deletions, strips revision attributes, removes custom XML parts, scrubs
 * document metadata to a sentinel, strips person-identity field codes, and
 * flattens hyperlinks (dropping URL + relationship).
 *
 * Each surgical pass also reconciles `[Content_Types].xml` Override entries and
 * `_rels/*.rels` Relationship entries for removed parts so the output opens
 * cleanly in Word and LibreOffice (no "found unreadable content" recovery).
 *
 * The inline (body-part) passes are consolidated into a single load/save per
 * part: ZipArchive does not surface a pending in-session write to a subsequent
 * getFromName(), so each body part is read once, mutated by every inline pass,
 * and written back exactly once.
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
use DOMNode;
use DOMXPath;
use OCA\OpenRegister\Exception\SanitizationException;
use OCA\OpenRegister\Files\Service\File\SanitizationRemovedContent;
use OCA\OpenRegister\Files\Service\File\SanitizationReport;
use OCA\OpenRegister\Files\Service\File\SanitizationRevisionCounts;
use OCA\OpenRegister\Files\Service\File\SanitizationStructureCounts;
use ZipArchive;

/**
 * Sanitises a .docx ZIP container in-place.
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
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     OOXML surgery spans comments / tracked-changes / customXml / metadata / fields / hyperlinks.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Each OOXML structure needs its own DOM/XPath pass.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   DOM / ZipArchive collaborators are intrinsic to ZIP-and-XML surgery.
 * @SuppressWarnings(PHPMD.TooManyMethods)           One private helper per OOXML structure keeps each pass readable.
 */
class DocxSanitizer implements MetadataMaskingSanitizerInterface {

	/**
	 * The DOCX MIME type this strategy supports.
	 *
	 * @var string
	 */
	private const MIME = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

	/**
	 * WordprocessingML main namespace URI.
	 *
	 * @var string
	 */
	private const NS_W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

	/**
	 * Relationships namespace URI (document.xml r:id references).
	 *
	 * @var string
	 */
	private const NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

	/**
	 * Person-identity field codes to strip (case-insensitive).
	 *
	 * @var string[]
	 */
	private const FIELD_STRIP_LIST = [
		'AUTHOR',
		'USERNAME',
		'USERINITIALS',
		'LASTSAVEDBY',
	];

	/**
	 * The shared package-part steps, built with this sanitiser's sentinel.
	 *
	 * @var OfficePartSurgery
	 */
	private readonly OfficePartSurgery $surgery;

	/**
	 * Dublin Core namespace of docProps/core.xml.
	 */
	private const NS_DC = 'http://purl.org/dc/elements/1.1/';

	/**
	 * OPC core-properties namespace of docProps/core.xml.
	 */
	private const NS_CP = 'http://schemas.openxmlformats.org/package/2006/metadata/core-properties';

	/**
	 * docProps/core.xml fields naming a person or an organisation: always set to the sentinel.
	 */
	private const CORE_IDENTITY_FIELDS = [
		[self::NS_DC, 'creator'],
		[self::NS_CP, 'lastModifiedBy'],
		[self::NS_CP, 'category'],
		[self::NS_CP, 'contentStatus'],
	];

	/**
	 * docProps/core.xml fields describing the content: masked with the run's map.
	 */
	private const CORE_DESCRIPTIVE_FIELDS = [
		[self::NS_DC, 'title'],
		[self::NS_DC, 'subject'],
		[self::NS_CP, 'keywords'],
		[self::NS_DC, 'description'],
	];

	/**
	 * The comment parts a package may carry, removed together with their index entries.
	 */
	private const COMMENT_PARTS = ['word/comments.xml', 'word/commentsExtended.xml', 'word/commentsIds.xml', 'word/people.xml'];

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
	 * @return bool True for the DOCX MIME type.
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
	 * @param string $sourcePath Path to the source .docx.
	 * @param string $destPath Path to write the sanitised .docx.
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
		$run = new DocxSanitizationRun(zip: $zip);

		// Snapshot the body-part names BEFORE any part deletion mutates the
		// central directory indices.
		$bodyParts = $this->bodyParts(zip: $zip);

		// [Content_Types].xml and word/_rels/document.xml.rels are each touched
		// by several passes. ZipArchive does not surface a pending in-session
		// write to a later getFromName(), so every removal target is collected
		// on the run and the two index parts are reconciled exactly once at the end.

		// Part-level removals (each deletes a distinct part — safe in-session).
		$this->removeCommentParts(run: $run);
		$this->stripCustomXmlParts(run: $run);

		// Metadata parts (each touched exactly once).
		$this->scrubMetadata(run: $run, mask: $mask);

		// Inline body-part surgery: read once, run every inline pass, write once.
		$documentRelIds = $this->processBodyParts(run: $run, bodyParts: $bodyParts);

		// Single reconciliation of the two heavily-shared index parts.
		$this->reconcileIndexParts(run: $run, documentRelIds: $documentRelIds);

		$zip->close();

		return $this->buildReport(counts: $run->counts(), mask: $mask);
	}//end sanitizeMasked()

	/**
	 * Reconcile [Content_Types].xml and word/_rels/document.xml.rels once, with every
	 * removal target the run collected.
	 *
	 * @param DocxSanitizationRun $run            The sanitisation run.
	 * @param string[]            $documentRelIds Hyperlink relationship ids flattened in word/document.xml.
	 *
	 * @return void
	 */
	private function reconcileIndexParts(DocxSanitizationRun $run, array $documentRelIds): void {
		$this->reconcileContentTypes(zip: $run->zip, partNames: $run->overridePartNames());
		$this->reconcileRels(
			zip: $run->zip,
			prune: new RelsPrune(
				relsName: 'word/_rels/document.xml.rels',
				targetBasenames: $run->documentRelTargets(),
				hyperlinkIds: $documentRelIds
			)
		);
	}//end reconcileIndexParts()

	/**
	 * Copy the source to the destination (when they differ) and open it.
	 *
	 * Encryption probe: an OOXML CFB (encrypted) package exposes an
	 * "EncryptedPackage" stream rather than the OPC part names. If the
	 * central directory does not contain [Content_Types].xml, treat it as
	 * encrypted/corrupt rather than producing garbage output.
	 *
	 * @param string $sourcePath Path to the source DOCX.
	 * @param string $destPath Path the sanitized DOCX is written to.
	 *
	 * @return ZipArchive The open destination archive.
	 *
	 * @throws SanitizationException When the copy fails or the package cannot be opened.
	 */
	private function openPackage(string $sourcePath, string $destPath): ZipArchive {
		$this->surgery->copyToDestination(sourcePath: $sourcePath, destPath: $destPath);

		$zip = new ZipArchive();
		$code = $zip->open($destPath);
		if ($code !== true) {
			throw $this->mapOpenFailure(code: $code);
		}

		$this->assertOpcPackage(zip: $zip);

		return $zip;
	}//end openPackage()

	/**
	 * Refuse an archive without [Content_Types].xml: an encrypted (CFB) or corrupt package.
	 *
	 * @param ZipArchive $zip The open archive; closed before the refusal.
	 *
	 * @return void
	 *
	 * @throws SanitizationException When the archive is not an OPC package.
	 */
	private function assertOpcPackage(ZipArchive $zip): void {
		if ($zip->locateName('[Content_Types].xml') !== false) {
			return;
		}

		$zip->close();
		throw new SanitizationException(
			reason: SanitizationException::REASON_ENCRYPTED,
			message: 'Document is encrypted or not a valid OOXML package'
		);
	}//end assertOpcPackage()


	/**
	 * Run the inline passes over every body part.
	 *
	 * Non-document body parts keep their own rels file, reconciled here in a
	 * single touch; the document part's hyperlink ids are returned for the
	 * shared reconciliation at the end.
	 *
	 * @param DocxSanitizationRun $run The sanitisation run.
	 * @param string[] $bodyParts Body part names.
	 *
	 * @return string[] Hyperlink relationship ids flattened in word/document.xml.
	 */
	private function processBodyParts(DocxSanitizationRun $run, array $bodyParts): array {
		$documentRelIds = [];
		foreach ($bodyParts as $part) {
			$relIds = $this->processBodyPart(run: $run, part: $part);
			if ($part === 'word/document.xml') {
				$documentRelIds = array_merge($documentRelIds, $relIds);
			} elseif ($relIds !== []) {
				$relsName = 'word/_rels/' . basename($part) . '.rels';
				$this->reconcileRels(zip: $run->zip, prune: new RelsPrune(relsName: $relsName, targetBasenames: [], hyperlinkIds: $relIds));
			}
		}

		return $documentRelIds;
	}//end processBodyParts()

	/**
	 * Build the per-category report from the counter map.
	 *
	 * @param array<string, int> $counts Counter map.
	 * @param MetadataMask       $mask   The run's substitution map, with the fields it could not mask.
	 *
	 * @return SanitizationReport
	 */
	private function buildReport(array $counts, MetadataMask $mask): SanitizationReport {
		return new SanitizationReport(
			revisions: self::revisionCounts(counts: $counts),
			structure: self::structureCounts(counts: $counts),
			sentinelApplied: $this->sentinel,
			removed: new SanitizationRemovedContent(unmaskableFields: $mask->reported())
		);
	}//end buildReport()

	/**
	 * The comment and tracked-change counts of the report.
	 *
	 * @param array<string, int> $counts Counter map.
	 *
	 * @return SanitizationRevisionCounts
	 */
	private static function revisionCounts(array $counts): SanitizationRevisionCounts {
		return new SanitizationRevisionCounts(
			commentsRemoved: $counts['commentsRemoved'],
			trackedChangesAccepted: $counts['trackedChangesAccepted'],
			trackedChangesDropped: $counts['trackedChangesDropped'],
			revisionAttributesStripped: $counts['revisionAttributesStripped']
		);
	}//end revisionCounts()

	/**
	 * The hyperlink, metadata, custom XML and field-code counts of the report.
	 *
	 * @param array<string, int> $counts Counter map.
	 *
	 * @return SanitizationStructureCounts
	 */
	private static function structureCounts(array $counts): SanitizationStructureCounts {
		return new SanitizationStructureCounts(
			hyperlinksFlattened: $counts['hyperlinksFlattened'],
			metadataFieldsScrubbed: $counts['metadataFieldsScrubbed'],
			customXmlPartsDropped: $counts['customXmlPartsDropped'],
			fieldCodesStripped: $counts['fieldCodesStripped']
		);
	}//end structureCounts()

	/**
	 * Body-bearing XML parts that may contain inline markup.
	 *
	 * @param ZipArchive $zip The open archive.
	 *
	 * @return string[] Part names present in the archive.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function bodyParts(ZipArchive $zip): array {
		return array_values(
			array_filter(
				$this->partNames(zip: $zip),
				static fn (string $name): bool => preg_match('#^word/(document|header\d*|footer\d*|footnotes|endnotes)\.xml$#', $name) === 1
			)
		);
	}//end bodyParts()

	/**
	 * Every part name in the archive's central directory, in index order.
	 *
	 * @param ZipArchive $zip The open archive.
	 *
	 * @return string[] The part names.
	 */
	private function partNames(ZipArchive $zip): array {
		$names = [];
		for ($index = 0; $index < $zip->numFiles; $index++) {
			$name = $zip->getNameIndex($index);
			if ($name !== false) {
				$names[] = $name;
			}
		}

		return $names;
	}//end partNames()

	/**
	 * Run all inline passes on a single body part (one load / one save).
	 *
	 * @param DocxSanitizationRun $run The sanitisation run.
	 * @param string $part The body part name.
	 *
	 * @return string[] Relationship IDs of flattened external hyperlinks in this part.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function processBodyPart(DocxSanitizationRun $run, string $part): array {
		$xml = $run->zip->getFromName($part);
		if ($xml === false || $xml === '') {
			return [];
		}

		$dom = $this->loadXml(xml: $xml);
		$relIds = $this->runInlinePasses(dom: $dom, run: $run);
		$run->zip->addFromString($part, $dom->saveXML());

		return $relIds;
	}//end processBodyPart()

	/**
	 * Run every inline pass on one loaded body part, in order.
	 *
	 * @param DOMDocument         $dom The body-part DOM.
	 * @param DocxSanitizationRun $run The sanitisation run.
	 *
	 * @return string[] Relationship IDs of flattened external hyperlinks in this part.
	 */
	private function runInlinePasses(DOMDocument $dom, DocxSanitizationRun $run): array {
		$xpath = $this->wXpath(dom: $dom);
		$this->removeCommentMarkers(xpath: $xpath);
		$this->resolveTrackedChanges(xpath: $xpath, run: $run);
		$this->unwrapDataBoundSdt(xpath: $xpath);
		$run->count(category: 'fieldCodesStripped', amount: $this->stripSimpleFields(dom: $dom));
		$run->count(category: 'fieldCodesStripped', amount: $this->stripComplexFields(dom: $dom));

		return $this->flattenHyperlinkElements(xpath: $xpath, run: $run);
	}//end runInlinePasses()

	/**
	 * Remove comment parts; record content-types + rels removal targets.
	 *
	 * @param DocxSanitizationRun $run The sanitisation run.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function removeCommentParts(DocxSanitizationRun $run): void {
		$this->countComments(run: $run);
		foreach (self::COMMENT_PARTS as $part) {
			if ($run->zip->locateName($part) !== false) {
				$run->zip->deleteName($part);
			}

			$run->dropOverride(partName: $part);
		}

		foreach (self::COMMENT_PARTS as $part) {
			$run->dropDocumentRelTarget(basename: basename($part));
		}
	}//end removeCommentParts()

	/**
	 * Count the comments of word/comments.xml on the run, before the part goes.
	 *
	 * @param DocxSanitizationRun $run The sanitisation run.
	 *
	 * @return void
	 */
	private function countComments(DocxSanitizationRun $run): void {
		$commentsXml = $run->zip->getFromName('word/comments.xml');
		if ($commentsXml === false || $commentsXml === '') {
			return;
		}

		$dom = $this->loadXml(xml: $commentsXml);
		$run->count(category: 'commentsRemoved', amount: $this->wXpath(dom: $dom)->query('//w:comment')->length);
	}//end countComments()

	/**
	 * Remove inline comment markers from a body-part DOM.
	 *
	 * @param DOMXPath $xpath The body-part xpath context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function removeCommentMarkers(DOMXPath $xpath): void {
		foreach (['//w:commentRangeStart', '//w:commentRangeEnd', '//w:commentReference'] as $query) {
			foreach (iterator_to_array($xpath->query($query)) as $node) {
				$node->parentNode?->removeChild($node);
			}
		}
	}//end removeCommentMarkers()

	/**
	 * Accept tracked-change inserts, drop deletions, strip revision attributes.
	 *
	 * @param DOMXPath $xpath The body-part xpath context (its document is the body-part DOM).
	 * @param DocxSanitizationRun $run The sanitisation run.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function resolveTrackedChanges(DOMXPath $xpath, DocxSanitizationRun $run): void {
		// Unwrap <w:ins> (accept insert).
		foreach (iterator_to_array($xpath->query('//w:ins')) as $ins) {
			$this->surgery->unwrap(node: $ins);
			$run->count(category: 'trackedChangesAccepted');
		}

		// Remove <w:del> (drop deletion).
		foreach (iterator_to_array($xpath->query('//w:del')) as $del) {
			$del->parentNode?->removeChild($del);
			$run->count(category: 'trackedChangesDropped');
		}

		// Strip revision attributes from every element.
		$run->count(category: 'revisionAttributesStripped', amount: $this->stripRevisionAttributes(dom: $xpath->document));
	}//end resolveTrackedChanges()

	/**
	 * Remove w:rsid* revision attributes from all elements.
	 *
	 * @param DOMDocument $dom The document.
	 *
	 * @return int The number of attributes removed.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function stripRevisionAttributes(DOMDocument $dom): int {
		$removed = 0;
		$rsidAttrs = ['rsidR', 'rsidRPr', 'rsidDel', 'rsidTr', 'rsidP', 'rsidRDefault'];
		$elements = iterator_to_array($dom->getElementsByTagName('*'));
		foreach ($elements as $element) {
			foreach ($rsidAttrs as $attr) {
				if ($element->hasAttributeNS(self::NS_W, $attr) === true) {
					$element->removeAttributeNS(self::NS_W, $attr);
					$removed++;
				}
			}
		}

		return $removed;
	}//end stripRevisionAttributes()

	/**
	 * Remove all custom XML parts; record content-types + rels removal targets.
	 *
	 * @param DocxSanitizationRun $run The sanitisation run.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function stripCustomXmlParts(DocxSanitizationRun $run): void {
		// Names are read in full before the first deletion shifts the central directory.
		$toDelete = array_filter(
			$this->partNames(zip: $run->zip),
			fn (string $name): bool => $this->isCustomXmlPart(run: $run, name: $name)
		);
		foreach ($toDelete as $part) {
			$run->zip->deleteName($part);
		}
	}//end stripCustomXmlParts()

	/**
	 * Whether a part belongs to the custom XML parts; an item part is also counted and
	 * its content-types and document rels entries are collected for removal.
	 *
	 * @param DocxSanitizationRun $run  The sanitisation run.
	 * @param string              $name The part name.
	 *
	 * @return bool True when the part is to be deleted.
	 */
	private function isCustomXmlPart(DocxSanitizationRun $run, string $name): bool {
		if (preg_match('#^customXml/item\d*\.xml$#', $name) === 1) {
			$run->count(category: 'customXmlPartsDropped');
			$run->dropOverride(partName: $name);
			// Document.xml.rels targets customXml as "../customXml/itemN.xml".
			$run->dropDocumentRelTarget(basename: basename($name));
			return true;
		}

		return preg_match('#^customXml/(itemProps\d*\.xml|_rels/.*)$#', $name) === 1;
	}//end isCustomXmlPart()

	/**
	 * Unwrap data-bound <w:sdt> in a body-part DOM (preserve visible content).
	 *
	 * Custom XML part counting happens in {@see stripCustomXmlParts}; this pass
	 * only reshapes the body so no bound binding survives.
	 *
	 * @param DOMXPath $xpath The body-part xpath context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function unwrapDataBoundSdt(DOMXPath $xpath): void {
		foreach (iterator_to_array($xpath->query('//w:sdt[.//w:dataBinding]')) as $sdt) {
			$contentNodes = $xpath->query('./w:sdtContent', $sdt);
			$content = null;
			if ($contentNodes->length > 0) {
				$content = $contentNodes->item(0);
			}

			if ($content instanceof DOMNode) {
				$this->replaceWithChildren(node: $sdt, source: $content);
				continue;
			}

			$sdt->parentNode?->removeChild($sdt);
		}
	}//end unwrapDataBoundSdt()

	/**
	 * Scrub document metadata fields to the sentinel.
	 *
	 * @param DocxSanitizationRun $run  The sanitisation run.
	 * @param MetadataMask        $mask The run's substitution map.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function scrubMetadata(DocxSanitizationRun $run, MetadataMask $mask): void {
		$run->count(category: 'metadataFieldsScrubbed', amount: $this->scrubCorePart(zip: $run->zip, mask: $mask));
		$run->count(category: 'metadataFieldsScrubbed', amount: $this->scrubAppPart(zip: $run->zip));
		$run->count(category: 'metadataFieldsScrubbed', amount: $this->scrubCustomPart(zip: $run->zip, mask: $mask));
	}//end scrubMetadata()

	/**
	 * Scrub docProps/core.xml fields: identity fields to the sentinel, the
	 * descriptive ones masked with the run's map (or to the sentinel when
	 * the run does not mask).
	 *
	 * @param ZipArchive   $zip  The open archive.
	 * @param MetadataMask $mask The run's substitution map.
	 *
	 * @return int The number of fields scrubbed.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function scrubCorePart(ZipArchive $zip, MetadataMask $mask): int {
		$xml = $zip->getFromName('docProps/core.xml');
		if ($xml === false || $xml === '') {
			return 0;
		}

		$dom = $this->loadXml(xml: $xml);
		$count  = $this->surgery->scrubElements(dom: $dom, fields: self::CORE_IDENTITY_FIELDS);
		$count += $this->surgery->maskElements(part: new FieldsInPart(dom: $dom, fields: self::CORE_DESCRIPTIVE_FIELDS), mask: $mask);
		$zip->addFromString('docProps/core.xml', $dom->saveXML());
		return $count;
	}//end scrubCorePart()

	/**
	 * Scrub docProps/app.xml fields (Company, Manager).
	 *
	 * @param ZipArchive $zip The open archive.
	 *
	 * @return int The number of fields scrubbed.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function scrubAppPart(ZipArchive $zip): int {
		$xml = $zip->getFromName('docProps/app.xml');
		if ($xml === false || $xml === '') {
			return 0;
		}

		$dom = $this->loadXml(xml: $xml);
		$count = 0;
		foreach (['Company', 'Manager'] as $tag) {
			$count += $this->surgery->scrubNodes(nodes: $dom->getElementsByTagName($tag));
		}

		$zip->addFromString('docProps/app.xml', $dom->saveXML());
		return $count;
	}//end scrubAppPart()

	/**
	 * Scrub string-typed custom document properties; a masking run masks
	 * them and removes, naming them, the ones that are not text.
	 *
	 * @param ZipArchive   $zip  The open archive.
	 * @param MetadataMask $mask The run's substitution map.
	 *
	 * @return int The number of properties scrubbed.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function scrubCustomPart(ZipArchive $zip, MetadataMask $mask): int {
		$xml = $zip->getFromName('docProps/custom.xml');
		if ($xml === false || $xml === '') {
			return 0;
		}

		$dom = $this->loadXml(xml: $xml);
		$count = $this->maskOrScrubCustomProperties(dom: $dom, mask: $mask);
		$zip->addFromString('docProps/custom.xml', $dom->saveXML());
		return $count;
	}//end scrubCustomPart()

	/**
	 * Mask the custom properties when the run masks, else set every text value to the sentinel.
	 *
	 * @param DOMDocument  $dom  The docProps/custom.xml DOM.
	 * @param MetadataMask $mask The run's substitution map.
	 *
	 * @return int The number of properties masked or scrubbed.
	 */
	private function maskOrScrubCustomProperties(DOMDocument $dom, MetadataMask $mask): int {
		if ($mask->isActive() === true) {
			return $this->surgery->maskOoxmlCustomProperties(dom: $dom, mask: $mask);
		}

		$xpath = new DOMXPath($dom);
		$xpath->registerNamespace('vt', 'http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes');
		$values = $xpath->query('//vt:lpwstr | //vt:lpstr');
		if ($values === false) {
			$values = [];
		}

		return $this->surgery->scrubNodes(nodes: $values);
	}//end maskOrScrubCustomProperties()


	/**
	 * Strip simple-form <w:fldSimple> person-identity fields.
	 *
	 * @param DOMDocument $dom The document.
	 *
	 * @return int The number of fields removed.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function stripSimpleFields(DOMDocument $dom): int {
		$count = 0;
		$xpath = $this->wXpath(dom: $dom);
		foreach (iterator_to_array($xpath->query('//w:fldSimple')) as $field) {
			if (($field instanceof DOMElement) === false) {
				continue;
			}

			$instr = $field->getAttributeNS(self::NS_W, 'instr');
			if ($this->instructionMatches(instr: $instr) === true) {
				$field->parentNode?->removeChild($field);
				$count++;
			}
		}

		return $count;
	}//end stripSimpleFields()

	/**
	 * Strip complex-form <w:fldChar> person-identity fields.
	 *
	 * Walks each paragraph's runs sequentially, collecting <w:instrText> from
	 * begin → separate, and removes begin → end inclusive when the normalised
	 * instruction is in the strip list.
	 *
	 * @param DOMDocument $dom The document.
	 *
	 * @return int The number of fields removed.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function stripComplexFields(DOMDocument $dom): int {
		$count = 0;
		$xpath = $this->wXpath(dom: $dom);
		foreach (iterator_to_array($xpath->query('//w:p')) as $paragraph) {
			$runs = iterator_to_array($xpath->query('./w:r', $paragraph));
			$count += $this->stripParagraphComplexFields(xpath: $xpath, runs: $runs);
		}

		return $count;
	}//end stripComplexFields()

	/**
	 * Strip the matching complex fields among one paragraph's runs.
	 *
	 * @param DOMXPath $xpath The xpath context.
	 * @param DOMNode[] $runs The paragraph's <w:r> runs, in order.
	 *
	 * @return int The number of fields removed.
	 */
	private function stripParagraphComplexFields(DOMXPath $xpath, array $runs): int {
		$count = 0;
		$runsCount = count($runs);
		$cursor = 0;
		while ($cursor < $runsCount) {
			if ($this->fldCharType(xpath: $xpath, run: $runs[$cursor]) !== 'begin') {
				$cursor++;
				continue;
			}

			[$instr, $span] = $this->scanComplexField(xpath: $xpath, runs: array_slice($runs, $cursor));
			$count  += $this->stripComplexField(instr: $instr, fieldRuns: array_slice($runs, $cursor, ($span + 1)));
			$cursor += ($span + 1);
		}

		return $count;
	}//end stripParagraphComplexFields()

	/**
	 * Remove one complex field's runs when its instruction names a person-identity field.
	 *
	 * @param string    $instr     The field's instruction text.
	 * @param DOMNode[] $fieldRuns The field's runs: begin to its matching end inclusive, or the begin run alone.
	 *
	 * @return int 1 when the field was removed, 0 otherwise.
	 */
	private function stripComplexField(string $instr, array $fieldRuns): int {
		if ($this->instructionMatches(instr: $instr) === false) {
			return 0;
		}

		foreach ($fieldRuns as $run) {
			$run->parentNode?->removeChild($run);
		}

		return 1;
	}//end stripComplexField()

	/**
	 * Collect a complex field's instruction text and find its matching end.
	 *
	 * Without a matching end the field spans only its begin run.
	 *
	 * @param DOMXPath $xpath The xpath context.
	 * @param DOMNode[] $runs The paragraph's <w:r> runs from the field's begin run on, in order.
	 *
	 * @return array{0: string, 1: int} The instruction text and the end-run offset from the begin run.
	 */
	private function scanComplexField(DOMXPath $xpath, array $runs): array {
		$instr = '';
		$depth = 0;
		$runsCount = count($runs);
		for ($scan = 0; $scan < $runsCount; $scan++) {
			$type = $this->fldCharType(xpath: $xpath, run: $runs[$scan]);
			if ($type === 'begin') {
				$depth++;
			} elseif ($type === 'end' && --$depth === 0) {
				return [$instr, $scan];
			}

			$instr .= $this->runInstructionText(xpath: $xpath, run: $runs[$scan]);
		}

		return [$instr, 0];
	}//end scanComplexField()

	/**
	 * Concatenated <w:instrText> content of one run.
	 *
	 * @param DOMXPath $xpath The xpath context.
	 * @param DOMNode $run The <w:r> run node.
	 *
	 * @return string
	 */
	private function runInstructionText(DOMXPath $xpath, DOMNode $run): string {
		$instr = '';
		foreach (iterator_to_array($xpath->query('.//w:instrText', $run)) as $instrNode) {
			$instr .= $instrNode->textContent;
		}

		return $instr;
	}//end runInstructionText()

	/**
	 * Read the w:fldCharType of a run, or empty string if it has no fldChar.
	 *
	 * @param DOMXPath $xpath The xpath context.
	 * @param DOMNode $run The <w:r> run node.
	 *
	 * @return string The fldChar type (begin / separate / end) or ''.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function fldCharType(DOMXPath $xpath, DOMNode $run): string {
		$nodes = $xpath->query('./w:fldChar', $run);
		if ($nodes->length === 0) {
			return '';
		}

		$fldChar = $nodes->item(0);
		if (($fldChar instanceof DOMElement) === false) {
			return '';
		}

		return $fldChar->getAttributeNS(self::NS_W, 'fldCharType');
	}//end fldCharType()

	/**
	 * Whether a normalised field instruction names a person-identity field.
	 *
	 * @param string $instr The raw instruction text.
	 *
	 * @return bool True when the field name is in the strip list.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function instructionMatches(string $instr): bool {
		$normalised = strtoupper(trim($instr));
		// Field name is the first whitespace-delimited token.
		$parts = preg_split('/\s+/', $normalised);
		if ($parts === false || count($parts) === 0) {
			return false;
		}

		return in_array($parts[0], self::FIELD_STRIP_LIST, true);
	}//end instructionMatches()

	/**
	 * Flatten hyperlink elements in a body-part DOM; return seen relationship IDs.
	 *
	 * @param DOMXPath $xpath The body-part xpath context.
	 * @param DocxSanitizationRun $run The sanitisation run.
	 *
	 * @return string[] The relationship IDs of flattened external hyperlinks.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function flattenHyperlinkElements(DOMXPath $xpath, DocxSanitizationRun $run): array {
		$relIds = [];
		foreach (iterator_to_array($xpath->query('//w:hyperlink')) as $link) {
			if (($link instanceof DOMElement) === true) {
				$relId = $link->getAttributeNS(self::NS_R, 'id');
				if ($relId !== '') {
					$relIds[$relId] = true;
				}
			}

			$this->surgery->unwrap(node: $link);
			$run->count(category: 'hyperlinksFlattened');
		}

		return array_keys($relIds);
	}//end flattenHyperlinkElements()

	/**
	 * Reconcile [Content_Types].xml: drop all collected Override PartNames once.
	 *
	 * @param ZipArchive $zip The open archive.
	 * @param string[] $partNames Override PartNames to drop (with leading slash).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function reconcileContentTypes(ZipArchive $zip, array $partNames): void {
		if ($partNames === []) {
			return;
		}

		$xml = $zip->getFromName('[Content_Types].xml');
		if ($xml === false || $xml === '') {
			return;
		}

		$dom = $this->loadXml(xml: $xml);
		if ($this->dropOverrides(dom: $dom, partNames: $partNames) === true) {
			$zip->addFromString('[Content_Types].xml', $dom->saveXML());
		}
	}//end reconcileContentTypes()

	/**
	 * Remove the Override entries of the given part names from a [Content_Types].xml DOM.
	 *
	 * @param DOMDocument $dom       The [Content_Types].xml DOM.
	 * @param string[]    $partNames Override PartNames to drop (with leading slash).
	 *
	 * @return bool True when at least one entry was removed.
	 */
	private function dropOverrides(DOMDocument $dom, array $partNames): bool {
		$changed = false;
		foreach (iterator_to_array($dom->getElementsByTagName('Override')) as $override) {
			if (in_array($override->getAttribute('PartName'), $partNames, true) === true) {
				$override->parentNode?->removeChild($override);
				$changed = true;
			}
		}

		return $changed;
	}//end dropOverrides()

	/**
	 * Reconcile a rels part once: drop Relationship entries by Target basename
	 * and drop hyperlink Relationship entries by Id.
	 *
	 * @param ZipArchive $zip The open archive.
	 * @param RelsPrune $prune The rels part and the entries to drop from it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function reconcileRels(ZipArchive $zip, RelsPrune $prune): void {
		if ($prune->isEmpty() === true) {
			return;
		}

		$xml = $zip->getFromName($prune->relsName);
		if ($xml === false || $xml === '') {
			return;
		}

		$dom = $this->loadXml(xml: $xml);
		if ($prune->applyTo(dom: $dom) === true) {
			$zip->addFromString($prune->relsName, $dom->saveXML());
		}
	}//end reconcileRels()


	/**
	 * Replace a node with the child nodes of a designated source element.
	 *
	 * @param DOMNode $node The node to replace.
	 * @param DOMNode $source The node whose children become the replacement.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function replaceWithChildren(DOMNode $node, DOMNode $source): void {
		$parent = $node->parentNode;
		if ($parent === null) {
			return;
		}

		foreach (iterator_to_array($source->childNodes) as $child) {
			$parent->insertBefore($child, $node);
		}

		$parent->removeChild($node);
	}//end replaceWithChildren()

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
		return $this->surgery->loadXml(xml: $xml, failureMessage: 'A document part was not well-formed XML');
	}//end loadXml()

	/**
	 * Build an xpath context with the w: and r: namespaces registered.
	 *
	 * @param DOMDocument $dom The document.
	 *
	 * @return DOMXPath The namespace-aware xpath context.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function wXpath(DOMDocument $dom): DOMXPath {
		$xpath = new DOMXPath($dom);
		$xpath->registerNamespace('w', self::NS_W);
		$xpath->registerNamespace('r', self::NS_R);
		return $xpath;
	}//end wXpath()

	/**
	 * Map a ZipArchive::open failure code to a SanitizationException.
	 *
	 * @param int $code The ZipArchive error code.
	 *
	 * @return SanitizationException The mapped exception.
	 *
	 * @spec openspec/specs/office-document-sanitization/spec.md
	 */
	private function mapOpenFailure(int $code): SanitizationException {
		return new SanitizationException(
			reason: SanitizationException::REASON_CORRUPT_ZIP,
			message: sprintf('Could not open document ZIP (code %d)', $code)
		);
	}//end mapOpenFailure()
}//end class
