<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Sanitizer;

use OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask;
use OCA\OpenRegister\Files\Service\File\Sanitizer\OfficePartSurgery;
use OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlCommonParts;
use OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackage;
use OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPartNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The metadata and customXml handling DOCX, XLSX and PPTX share, on an in-memory package.
 *
 * Identity fields are always scrubbed; descriptive core fields are masked (or scrubbed
 * without a mask); custom properties follow the mask; customXml goes with every relationship
 * pointing at it, the package root's own `_rels/.rels` included.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlCommonParts::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPackage::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OoxmlPartNames::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\OfficePartSurgery::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask::class)]
class OoxmlCommonPartsTest extends TestCase {

	private const NS_RELS = 'http://schemas.openxmlformats.org/package/2006/relationships';

	private const CORE = '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties"'
		. ' xmlns:dc="http://purl.org/dc/elements/1.1/">'
		. '<dc:creator>Anna Bakker</dc:creator><cp:lastModifiedBy>Piet</cp:lastModifiedBy><cp:category></cp:category>'
		. '<dc:title>Besluit Anna</dc:title><dc:subject>Vergunning</dc:subject><dc:description>Voor Anna</dc:description>'
		. '</cp:coreProperties>';

	private const APP = '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties">'
		. '<Company>Gemeente</Company><Manager>Kees</Manager><Pages>3</Pages></Properties>';

	private const CUSTOM = '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/custom-properties"'
		. ' xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
		. '<property name="Behandelaar"><vt:lpwstr>Anna Bakker</vt:lpwstr></property>'
		. '<property name="Zaak"><vt:i4>7</vt:i4></property></Properties>';

	public function testMaskedMetadataScrubsIdentityAndMasksDescriptiveFields(): void {
		$package = $this->package(['docProps/core.xml' => self::CORE, 'docProps/app.xml' => self::APP, 'docProps/custom.xml' => self::CUSTOM]);
		$mask    = new MetadataMask(['Anna' => '[naam]']);

		$count = $this->parts()->scrubMetadata($package, $mask);

		$core = (string) $package->get('docProps/core.xml');
		$this->assertStringContainsString('<dc:creator>[x]</dc:creator>', $core);
		$this->assertStringContainsString('<cp:lastModifiedBy>[x]</cp:lastModifiedBy>', $core);
		$this->assertStringContainsString('<cp:category/>', $core);
		$this->assertStringContainsString('<dc:title>Besluit [naam]</dc:title>', $core);
		$this->assertStringContainsString('<dc:subject>Vergunning</dc:subject>', $core);
		$this->assertStringContainsString('<dc:description>Voor [naam]</dc:description>', $core);
		$app = (string) $package->get('docProps/app.xml');
		$this->assertStringContainsString('<Company>[x]</Company><Manager>[x]</Manager><Pages>3</Pages>', $app);
		$custom = (string) $package->get('docProps/custom.xml');
		$this->assertStringContainsString('<vt:lpwstr>[naam] Bakker</vt:lpwstr>', $custom);
		$this->assertStringNotContainsString('Zaak', $custom);
		$this->assertSame([['field' => 'Zaak', 'reason' => 'not a text value (vt:i4)']], $mask->unmaskable());
		// Two identity in core, two in app, two descriptive, one masked and one removed custom property.
		$this->assertSame(8, $count);
	}

	public function testWithoutAMaskEverythingNonBlankIsScrubbed(): void {
		$package = $this->package(['docProps/core.xml' => self::CORE, 'docProps/custom.xml' => self::CUSTOM]);

		$count = $this->parts()->scrubMetadata($package, MetadataMask::none());

		$core = (string) $package->get('docProps/core.xml');
		$this->assertStringContainsString('<dc:title>[x]</dc:title><dc:subject>[x]</dc:subject><dc:description>[x]</dc:description>', $core);
		$this->assertStringContainsString('<property name="Zaak">[x]</property>', (string) $package->get('docProps/custom.xml'));
		$this->assertSame(7, $count);
	}

	public function testMissingOrEmptyPartsAreSkipped(): void {
		$package = $this->package(['docProps/app.xml' => '   ', 'word/document.xml' => '<w/>']);

		$this->assertSame(0, $this->parts()->scrubMetadata($package, MetadataMask::none()));
		$this->assertSame(['docProps/app.xml', 'word/document.xml', '[Content_Types].xml'], $package->names());
	}

