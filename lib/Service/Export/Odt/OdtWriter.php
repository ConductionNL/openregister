<?php

/**
 * OpenRegister OdtWriter
 *
 * Writes an OpenDocument Text package from export or report HTML.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export\Odt
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/export-pdf-format/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export\Odt;

use DOMDocument;
use RuntimeException;
use ZipArchive;

/**
 * Writes an A4 ODT, landscape or portrait, with 1.2 cm margins, a "Page n / N"
 * footer, the house style's logo in the header and its fonts embedded when
 * there are, and the first heading as document title. An office server converts
 * the result to PDF.
 *
 * @spec openspec/specs/export-pdf-format/spec.md
 */
class OdtWriter implements OdtWriterInterface {

	/**
	 * Namespace declarations shared by every part.
	 */
	private const NAMESPACES = 'xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" '
		. 'xmlns:style="urn:oasis:names:tc:opendocument:xmlns:style:1.0" '
		. 'xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0" '
		. 'xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0" '
		. 'xmlns:fo="urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0" '
		. 'xmlns:dc="http://purl.org/dc/elements/1.1/" '
		. 'xmlns:meta="urn:oasis:names:tc:opendocument:xmlns:meta:1.0" '
		. 'xmlns:svg="urn:oasis:names:tc:opendocument:xmlns:svg-compatible:1.0" '
		. 'office:version="1.3"';

	/**
	 * The namespaces the header logo adds to the styles part, only when there is one.
	 */
	private const LOGO_NAMESPACES = ' xmlns:draw="urn:oasis:names:tc:opendocument:xmlns:drawing:1.0"'
		. ' xmlns:xlink="http://www.w3.org/1999/xlink"';

	/**
	 * The namespace an embedded font's file reference adds to a part, only when there is one.
	 */
	private const FONT_NAMESPACES = ' xmlns:xlink="http://www.w3.org/1999/xlink"';

	/**
	 * The font every style uses when the house style embeds none for its role.
	 */
	private const DEFAULT_FONT = 'Liberation Sans';

	/**
	 * The font-face names of the embedded fonts, per role.
	 */
	private const FONT_FACE_NAMES = [OdtFont::ROLE_HEADING => 'OR_HeadingFont', OdtFont::ROLE_BODY => 'OR_BodyFont'];

	/**
	 * The paragraph styles set in the heading font; every other style uses the body font.
	 */
	private const HEADING_STYLES = ['OR_H1', 'OR_H1_Break', 'OR_H2', 'OR_Headline'];

	/**
	 * Paragraph styles: name => [paragraph properties, text properties].
	 */
	private const PARAGRAPH_STYLES = [
		'OR_H1'       => ['fo:margin-bottom="0.15cm"', 'fo:font-size="14pt" fo:font-weight="bold"'],
		'OR_H1_Break' => ['fo:margin-bottom="0.15cm" fo:break-before="page"', 'fo:font-size="14pt" fo:font-weight="bold"'],
		'OR_H2'       => [
			'fo:margin-top="0.4cm" fo:margin-bottom="0.1cm" fo:keep-with-next="always"',
			'fo:font-size="10pt" fo:font-weight="bold" fo:color="#555555"',
		],
		'OR_Body'     => ['', 'fo:font-size="9pt"'],
		'OR_Meta'     => ['fo:margin-bottom="0.3cm"', 'fo:font-size="8pt" fo:color="#555555"'],
		'OR_Subtle'   => ['', 'fo:font-size="9pt" fo:color="#666666"'],
		'OR_Error'    => ['', 'fo:font-size="9pt" fo:color="#b30000"'],
		'OR_Headline' => ['', 'fo:font-size="24pt" fo:font-weight="bold"'],
		'OR_Cell'     => ['', 'fo:font-size="8pt"'],
		'OR_HeadCell' => ['', 'fo:font-size="8pt" fo:font-weight="bold" fo:color="#ffffff"'],
	];

