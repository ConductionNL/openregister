<?php

/**
 * XmpNamespaceStripper
 *
 * Replaces the element bodies of the dc:*, xmp:* and pdf:* namespaces in an
 * XMP packet with a sentinel, leaving custom namespaces (Conduction-internal
 * workflow metadata, government-template tags) untouched. Pure string work
 * on a packet already read from the PDF's /Metadata stream.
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
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File\Pdf;

/**
 * Strips the PII-bearing XMP namespaces from a packet.
 *
 * @spec openspec/specs/pdf-anonymisation/spec.md
 */
final class XmpNamespaceStripper {

	/**
	 * XMP namespace prefixes whose elements MUST be stripped.
	 *
	 * @var string[]
	 */
	private const NAMESPACES_TO_STRIP = [
		'dc',
		'xmp',
		'pdf',
	];

	/**
	 * Constructor.
	 *
	 * @param string $sentinel The text a stripped element's body becomes.
	 */
	public function __construct(
		private readonly string $sentinel,
	) {
	}//end __construct()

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
	 *
	 * @spec openspec/specs/pdf-anonymisation/spec.md
	 */
	public function strip(string $xmp): string {
		$stripped = $xmp;
		foreach (self::NAMESPACES_TO_STRIP as $prefix) {
			$stripped = $this->stripNamespace(xmp: $stripped, namespacePrefix: $prefix);
			if ($stripped === null) {
				// PCRE failure — fall back to the original. The /Info
				// strip above already removed the bulk of PII; XMP
				// stripping is a defence-in-depth measure.
				return $xmp;
			}
		}

		return $stripped;
	}//end strip()

	/**
	 * Replace the element bodies of one XMP namespace with the sentinel.
	 *
	 * @param string $xmp             The XMP packet.
	 * @param string $namespacePrefix The namespace prefix.
	 *
	 * @return string|null The packet, or null on a PCRE failure.
	 */
	private function stripNamespace(string $xmp, string $namespacePrefix): ?string {
		// Self-closing tags: `<dc:foo/>` — leave as-is (no body to strip).
		// Open-close pair: `<dc:foo>...</dc:foo>` — replace inner text.
		$quoted  = preg_quote($namespacePrefix, '#');
		$pattern = sprintf('#<%s:([A-Za-z][A-Za-z0-9_-]*)([^/>]*)>.*?</%s:\1>#s', $quoted, $quoted);
		$body    = htmlspecialchars($this->sentinel, ENT_XML1, 'UTF-8');

		return preg_replace(pattern: $pattern, replacement: '<' . $namespacePrefix . ':\1\2>' . $body . '</' . $namespacePrefix . ':\1>', subject: $xmp);
	}//end stripNamespace()
}//end class