	public function testCustomXmlGoesWithEveryRelationshipPointingAtIt(): void {
		$package = $this->package(
			[
				'_rels/.rels'                       => $this->rels(['r1' => 'word/document.xml', 'r2' => 'customXml/item1.xml']),
				'word/document.xml'                 => '<w/>',
				'word/_rels/document.xml.rels'      => $this->rels(['d1' => '../customXml/item1.xml', 'd2' => 'styles.xml', 'd3' => '../customXml/item2.xml']),
				'word/styles.xml'                   => '<s/>',
				'customXml/item1.xml'               => '<a/>',
				'customXml/itemProps1.xml'          => '<p/>',
				'customXml/_rels/item1.xml.rels'    => $this->rels(['c1' => 'itemProps1.xml']),
				'customXml/item2.xml'               => '<b/>',
			]
		);

		$this->assertSame(2, $this->parts()->removeCustomXml($package));

		$this->assertSame([], $package->names('#^customXml/#'));
		$this->assertSame(['r1'], $this->ids($package, '_rels/.rels'));
		$this->assertSame(['d2'], $this->ids($package, 'word/_rels/document.xml.rels'));
		$this->assertTrue($package->has('word/styles.xml'));
	}

	public function testRemovingNoTargetsTouchesNothing(): void {
		$rels    = $this->rels(['d1' => 'styles.xml']);
		$package = $this->package(['word/_rels/document.xml.rels' => $rels]);

		$this->parts()->removeRelationshipsTo($package, []);
		$this->parts()->removeRelationshipsTo($package, ['nowhere.xml']);

		$this->assertSame(['d1'], $this->ids($package, 'word/_rels/document.xml.rels'));
	}

	public function testThePackageRootReadsItsOwnRelationships(): void {
		$package = $this->package(['_rels/.rels' => $this->rels(['r1' => 'docProps/thumbnail.jpeg']), 'docProps/thumbnail.jpeg' => 'jpg']);

		$this->assertSame('_rels/.rels', OoxmlPartNames::relsName(''));
		$this->assertSame('word/_rels/document.xml.rels', OoxmlPartNames::relsName('word/document.xml'));
		$this->assertSame('_rels/x.xml.rels', OoxmlPartNames::relsName('x.xml'));
		$this->assertSame([['id' => 'r1', 'type' => 'urn:t', 'target' => 'docProps/thumbnail.jpeg']], $package->relationships(''));
		$this->assertTrue($package->isReferenced('docProps/thumbnail.jpeg'));
	}

	/**
	 * The common-parts handler with sentinel `[x]`.
	 *
	 * @return OoxmlCommonParts
	 */
	private function parts(): OoxmlCommonParts {
		return new OoxmlCommonParts(new OfficePartSurgery('[x]'));
	}

	/**
	 * A package holding the given parts and a content-types part.
	 *
	 * @param array<string, string> $parts Parts by name.
	 *
	 * @return OoxmlPackage
	 */
	private function package(array $parts): OoxmlPackage {
		$package = new OoxmlPackage();
		foreach ($parts as $name => $bytes) {
			$package->put($name, $bytes);
		}

		$package->put('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
		return $package;
	}

	/**
	 * A relationships part.
	 *
	 * @param array<string, string> $targets Targets by relationship id.
	 *
	 * @return string The XML.
	 */
	private function rels(array $targets): string {
		$xml = '<Relationships xmlns="' . self::NS_RELS . '">';
		foreach ($targets as $id => $target) {
			$xml .= '<Relationship Id="' . $id . '" Type="urn:t" Target="' . $target . '"/>';
		}

		return $xml . '</Relationships>';
	}

	/**
	 * Relationship ids left in a relationships part.
	 *
	 * @param OoxmlPackage $package The package.
	 * @param string       $name    The relationships part name.
	 *
	 * @return array<int, string>
	 */
	private function ids(OoxmlPackage $package, string $name): array {
		$dom = $package->dom($name);
		$elements = iterator_to_array($dom->getElementsByTagNameNS(self::NS_RELS, 'Relationship'));
		return array_map(static fn ($element): string => $element->getAttribute('Id'), $elements);
	}
}