	/**
	 * Table cell styles: name => background colour, or empty for none.
	 */
	private const CELL_STYLES = [
		'OR_TH'     => '#2c3e50',
		'OR_TD'     => '',
		'OR_TD_Alt' => '#f2f2f2',
	];

	/**
	 * The font every style uses; the office server falls back per script where it lacks glyphs.
	 */
	private const FONT_FACES = '<office:font-face-decls><style:font-face style:name="Liberation Sans"'
		. ' svg:font-family="&apos;Liberation Sans&apos;" style:font-family-generic="swiss"/></office:font-face-decls>';

	/**
	 * The table style.
	 */
	private const TABLE_STYLE = '<style:style style:name="OR_Table" style:family="table">'
		. '<style:table-properties style:rel-width="100%" table:align="margins" fo:margin-bottom="0.3cm"/></style:style>';

	/**
	 * Write the ODT for an HTML document.
	 *
	 * @param string             $html       Export section or report HTML.
	 * @param bool               $landscape  Landscape A4 when true, portrait A4 otherwise.
	 * @param OdtHouseStyle|null $houseStyle The organisation's house style, or null for the plain layout.
	 *
	 * @return string The ODT bytes.
	 *
	 * @throws RuntimeException When the package cannot be written.
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	#[\Override]
	public function fromHtml(string $html, bool $landscape, ?OdtHouseStyle $houseStyle = null): string {
		$converter = new HtmlToOdt();
		$text = $converter->convert(html: $html);
		$title = $converter->title();
		if ($title === '') {
			$title = 'Document';
		}

		$parts = [
			'content.xml' => $this->contentPart(text: $text, houseStyle: $houseStyle),
			'styles.xml' => $this->styles(landscape: $landscape, houseStyle: $houseStyle),
			'meta.xml' => $this->metaPart(title: $title),
			'META-INF/manifest.xml' => $this->manifestPart(houseStyle: $houseStyle),
		];

		return $this->package(parts: $parts + ($houseStyle?->packageParts() ?? []));
	}//end fromHtml()

	/**
	 * The content part: the converted text under the document's styles.
	 *
	 * @param \DOMNode           $text       The converted body text.
	 * @param OdtHouseStyle|null $houseStyle The house style, or null.
	 *
	 * @return string
	 */
	private function contentPart(\DOMNode $text, ?OdtHouseStyle $houseStyle): string {
		// The elements were built detached, so each carries its own namespace
		// declarations; reloading with NSCLEAN keeps only the root's.
		$content = new DOMDocument();
		$content->loadXML(
			'<?xml version="1.0" encoding="UTF-8"?><office:document-content ' . $this->namespaces(houseStyle: $houseStyle, logo: false) . '>'
			. $this->fontFaces(houseStyle: $houseStyle) . $this->contentStyles(houseStyle: $houseStyle)
			. '<office:body>' . $text->ownerDocument->saveXML($text) . '</office:body></office:document-content>',
			(LIBXML_NSCLEAN | LIBXML_NONET | LIBXML_PARSEHUGE)
		);

		return (string) $content->saveXML();
	}//end contentPart()

	/**
	 * The meta part: the document title and generator.
	 *
	 * @param string $title The document title.
	 *
	 * @return string
	 */
	private function metaPart(string $title): string {
		return '<?xml version="1.0" encoding="UTF-8"?><office:document-meta ' . self::NAMESPACES . '><office:meta>'
			. '<dc:title>' . htmlspecialchars($title, (ENT_XML1 | ENT_QUOTES), 'UTF-8') . '</dc:title>'
			. '<meta:generator>OpenRegister</meta:generator></office:meta></office:document-meta>';
	}//end metaPart()

