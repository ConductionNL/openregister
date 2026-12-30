<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer;

use DOMDocument;
use OCA\OpenRegister\Exception\SanitizationException;
use OCA\OpenRegister\Files\Service\File\Sanitizer\FieldsInPart;
use OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask;
use OCA\OpenRegister\Files\Service\File\Sanitizer\OfficePartSurgery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The DOM operations the office sanitizers share, on real XML.
 *
 * Scrubbing replaces non-blank text with the sentinel; masking substitutes only the masked
 * parts; custom properties that hold anything but text cannot be masked, so they are removed
 * and reported (under an active mask) or left (without one).
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OfficePartSurgery::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask::class)]
#[UsesClass(\OCA\OpenRegister\Exception\SanitizationException::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\FieldsInPart::class)]
class OfficePartSurgeryTest extends TestCase {

	private const NS_DC     = 'http://purl.org/dc/elements/1.1/';
	private const NS_CUSTOM = 'http://schemas.openxmlformats.org/officeDocument/2006/custom-properties';
	private const NS_VT     = 'http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes';

	private const CORE = '<cp:coreProperties xmlns:cp="urn:cp" xmlns:dc="http://purl.org/dc/elements/1.1/">'
		. '<dc:creator>Anna Bakker</dc:creator><dc:title>  </dc:title><dc:subject>Anna haar dossier</dc:subject>'
		. '<dc:creator>Piet</dc:creator></cp:coreProperties>';

	public function testLoadXmlKeepsWhitespaceAndRefusesBrokenXml(): void {
		$surgery = new OfficePartSurgery('[x]');
		$dom     = $surgery->loadXml('<a> <b/> </a>', 'broken');
		$this->assertSame('<a> <b/> </a>', $dom->saveXML($dom->documentElement));

		$previous = libxml_use_internal_errors(true);
		try {
			$surgery->loadXml('<a><b></a>', 'core.xml is not XML');
			$this->fail('Broken XML was accepted.');
		} catch (SanitizationException $e) {
			$this->assertSame(SanitizationException::REASON_CORRUPT_ZIP, $e->getReason());
			$this->assertSame('core.xml is not XML', $e->getMessage());
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors($previous);
		}
	}

	public function testScrubReplacesNonBlankTextAndCountsIt(): void {
		$surgery = new OfficePartSurgery('[verwijderd]');
		$dom     = $surgery->loadXml(self::CORE, 'x');

		$count = $surgery->scrubElements($dom, [[self::NS_DC, 'creator'], [self::NS_DC, 'title'], [self::NS_DC, 'description']]);

		$this->assertSame(2, $count);
		$this->assertSame(['[verwijderd]', '[verwijderd]'], $this->texts($dom, 'creator'));
		$this->assertSame(['  '], $this->texts($dom, 'title'));
		$this->assertSame(['Anna haar dossier'], $this->texts($dom, 'subject'));
	}

	public function testMaskSubstitutesOnlyTheMaskedPartsAndCountsChangedNodes(): void {
		$surgery = new OfficePartSurgery('[verwijderd]');
		$dom     = $surgery->loadXml(self::CORE, 'x');
		$mask    = new MetadataMask(['Anna' => '[naam]']);

		$count = $surgery->maskElements(new FieldsInPart($dom, [[self::NS_DC, 'creator'], [self::NS_DC, 'subject']]), $mask);

		$this->assertSame(2, $count);
		$this->assertSame(['[naam] Bakker', 'Piet'], $this->texts($dom, 'creator'));
		$this->assertSame(['[naam] haar dossier'], $this->texts($dom, 'subject'));
	}

	public function testAnInactiveMaskScrubsInstead(): void {
		$surgery = new OfficePartSurgery('[x]');
		$dom     = $surgery->loadXml(self::CORE, 'x');

		$this->assertSame(2, $surgery->maskElements(new FieldsInPart($dom, [[self::NS_DC, 'creator']]), MetadataMask::none()));
		$this->assertSame(['[x]', '[x]'], $this->texts($dom, 'creator'));

		$nodes = $dom->getElementsByTagNameNS(self::NS_DC, 'subject');
		$this->assertSame(1, $surgery->maskNodes($nodes, MetadataMask::none()));
		$this->assertSame(['[x]'], $this->texts($dom, 'subject'));
	}

	public function testUnwrapLiftsChildrenInPlace(): void {
		$surgery = new OfficePartSurgery('[x]');
		$dom     = $surgery->loadXml('<p>a<ins><r>b</r><r>c</r></ins>d</p>', 'x');

		$surgery->unwrap($dom->getElementsByTagName('ins')->item(0));
		$this->assertSame('<p>a<r>b</r><r>c</r>d</p>', $dom->saveXML($dom->documentElement));

		$orphan = $dom->createElement('loose');
		$surgery->unwrap($orphan);
		$this->assertNull($orphan->parentNode);
	}

