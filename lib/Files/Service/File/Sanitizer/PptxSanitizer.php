<?php

/**
 * OpenRegister PPTX sanitiser
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File\Sanitizer
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Sanitizer;

use DOMDocument;
use DOMElement;
use OCA\OpenRegister\Files\Service\File\SanitizationHiddenCounts;
use OCA\OpenRegister\Files\Service\File\SanitizationReport;
use OCA\OpenRegister\Files\Service\File\SanitizationRevisionCounts;
use OCA\OpenRegister\Files\Service\File\SanitizationStructureCounts;

/**
 * Takes out of a presentation what an audience of the shown slides does not see.
 *
 * Hidden slides are removed with the parts only they used. Speaker notes,
 * comments (classic and modern) and the comment author lists are removed,
 * as are custom XML parts, and the package metadata is scrubbed.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */
final class PptxSanitizer implements MetadataMaskingSanitizerInterface {

	/**
	 * The PPTX MIME type.
	 */
	private const MIME = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';

	/**
	 * PresentationML main namespace.
	 */
	private const NS_P = 'http://schemas.openxmlformats.org/presentationml/2006/main';

	/**
	 * The presentation part.
	 */
	private const PRESENTATION = 'ppt/presentation.xml';

	/**
	 * The shared package steps, built with this sanitiser's sentinel.
	 *
	 * @var OoxmlCommonParts
	 */
	private readonly OoxmlCommonParts $common;

	/**
	 * Reads the package off disk.
	 *
	 * @var OoxmlPackageReader
	 */
	private readonly OoxmlPackageReader $reader;

	/**
	 * Constructor.
	 *
	 * @param string $sentinel The sentinel applied to scrubbed metadata.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	public function __construct(
		private readonly string $sentinel = 'DocuDesk Anonymisation',
	) {
		$this->common = new OoxmlCommonParts(surgery: new OfficePartSurgery(sentinel: $sentinel));
		$this->reader = new OoxmlPackageReader();
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @param string $mimeType The file MIME type.
	 *
	 * @return bool True for the PPTX MIME type.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	#[\Override]
	public function supports(string $mimeType): bool {
		return $mimeType === self::MIME;
	}//end supports()

	/**
	 * {@inheritDoc}
	 *
	 * @param string $sourcePath Path to the source .pptx.
	 * @param string $destPath   Path to write the sanitised .pptx.
	 *
	 * @return SanitizationReport Per-category counts.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	#[\Override]
	public function sanitize(string $sourcePath, string $destPath): SanitizationReport {
		return $this->sanitizeMasked(sourcePath: $sourcePath, destPath: $destPath, mask: MetadataMask::none());
	}//end sanitize()

	/**
	 * {@inheritDoc}
	 *
	 * @param string       $sourcePath Path to the source .pptx.
	 * @param string       $destPath   Path to write the sanitised .pptx.
	 * @param MetadataMask $mask       The run's substitution map.
	 *
	 * @return SanitizationReport Per-category counts.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
	 */
	#[\Override]
	public function sanitizeMasked(string $sourcePath, string $destPath, MetadataMask $mask): SanitizationReport {
		$package = $this->reader->read(path: $sourcePath);

		$slides    = $this->stripSlides(package: $package);
		$customXml = $this->common->removeCustomXml(package: $package);
		$metadata  = $this->common->scrubMetadata(package: $package, mask: $mask);

		$package->write(path: $destPath);

		return new SanitizationReport(
			revisions: new SanitizationRevisionCounts(commentsRemoved: $slides['comments']),
			structure: new SanitizationStructureCounts(metadataFieldsScrubbed: $metadata, customXmlPartsDropped: $customXml),
			sentinelApplied: $this->sentinel,
			hidden: new SanitizationHiddenCounts(hiddenSlidesRemoved: $slides['hidden'], speakerNotesRemoved: $slides['notes']),
			unmaskableFields: $mask->reported()
		);
	}//end sanitizeMasked()