	/**
	 * The package manifest: the fixed parts plus the logo and fonts a house style adds.
	 *
	 * @param OdtHouseStyle|null $houseStyle The house style, or null.
	 *
	 * @return string
	 */
	private function manifestPart(?OdtHouseStyle $houseStyle): string {
		return '<?xml version="1.0" encoding="UTF-8"?>'
			. '<manifest:manifest xmlns:manifest="urn:oasis:names:tc:opendocument:xmlns:manifest:1.0" manifest:version="1.3">'
			. '<manifest:file-entry manifest:full-path="/" manifest:version="1.3"'
			. ' manifest:media-type="application/vnd.oasis.opendocument.text"/>'
			. '<manifest:file-entry manifest:full-path="content.xml" manifest:media-type="text/xml"/>'
			. '<manifest:file-entry manifest:full-path="styles.xml" manifest:media-type="text/xml"/>'
			. '<manifest:file-entry manifest:full-path="meta.xml" manifest:media-type="text/xml"/>'
			. $this->logoManifestEntry(logo: $houseStyle?->logo)
			. $this->fontManifestEntries(houseStyle: $houseStyle)
			. '</manifest:manifest>';
	}//end manifestPart()

	/**
	 * The automatic styles of the content part, used by {@see HtmlToOdt} and {@see OdtTableBuilder}.
	 *
	 * A house style recolours the table header: its background and its text.
	 * Without one every style is the plain layout's.
	 *
	 * @param OdtHouseStyle|null $houseStyle The house style, or null.
	 *
	 * @return string
	 */
	private function contentStyles(?OdtHouseStyle $houseStyle): string {
		$paragraphStyles = self::PARAGRAPH_STYLES;
		$cellStyles = self::CELL_STYLES;
		if ($houseStyle?->headText !== null) {
			$paragraphStyles['OR_HeadCell'][1] = 'fo:font-size="8pt" fo:font-weight="bold" fo:color="' . $houseStyle->headText . '"';
		}

		if ($houseStyle?->headBackground !== null) {
			$cellStyles['OR_TH'] = $houseStyle->headBackground;
		}

		return '<office:automatic-styles>' . self::TABLE_STYLE
			. $this->paragraphStylesXml(paragraphStyles: $paragraphStyles, houseStyle: $houseStyle)
			. self::cellStylesXml(cellStyles: $cellStyles)
			. '</office:automatic-styles>';
	}//end contentStyles()

	/**
	 * The paragraph styles, each in the house style's body or heading font.
	 *
	 * @param array<string, array{0: string, 1: string}> $paragraphStyles Paragraph and text properties per style name.
	 * @param OdtHouseStyle|null                         $houseStyle      The house style, or null.
	 *
	 * @return string
	 */
	private function paragraphStylesXml(array $paragraphStyles, ?OdtHouseStyle $houseStyle): string {
		$xml = '';
		foreach ($paragraphStyles as $name => [$paragraph, $text]) {
			$role = OdtFont::ROLE_BODY;
			if (in_array($name, self::HEADING_STYLES, true) === true) {
				$role = OdtFont::ROLE_HEADING;
			}

			$xml .= '<style:style style:name="' . $name . '" style:family="paragraph">'
				. '<style:paragraph-properties ' . $paragraph . '/><style:text-properties style:font-name="'
				. $this->fontName(houseStyle: $houseStyle, role: $role) . '" ' . $text . '/></style:style>';
		}

		return $xml;
	}//end paragraphStylesXml()

	/**
	 * The table-cell styles, filled when a style names a background.
	 *
	 * @param array<string, string> $cellStyles Background colour per style name, empty for none.
	 *
	 * @return string
	 */
	private static function cellStylesXml(array $cellStyles): string {
		$xml = '';
		foreach ($cellStyles as $name => $background) {
			$fill = '';
			if ($background !== '') {
				$fill = ' fo:background-color="' . $background . '"';
			}

			$xml .= '<style:style style:name="' . $name . '" style:family="table-cell">'
				. '<style:table-cell-properties' . $fill . ' fo:border="0.25pt solid #cccccc" fo:padding="0.1cm"/></style:style>';
		}

		return $xml;
	}//end cellStylesXml()

