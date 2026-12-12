<?php

/**
 * OpenRegister OOXML parts every package format sanitises alike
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

/**
 * The package metadata and the custom XML parts, as the DOCX sanitiser
 * treats them: identity and descriptive fields replaced by the sentinel,
 * custom XML parts removed.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */
final class OoxmlCommonParts {

	/**
	 * The Dublin Core namespace.
	 */
	private const NS_DC = 'http://purl.org/dc/elements/1.1/';

	/**
	 * The OPC core-properties namespace.
	 */
	private const NS_CP = 'http://schemas.openxmlformats.org/package/2006/metadata/core-properties';

	/**
	 * The extended (app) properties namespace.
	 */
	private const NS_APP = 'http://schemas.openxmlformats.org/officeDocument/2006/extended-properties';

	/**
	 * The custom properties namespace.
	 */
	private const NS_CUSTOM = 'http://schemas.openxmlformats.org/officeDocument/2006/custom-properties';

	/**
	 * The identity fields per package part, replaced by the sentinel.
	 *
	 * @var array<string, list<array{0: string, 1: string}>>
	 */
	private const IDENTITY_FIELDS = [
		'docProps/core.xml' => [
			[self::NS_DC, 'creator'],
			[self::NS_CP, 'lastModifiedBy'],
			[self::NS_CP, 'category'],
			[self::NS_CP, 'contentStatus'],
		],
		'docProps/app.xml' => [[self::NS_APP, 'Company'], [self::NS_APP, 'Manager']],
	];

	/**
	 * The descriptive fields per package part, masked with the run's map.
	 *
	 * @var array<string, list<array{0: string, 1: string}>>
	 */
	private const DESCRIPTIVE_FIELDS = [
		'docProps/core.xml' => [
			[self::NS_DC, 'title'],
			[self::NS_DC, 'subject'],
			[self::NS_CP, 'keywords'],
			[self::NS_DC, 'description'],
		],
	];

	/**
	 * Constructor.
	 *
	 * @param OfficePartSurgery $surgery The shared scrub steps, with the sentinel.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	public function __construct(
		private readonly OfficePartSurgery $surgery,
	) {
	}//end __construct()

	/**
	 * Scrub `docProps/core.xml`, `docProps/app.xml` and `docProps/custom.xml`:
	 * identity fields to the sentinel; title, subject, keywords, description
	 * and text custom properties masked with the run's map (or to the
	 * sentinel when the run does not mask), other custom properties removed
	 * and named.
	 *
	 * @param OoxmlPackage $package The package.
	 * @param MetadataMask $mask    The run's substitution map.
	 *
	 * @return int The number of fields scrubbed.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
	 */
	public function scrubMetadata(OoxmlPackage $package, MetadataMask $mask): int {
		return ($this->scrubPropertyParts(package: $package, mask: $mask) + $this->scrubCustomPart(package: $package, mask: $mask));
	}//end scrubMetadata()

	/**
	 * Scrub the identity fields of `docProps/core.xml` and `docProps/app.xml`, and mask the descriptive ones.
	 *
	 * @param OoxmlPackage $package The package.
	 * @param MetadataMask $mask    The run's substitution map.
	 *
	 * @return int The number of fields scrubbed.
	 */
	private function scrubPropertyParts(OoxmlPackage $package, MetadataMask $mask): int {
		$count = 0;
		foreach (self::IDENTITY_FIELDS as $name => $fields) {
			$dom = $package->dom(name: $name);
			if ($dom === null) {
				continue;
			}

			$count += $this->surgery->scrubElements(dom: $dom, fields: $fields);
			$count += $this->surgery->maskElements(dom: $dom, fields: (self::DESCRIPTIVE_FIELDS[$name] ?? []), mask: $mask);
			$package->putDom(name: $name, dom: $dom);
		}

		return $count;
	}//end scrubPropertyParts()

	/**
	 * Scrub `docProps/custom.xml` when the package has it.
	 *
	 * @param OoxmlPackage $package The package.
	 * @param MetadataMask $mask    The run's substitution map.
	 *
	 * @return int The number of properties changed or removed.
	 */
	private function scrubCustomPart(OoxmlPackage $package, MetadataMask $mask): int {
		$custom = $package->dom(name: 'docProps/custom.xml');
		if ($custom === null) {
			return 0;
		}

		$count = $this->scrubCustomProperties(custom: $custom, mask: $mask);
		$package->putDom(name: 'docProps/custom.xml', dom: $custom);

		return $count;
	}//end scrubCustomPart()

	/**
	 * The custom properties: every value to the sentinel for a plain run,
	 * masked or removed and named for a masking run.
	 *
	 * @param DOMDocument $custom The custom properties part.
	 * @param MetadataMask $mask   The run's substitution map.
	 *
	 * @return int The number of properties changed or removed.
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-a-value-inside-a-metadata-field-is-masked-and-unmaskable-fields-are-named-req-rrs-004
	 */
	private function scrubCustomProperties(DOMDocument $custom, MetadataMask $mask): int {
		if ($mask->isActive() === true) {
			return $this->surgery->maskOoxmlCustomProperties(dom: $custom, mask: $mask);
		}

		return $this->surgery->scrubNodes(nodes: $custom->getElementsByTagNameNS(self::NS_CUSTOM, 'property'));
	}//end scrubCustomProperties()

	/**
	 * Remove every custom XML part, with whatever points to it.
	 *
	 * @param OoxmlPackage $package The package.
	 *
	 * @return int The number of custom XML items removed (their properties parts not counted).
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	public function removeCustomXml(OoxmlPackage $package): int {
		$items = $package->names(pattern: '#^customXml/item\d+\.xml$#');
		$this->removeRelationshipsTo(package: $package, targets: $package->names(pattern: '#^customXml/[^/]+\.xml$#'));
		foreach ($package->names(pattern: '#^customXml/#') as $name) {
			$package->removeTree(name: $name);
		}

		return count($items);
	}//end removeCustomXml()

	/**
	 * Drop, from every relationships file, the relationships pointing at the given parts.
	 *
	 * @param OoxmlPackage       $package The package.
	 * @param array<int, string> $targets The part names.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
	 */
	public function removeRelationshipsTo(OoxmlPackage $package, array $targets): void {
		if ($targets === []) {
			return;
		}

		foreach ($package->names(pattern: '#(^|/)_rels/[^/]*\.rels$#') as $relsName) {
			$source = self::sourcePart(relsName: $relsName);
			$ids    = [];
			foreach ($package->relationships(part: $source) as $relationship) {
				if (in_array($relationship['target'], $targets, true) === true) {
					$ids[] = $relationship['id'];
				}
			}

			$package->removeRelationships(part: $source, ids: $ids);
		}
	}//end removeRelationshipsTo()

	/**
	 * The part a relationships file belongs to: `word/_rels/document.xml.rels` to `word/document.xml`,
	 * the package root's `_rels/.rels` to the empty name.
	 *
	 * @param string $relsName The relationships file.
	 *
	 * @return string
	 */
	private static function sourcePart(string $relsName): string {
		$directory = dirname(dirname($relsName));
		$source    = substr(basename($relsName), 0, -strlen('.rels'));
		if ($directory === '.') {
			return $source;
		}

		return $directory . '/' . $source;
	}//end sourcePart()
}//end class