	/**
	 * Remove the hidden slides, then every remaining slide's speaker notes and comments, then the comment authors.
	 *
	 * @param OoxmlPackage $package The package, changed in place.
	 *
	 * @return array{hidden: int, notes: int, comments: int} What was removed.
	 */
	private function stripSlides(OoxmlPackage $package): array {
		$hidden   = $this->removeHiddenSlides(package: $package);
		$notes    = 0;
		$comments = 0;
		foreach ($this->slideParts(package: $package) as $slide) {
			$notes    += $this->removeSlideParts(package: $package, slide: $slide, types: ['notesSlide']);
			$comments += $this->countComments(package: $package, slide: $slide);
			$this->removeSlideParts(package: $package, slide: $slide, types: ['comments']);
		}

		$this->removePresentationParts(package: $package, types: ['commentAuthors', 'authors']);
		return ['hidden' => $hidden, 'notes' => $notes, 'comments' => $comments];
	}//end stripSlides()

	/**
	 * Remove every slide marked `show="0"`, with the parts only it used.
	 *
	 * @param OoxmlPackage $package The package.
	 *
	 * @return int The number of slides removed.
	 */
	private function removeHiddenSlides(OoxmlPackage $package): int {
		$presentation = $package->dom(name: self::PRESENTATION);
		if ($presentation === null) {
			return 0;
		}

		$removed = $this->removeHiddenEntries(package: $package, presentation: $presentation);
		if ($removed > 0) {
			$package->putDom(name: self::PRESENTATION, dom: $presentation);
		}

		return $removed;
	}//end removeHiddenSlides()

	/**
	 * The slide part each presentation relationship id points to.
	 *
	 * @param OoxmlPackage $package The package.
	 *
	 * @return array<string, string|null> Targets by relationship id.
	 */
	private function presentationTargets(OoxmlPackage $package): array {
		$targets = [];
		foreach ($package->relationships(part: self::PRESENTATION) as $relationship) {
			$targets[$relationship['id']] = $relationship['target'];
		}

		return $targets;
	}//end presentationTargets()

	/**
	 * Remove the hidden slides' list entries, relationships and parts from the presentation.
	 *
	 * @param OoxmlPackage $package      The package.
	 * @param DOMDocument  $presentation The presentation part, changed in place.
	 *
	 * @return int The number of slides removed.
	 */
	private function removeHiddenEntries(OoxmlPackage $package, DOMDocument $presentation): int {
		$hidden = $this->hiddenEntries(package: $package, presentation: $presentation);
		foreach ($hidden as [$entry, $id, $slide]) {
			$entry->parentNode?->removeChild($entry);
			$package->removeRelationships(part: self::PRESENTATION, ids: [$id]);
			$package->removeTree(name: $slide);
		}

		return count($hidden);
	}//end removeHiddenEntries()

	/**
	 * The presentation's list entries whose slide is hidden, each with its relationship id and slide part.
	 *
	 * @param OoxmlPackage $package      The package.
	 * @param DOMDocument  $presentation The presentation part.
	 *
	 * @return list<array{0: DOMElement, 1: string, 2: string}> Entry, relationship id and slide part.
	 */
	private function hiddenEntries(OoxmlPackage $package, DOMDocument $presentation): array {
		$targets = $this->presentationTargets(package: $package);
		$hidden  = [];
		foreach (iterator_to_array($presentation->getElementsByTagNameNS(self::NS_P, 'sldId')) as $entry) {
			assert($entry instanceof DOMElement);
			$id    = $entry->getAttributeNS(OoxmlPackage::NS_R, 'id');
			$slide = ($targets[$id] ?? null);
			if ($slide !== null && $this->isHidden(package: $package, slide: $slide) === true) {
				$hidden[] = [$entry, $id, $slide];
			}
		}

		return $hidden;
	}//end hiddenEntries()

	/**
	 * Whether a slide is hidden from the show.
	 *
	 * @param OoxmlPackage $package The package.
	 * @param string       $slide   The slide part.
	 *
	 * @return bool
	 */
	private function isHidden(OoxmlPackage $package, string $slide): bool {
		$root = $package->dom(name: $slide)?->documentElement;
		if ($root === null) {
			return false;
		}

		return in_array(strtolower($root->getAttribute('show')), ['0', 'false'], true);
	}//end isHidden()