	/**
	 * The styles part: default font, A4 page layout and the page-number footer.
	 *
	 * A house style's footer lines are printed on every page above the page number,
	 * and its logo in the header of every page.
	 *
	 * @param bool               $landscape  Landscape or portrait.
	 * @param OdtHouseStyle|null $houseStyle The house style, or null.
	 *
	 * @return string
	 */
	private function styles(bool $landscape, ?OdtHouseStyle $houseStyle): string {
		$footerLines = $this->footerLinesXml(houseStyle: $houseStyle);
		$logo = $houseStyle?->logo;

		return '<?xml version="1.0" encoding="UTF-8"?><office:document-styles ' . $this->namespaces(houseStyle: $houseStyle, logo: ($logo !== null)) . '>'
			. $this->fontFaces(houseStyle: $houseStyle)
			. $this->officeStyles(houseStyle: $houseStyle, footerLines: ($footerLines !== ''))
			. $this->pageLayoutStyles(landscape: $landscape, logo: $logo)
			. $this->masterStyles(footerLines: $footerLines, logo: $logo)
			. '</office:document-styles>';
	}//end styles()

	/**
	 * The office:styles element: default font, the standard paragraph and the footer styles.
	 *
	 * @param OdtHouseStyle|null $houseStyle  The house style, or null.
	 * @param bool               $footerLines Whether the house style prints footer lines.
	 *
	 * @return string
	 */
	private function officeStyles(?OdtHouseStyle $houseStyle, bool $footerLines): string {
		return '<office:styles>'
			. '<style:default-style style:family="paragraph">'
			. '<style:text-properties style:font-name="' . $this->fontName(houseStyle: $houseStyle, role: OdtFont::ROLE_BODY)
			. '" fo:font-size="9pt" fo:color="#1a1a1a"/></style:default-style>'
			. '<style:style style:name="Standard" style:family="paragraph"/>'
			. '<style:style style:name="OR_Footer" style:family="paragraph"><style:paragraph-properties fo:text-align="end"/>'
			. '<style:text-properties fo:font-size="8pt" fo:color="#4d4d4d"/></style:style>'
			. $this->footerLineStyle(used: $footerLines)
			. '</office:styles>';
	}//end officeStyles()

	/**
	 * The office:automatic-styles element: the A4 page layout with its header and footer.
	 *
	 * @param bool         $landscape Landscape or portrait.
	 * @param OdtLogo|null $logo      The house style's logo, or null.
	 *
	 * @return string
	 */
	private function pageLayoutStyles(bool $landscape, ?OdtLogo $logo): string {
		return '<office:automatic-styles><style:page-layout style:name="OR_Page"><style:page-layout-properties ' . $this->pageSize(landscape: $landscape)
			. ' fo:margin-top="1.2cm" fo:margin-bottom="0.8cm" fo:margin-left="1.2cm" fo:margin-right="1.2cm"/>'
			. $this->headerStyle(logo: $logo)
			. '<style:footer-style><style:header-footer-properties fo:min-height="0.4cm" fo:margin-top="0.2cm"/></style:footer-style>'
			. '</style:page-layout></office:automatic-styles>';
	}//end pageLayoutStyles()

	/**
	 * The office:master-styles element: the page header and the footer with the page number.
	 *
	 * @param string       $footerLines The house style's footer lines as paragraphs, or ''.
	 * @param OdtLogo|null $logo        The house style's logo, or null.
	 *
	 * @return string
	 */
	private function masterStyles(string $footerLines, ?OdtLogo $logo): string {
		return '<office:master-styles><style:master-page style:name="Standard" style:page-layout-name="OR_Page">'
			. $this->header(logo: $logo)
			. '<style:footer>' . $footerLines . '<text:p text:style-name="OR_Footer">'
			. 'Page <text:page-number text:select-page="current"/> / <text:page-count/></text:p></style:footer>'
			. '</style:master-page></office:master-styles>';
	}//end masterStyles()