	public function testCustomPropertiesAreMaskedOrRemovedAndReported(): void {
		$surgery = new OfficePartSurgery('[x]');
		$dom     = $surgery->loadXml($this->customXml(), 'x');
		$mask    = new MetadataMask(['Anna' => '[naam]']);

		$count = $surgery->maskOoxmlCustomProperties($dom, $mask);

		$this->assertSame(2, $count);
		$this->assertSame(['Behandelaar', 'Empty', 'Plain'], $this->propertyNames($dom));
		$this->assertSame('[naam] Bakker', $this->propertyText($dom, 'Behandelaar'));
		$this->assertSame('Geen naam', $this->propertyText($dom, 'Plain'));
		$this->assertSame([['field' => 'Zaaknummer', 'reason' => 'not a text value (vt:i4)']], $mask->unmaskable());
	}

	public function testWithoutAMaskCustomTextIsScrubbedAndOtherValuesAreLeft(): void {
		$surgery = new OfficePartSurgery('[x]');
		$dom     = $surgery->loadXml($this->customXml(), 'x');
		$mask    = MetadataMask::none();

		$count = $surgery->maskOoxmlCustomProperties($dom, $mask);

		$this->assertSame(2, $count);
		$this->assertSame(['Behandelaar', 'Zaaknummer', 'Empty', 'Plain'], $this->propertyNames($dom));
		$this->assertSame('[x]', $this->propertyText($dom, 'Behandelaar'));
		$this->assertSame([], $mask->unmaskable());
	}

	public function testAPropertyMixingTextWithOtherValuesOrForeignTypesIsRemovedNamingItsFirstValue(): void {
		$surgery = new OfficePartSurgery('[x]');
		$xml     = '<Properties xmlns="' . self::NS_CUSTOM . '" xmlns:vt="' . self::NS_VT . '" xmlns:o="urn:other">'
			. '<property name="Mixed"><vt:lpwstr>Anna</vt:lpwstr><vt:bool>true</vt:bool></property>'
			. '<property name="Foreign"><o:lpwstr>Anna</o:lpwstr></property>'
			. '</Properties>';
		$dom  = $surgery->loadXml($xml, 'x');
		$mask = new MetadataMask(['Anna' => '[naam]']);

		$this->assertSame(2, $surgery->maskOoxmlCustomProperties($dom, $mask));
		$this->assertSame([], $this->propertyNames($dom));
		$this->assertSame(
			[
				['field' => 'Mixed', 'reason' => 'not a text value (vt:lpwstr)'],
				['field' => 'Foreign', 'reason' => 'not a text value (vt:lpwstr)'],
			],
			$mask->unmaskable()
		);
	}

	public function testCopyToDestination(): void {
		$surgery = new OfficePartSurgery('[x]');
		$dir     = sys_get_temp_dir() . '/ops-' . bin2hex(random_bytes(4));
		mkdir($dir);
		file_put_contents("$dir/a.docx", 'payload');

		$surgery->copyToDestination("$dir/a.docx", "$dir/a.docx");
		$surgery->copyToDestination("$dir/a.docx", "$dir/b.docx");
		$this->assertSame('payload', file_get_contents("$dir/b.docx"));

		try {
			@$surgery->copyToDestination("$dir/missing.docx", "$dir/c.docx");
			$this->fail('A missing source was copied.');
		} catch (SanitizationException $e) {
			$this->assertSame(SanitizationException::REASON_INTERNAL, $e->getReason());
			$this->assertSame('Could not copy source document to destination', $e->getMessage());
		} finally {
			array_map('unlink', glob("$dir/*"));
			rmdir($dir);
		}
	}

	/**
	 * A custom-properties part: a text value, a number, an empty property and an lpstr.
	 *
	 * @return string The XML.
	 */
	private function customXml(): string {
		return '<Properties xmlns="' . self::NS_CUSTOM . '" xmlns:vt="' . self::NS_VT . '">'
			. '<property name="Behandelaar"><vt:lpwstr>Anna Bakker</vt:lpwstr></property>'
			. '<property name="Zaaknummer"><vt:i4>42</vt:i4></property>'
			. '<property name="Empty"/>'
			. '<property name="Plain"><vt:lpstr>Geen naam</vt:lpstr></property>'
			. '</Properties>';
	}

	/**
	 * Text of every dc element with the given local name.
	 *
	 * @param DOMDocument $dom   The document.
	 * @param string      $local The local name.
	 *
	 * @return array<int, string>
	 */
	private function texts(DOMDocument $dom, string $local): array {
		return array_map(static fn ($node): string => $node->textContent, iterator_to_array($dom->getElementsByTagNameNS(self::NS_DC, $local)));
	}

	/**
	 * Names of the custom properties left.
	 *
	 * @param DOMDocument $dom The document.
	 *
	 * @return array<int, string>
	 */
	private function propertyNames(DOMDocument $dom): array {
		return array_map(
			static fn ($node): string => $node->getAttribute('name'),
			iterator_to_array($dom->getElementsByTagNameNS(self::NS_CUSTOM, 'property'))
		);
	}

	/**
	 * The text of one custom property.
	 *
	 * @param DOMDocument $dom  The document.
	 * @param string      $name The property name.
	 *
	 * @return string
	 */
	private function propertyText(DOMDocument $dom, string $name): string {
		foreach ($dom->getElementsByTagNameNS(self::NS_CUSTOM, 'property') as $node) {
			if ($node->getAttribute('name') === $name) {
				return $node->textContent;
			}
		}

		return '';
	}
}