	/**
	 * The slide parts the presentation still lists.
	 *
	 * @param OoxmlPackage $package The package.
	 *
	 * @return array<int, string>
	 */
	private function slideParts(OoxmlPackage $package): array {
		$slides = [];
		foreach ($package->relationships(part: self::PRESENTATION) as $relationship) {
			$target = $relationship['target'];
			if (str_ends_with($relationship['type'], '/slide') === true && $target !== null && $package->has(name: $target) === true) {
				$slides[] = $target;
			}
		}

		return $slides;
	}//end slideParts()

	/**
	 * The comments on a slide, classic (`p:cm`) and modern (`p188:cm`) alike.
	 *
	 * @param OoxmlPackage $package The package.
	 * @param string       $slide   The slide part.
	 *
	 * @return int
	 */
	private function countComments(OoxmlPackage $package, string $slide): int {
		$count = 0;
		foreach ($package->relationships(part: $slide) as $relationship) {
			if (basename($relationship['type']) === 'comments' && $relationship['target'] !== null) {
				$count += ($package->dom(name: $relationship['target'])?->getElementsByTagNameNS('*', 'cm')->length ?? 0);
			}
		}

		return $count;
	}//end countComments()

	/**
	 * Remove a slide's related parts of the given relationship types.
	 *
	 * @param OoxmlPackage       $package The package.
	 * @param string             $slide   The slide part.
	 * @param array<int, string> $types   Relationship types, by their last path segment.
	 *
	 * @return int The number of parts removed.
	 */
	private function removeSlideParts(OoxmlPackage $package, string $slide, array $types): int {
		return $this->removeRelated(package: $package, part: $slide, types: $types);
	}//end removeSlideParts()

	/**
	 * Remove the presentation's related parts of the given relationship types.
	 *
	 * @param OoxmlPackage       $package The package.
	 * @param array<int, string> $types   Relationship types, by their last path segment.
	 *
	 * @return int The number of parts removed.
	 */
	private function removePresentationParts(OoxmlPackage $package, array $types): int {
		return $this->removeRelated(package: $package, part: self::PRESENTATION, types: $types);
	}//end removePresentationParts()

	/**
	 * Remove the parts a part points to with the given relationship types, and the relationships.
	 *
	 * @param OoxmlPackage       $package The package.
	 * @param string             $part    The source part.
	 * @param array<int, string> $types   Relationship types, by their last path segment.
	 *
	 * @return int The number of parts removed.
	 */
	private function removeRelated(OoxmlPackage $package, string $part, array $types): int {
		$related = self::relatedOfTypes(package: $package, part: $part, types: $types);
		$package->removeRelationships(part: $part, ids: $related['ids']);

		return self::removeUnreferenced(package: $package, targets: $related['targets']);
	}//end removeRelated()

	/**
	 * The relationship ids and target parts of a part's relationships of the given types.
	 *
	 * @param OoxmlPackage       $package The package.
	 * @param string             $part    The source part.
	 * @param array<int, string> $types   Relationship types, by their last path segment.
	 *
	 * @return array{ids: array<int, string>, targets: array<int, string>}
	 */
	private static function relatedOfTypes(OoxmlPackage $package, string $part, array $types): array {
		$related = ['ids' => [], 'targets' => []];
		foreach ($package->relationships(part: $part) as $relationship) {
			if (in_array(basename($relationship['type']), $types, true) === true) {
				$related['ids'][] = $relationship['id'];
				if ($relationship['target'] !== null) {
					$related['targets'][] = $relationship['target'];
				}
			}
		}

		return $related;
	}//end relatedOfTypes()

	/**
	 * Remove each target part nothing references any more.
	 *
	 * @param OoxmlPackage       $package The package.
	 * @param array<int, string> $targets The target parts, duplicates allowed.
	 *
	 * @return int The number of parts removed.
	 */
	private static function removeUnreferenced(OoxmlPackage $package, array $targets): int {
		$removed = 0;
		foreach (array_unique($targets) as $target) {
			if ($package->has(name: $target) === true && $package->isReferenced(name: $target) === false) {
				$package->removeTree(name: $target);
				$removed++;
			}
		}

		return $removed;
	}//end removeUnreferenced()
}//end class