	/**
	 * The house style's footer lines as paragraphs, empty without any.
	 *
	 * @param OdtHouseStyle|null $houseStyle The house style, or null.
	 *
	 * @return string
	 */
	private function footerLinesXml(?OdtHouseStyle $houseStyle): string {
		$footerLines = '';
		$lines = [];
		if ($houseStyle !== null) {
			$lines = $houseStyle->footerLines;
		}

		foreach ($lines as $line) {
			$footerLines .= '<text:p text:style-name="OR_FooterLine">'
				. htmlspecialchars($line, (ENT_XML1 | ENT_QUOTES), 'UTF-8') . '</text:p>';
		}

		return $footerLines;
	}//end footerLinesXml()

	/**
	 * The A4 page size attributes for the orientation.
	 *
	 * @param bool $landscape Landscape or portrait.
	 *
	 * @return string
	 */
	private function pageSize(bool $landscape): string {
		if ($landscape === true) {
			return 'fo:page-width="29.7cm" fo:page-height="21cm" style:print-orientation="landscape"';
		}

		return 'fo:page-width="21cm" fo:page-height="29.7cm" style:print-orientation="portrait"';
	}//end pageSize()

	/**
	 * The namespace declarations of a part: the plain ones, plus the logo's and the fonts' when they are used.
	 *
	 * @param OdtHouseStyle|null $houseStyle The house style, or null.
	 * @param bool               $logo       Whether the part draws the logo.
	 *
	 * @return string
	 */
	private function namespaces(?OdtHouseStyle $houseStyle, bool $logo): string {
		$namespaces = self::NAMESPACES;
		if ($logo === true) {
			$namespaces .= self::LOGO_NAMESPACES;
		} else if (($houseStyle?->fonts() ?? []) !== []) {
			$namespaces .= self::FONT_NAMESPACES;
		}

		return $namespaces;
	}//end namespaces()

	/**
	 * The font-face declarations: the default font, plus one per embedded font with its package file.
	 *
	 * @param OdtHouseStyle|null $houseStyle The house style, or null.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	private function fontFaces(?OdtHouseStyle $houseStyle): string {
		$fonts = ($houseStyle?->fonts() ?? []);
		if ($fonts === []) {
			return self::FONT_FACES;
		}

		$faces = '';
		foreach ($fonts as $font) {
			$family = htmlspecialchars($font->family, (ENT_XML1 | ENT_QUOTES), 'UTF-8');
			$faces .= '<style:font-face style:name="' . self::FONT_FACE_NAMES[$font->role] . '" svg:font-family="&apos;' . $family . '&apos;">'
				. '<svg:font-face-src><svg:font-face-uri xlink:href="' . $font->packagePath() . '" xlink:type="simple">'
				. '<svg:font-face-format svg:string="' . $font->format . '"/></svg:font-face-uri></svg:font-face-src></style:font-face>';
		}

		return str_replace('</office:font-face-decls>', $faces . '</office:font-face-decls>', self::FONT_FACES);
	}//end fontFaces()

	/**
	 * The font-face a role's styles name: the embedded font of that role, or the default font.
	 *
	 * @param OdtHouseStyle|null $houseStyle The house style, or null.
	 * @param string             $role       `heading` or `body`.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
	 */
	private function fontName(?OdtHouseStyle $houseStyle, string $role): string {
		$font = $houseStyle?->bodyFont;
		if ($role === OdtFont::ROLE_HEADING) {
			$font = $houseStyle?->headingFont;
		}

		if ($font === null) {
			return self::DEFAULT_FONT;
		}

		return self::FONT_FACE_NAMES[$role];
	}//end fontName()

	/**
	 * The manifest entries of the embedded fonts, only when there are any.
	 *
	 * @param OdtHouseStyle|null $houseStyle The house style, or null.
	 *
	 * @return string
	 */
	private function fontManifestEntries(?OdtHouseStyle $houseStyle): string {
		$entries = '';
		foreach (($houseStyle?->fonts() ?? []) as $font) {
			$entries .= '<manifest:file-entry manifest:full-path="' . $font->packagePath() . '" manifest:media-type="' . $font->mediaType() . '"/>';
		}

		return $entries;
	}//end fontManifestEntries()

	/**
	 * The header area of the page layout, only when a logo is printed.
	 *
	 * @param OdtLogo|null $logo The logo, or null.
	 *
	 * @return string
	 */
	private function headerStyle(?OdtLogo $logo): string {
		if ($logo === null) {
			return '';
		}

		return '<style:header-style><style:header-footer-properties fo:min-height="0cm" fo:margin-bottom="0.3cm"/></style:header-style>';
	}//end headerStyle()

	/**
	 * The page header with the logo at the left, only when there is one.
	 *
	 * @param OdtLogo|null $logo The logo, or null.
	 *
	 * @return string
	 */
	private function header(?OdtLogo $logo): string {
		if ($logo === null) {
			return '';
		}

		return '<style:header><text:p text:style-name="Standard">'
			. '<draw:frame draw:name="Logo" text:anchor-type="as-char" draw:z-index="0"'
			. ' svg:width="' . sprintf('%.3F', $logo->widthCm) . 'cm" svg:height="' . sprintf('%.3F', $logo->heightCm) . 'cm">'
			. '<draw:image xlink:href="' . $logo->packagePath() . '" xlink:type="simple" xlink:show="embed" xlink:actuate="onLoad"'
			. ' draw:mime-type="' . $logo->mime . '"/></draw:frame></text:p></style:header>';
	}//end header()

	/**
	 * The manifest entry of the logo, only when there is one.
	 *
	 * @param OdtLogo|null $logo The logo, or null.
	 *
	 * @return string
	 */
	private function logoManifestEntry(?OdtLogo $logo): string {
		if ($logo === null) {
			return '';
		}

		return '<manifest:file-entry manifest:full-path="' . $logo->packagePath() . '" manifest:media-type="' . $logo->mime . '"/>';
	}//end logoManifestEntry()

	/**
	 * The paragraph style of a house-style footer line, only when one is printed.
	 *
	 * @param bool $used Whether the footer carries house-style lines.
	 *
	 * @return string
	 */
	private function footerLineStyle(bool $used): string {
		if ($used === false) {
			return '';
		}

		return '<style:style style:name="OR_FooterLine" style:family="paragraph"><style:paragraph-properties fo:text-align="start"/>'
			. '<style:text-properties fo:font-size="8pt" fo:color="#4d4d4d"/></style:style>';
	}//end footerLineStyle()

	/**
	 * Zip the parts, with the uncompressed `mimetype` entry first.
	 *
	 * @param array<string, string> $parts Part name => XML.
	 *
	 * @return string The package bytes.
	 *
	 * @throws RuntimeException When the package cannot be written.
	 */
	private function package(array $parts): string {
		$path = tempnam(sys_get_temp_dir(), 'openregister_odt_');
		$zip = new ZipArchive();
		if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
			throw new RuntimeException('Could not create the ODT package');
		}

		$this->writeParts(zip: $zip, parts: $parts);
		$bytes = (string) file_get_contents($path);
		// NOSEMGREP: php.lang.security.unlink-use.unlink-use -- The path is the tempnam() file this method created.
		unlink($path);

		return $bytes;
	}//end package()

	/**
	 * Write the uncompressed `mimetype` entry first, then every part, and close the archive.
	 *
	 * @param ZipArchive            $zip   The open archive.
	 * @param array<string, string> $parts Part name => XML.
	 *
	 * @return void
	 */
	private function writeParts(ZipArchive $zip, array $parts): void {
		$zip->addFromString('mimetype', 'application/vnd.oasis.opendocument.text');
		$zip->setCompressionName('mimetype', ZipArchive::CM_STORE);
		foreach ($parts as $name => $xml) {
			$zip->addFromString($name, $xml);
		}

		$zip->close();
	}//end writeParts()
}//end class
