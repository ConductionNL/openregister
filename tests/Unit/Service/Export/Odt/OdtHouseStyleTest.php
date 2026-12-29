<?php

/**
 * OdtHouseStyle test.
 *
 * Pins how a thematiq document style profile becomes the table header colours
 * and footer lines of a PDF export, and that anything malformed is dropped
 * rather than failing the export (export-pdf-house-style, task 2.1).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export\Odt
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/export-pdf-format/spec.md#requirement-a-pdf-export-carries-the-organisations-house-style
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export\Odt;

use OCA\OpenRegister\Service\Export\Odt\OdtHouseStyle;
use OCA\OpenRegister\Service\Export\Odt\OdtTableColours;
use PHPUnit\Framework\TestCase;

class OdtHouseStyleTest extends TestCase {

	public function testNoProfileAndAnEmptyProfileGiveNoStyle(): void {
		$this->assertNull(OdtHouseStyle::fromProfile(profile: null));
		$this->assertNull(OdtHouseStyle::fromProfile(profile: []));
		$this->assertNull(OdtHouseStyle::fromProfile(profile: ['colours' => 'red', 'footer' => 42]));
	}

	public function testAProfileGivesItsColoursAndFooterLinesInOrder(): void {
		$style = OdtHouseStyle::fromProfile(profile: [
			'colours' => ['primary' => ' #00529B ', 'primaryText' => '#fff', 'text' => '#000000'],
			'footer' => [
				'lines' => ['Gemeente Hilversum, Dudokpark 1', "Postbus 9900\n 1201 GM  Hilversum"],
				'accessibilityUrl' => 'https://hilversum.nl/toegankelijkheid',
				'privacyUrl' => 'https://hilversum.nl/privacy',
			],
		]);

		$this->assertNotNull($style);
		$this->assertSame('#00529b', $style->headBackground);
		$this->assertSame('#ffffff', $style->headText);
		$this->assertSame(
			[
				'Gemeente Hilversum, Dudokpark 1',
				'Postbus 9900 1201 GM Hilversum',
				'https://hilversum.nl/toegankelijkheid',
				'https://hilversum.nl/privacy',
			],
			$style->footerLines
		);
	}

	public function testMalformedValuesAreDroppedNotApplied(): void {
		$style = OdtHouseStyle::fromProfile(profile: [
			'colours' => ['primary' => 'red" fo:break-before="page', 'primaryText' => ['#ffffff']],
			'footer' => ['lines' => [null, 7, '   ', 'Echte regel'], 'privacyUrl' => ''],
		]);

		$this->assertNotNull($style);
		$this->assertNull($style->headBackground);
		$this->assertNull($style->headText);
		$this->assertSame(['Echte regel'], $style->footerLines);
	}

	public function testFooterLinesAreCappedInCountAndLength(): void {
		$lines = [];
		for ($index = 1; $index <= 9; $index++) {
			$lines[] = 'Regel ' . $index;
		}

		$lines[0] = str_repeat('x', 250);
		$style = OdtHouseStyle::fromProfile(profile: ['footer' => ['lines' => $lines, 'privacyUrl' => 'https://example.org/privacy']]);

		$this->assertNotNull($style);
		$this->assertCount(OdtHouseStyle::MAX_FOOTER_LINES, $style->footerLines);
		$this->assertSame(OdtHouseStyle::MAX_LINE_LENGTH, mb_strlen($style->footerLines[0]));
		$this->assertSame('Regel 6', $style->footerLines[5]);
	}

	public function testWithLogoAddsTheLogoAndKeepsTheRest(): void {
		require_once __DIR__ . '/OdtLogoTest.php';
		$logo = \OCA\OpenRegister\Service\Export\Odt\OdtLogo::fromBytes(OdtLogoTest::png(10, 10));
		$style = new OdtHouseStyle(colours: new OdtTableColours(headBackground: '#112233', headText: '#ffffff'), footerLines: ['Regel']);

		$combined = OdtHouseStyle::withLogo($style, $logo);
		$this->assertSame('#112233', $combined?->headBackground);
		$this->assertSame('#ffffff', $combined->headText);
		$this->assertSame(['Regel'], $combined->footerLines);
		$this->assertSame($logo, $combined->logo());

		$logoOnly = OdtHouseStyle::withLogo(null, $logo);
		$this->assertSame($logo, $logoOnly?->logo());
		$this->assertNull($logoOnly->headBackground);
		$this->assertSame([], $logoOnly->footerLines);

		$this->assertSame($style, OdtHouseStyle::withLogo($style, null));
		$this->assertNull(OdtHouseStyle::withLogo(null, null));
	}

	public function testPackagePartsCarryTheLogoAndEveryFontByTheirPackagePaths(): void {
		require_once __DIR__ . '/OdtFontTest.php';
		require_once __DIR__ . '/OdtLogoTest.php';
		$logo = \OCA\OpenRegister\Service\Export\Odt\OdtLogo::fromBytes(OdtLogoTest::png(10, 10));
		$heading = \OCA\OpenRegister\Service\Export\Odt\OdtFont::fromBytes('heading', 'Kop', OdtFontTest::sfnt());
		$body = \OCA\OpenRegister\Service\Export\Odt\OdtFont::fromBytes('body', 'Tekst', OdtFontTest::sfnt());

		$parts = OdtHouseStyle::withFonts(OdtHouseStyle::withLogo(null, $logo), [$heading, $body])?->packageParts();

		$this->assertSame([$logo->packagePath(), $heading->packagePath(), $body->packagePath()], array_keys($parts));
		$this->assertSame($logo->bytes, $parts[$logo->packagePath()]);
		$this->assertSame($body->bytes, $parts[$body->packagePath()]);
		$this->assertSame([], (new OdtHouseStyle(colours: new OdtTableColours(headBackground: '#112233'), footerLines: ['Regel']))->packageParts());
	}

	public function testWithFontsPutsEachFontOnItsRoleAndKeepsTheRest(): void {
		require_once __DIR__ . '/OdtFontTest.php';
		require_once __DIR__ . '/OdtLogoTest.php';
		$logo = \OCA\OpenRegister\Service\Export\Odt\OdtLogo::fromBytes(OdtLogoTest::png(10, 10));
		$heading = \OCA\OpenRegister\Service\Export\Odt\OdtFont::fromBytes('heading', 'Kop', OdtFontTest::sfnt());
		$body = \OCA\OpenRegister\Service\Export\Odt\OdtFont::fromBytes('body', 'Tekst', OdtFontTest::sfnt());
		$style = OdtHouseStyle::withLogo(new OdtHouseStyle(colours: new OdtTableColours(headBackground: '#112233'), footerLines: ['Regel']), $logo);

		$combined = OdtHouseStyle::withFonts($style, [$body, $heading]);
		$this->assertSame('#112233', $combined?->headBackground);
		$this->assertSame(['Regel'], $combined->footerLines);
		$this->assertSame($logo, $combined->logo());
		$this->assertSame($heading, $combined->headingFont());
		$this->assertSame($body, $combined->bodyFont());
		$this->assertSame([$heading, $body], $combined->fonts());

		$bodyOnly = OdtHouseStyle::withFonts(null, [$body]);
		$this->assertNull($bodyOnly?->headingFont());
		$this->assertSame($body, $bodyOnly->bodyFont());
		$this->assertSame([$body], $bodyOnly->fonts());

		$this->assertSame($style, OdtHouseStyle::withFonts($style, []));
		$this->assertNull(OdtHouseStyle::withFonts(null, []));

		// Adding the logo afterwards keeps the fonts.
		$this->assertSame($heading, OdtHouseStyle::withLogo($combined, $logo)?->headingFont());
		$this->assertSame($body, OdtHouseStyle::withLogo($combined, $logo)?->bodyFont());
	}

	public function testFooterLinesThatAreNotAListAreIgnoredButTheLinksStay(): void {
		$style = OdtHouseStyle::fromProfile(profile: ['footer' => ['lines' => 'Gemeente Hilversum', 'privacyUrl' => 'https://example.org/privacy']]);

		$this->assertNotNull($style);
		$this->assertSame(['https://example.org/privacy'], $style->footerLines);
	}

	public function testWithFontsKeepsTheLastFontOfARole(): void {
		require_once __DIR__ . '/OdtFontTest.php';
		$first = \OCA\OpenRegister\Service\Export\Odt\OdtFont::fromBytes('heading', 'Eerste', OdtFontTest::sfnt());
		$last = \OCA\OpenRegister\Service\Export\Odt\OdtFont::fromBytes('heading', 'Laatste', OdtFontTest::sfnt());

		$style = OdtHouseStyle::withFonts(null, [$first, $last]);

		$this->assertSame($last, $style?->headingFont());
		$this->assertNull($style->bodyFont());
	}

	public function testOnlyTheFooterLinksMakeAStyle(): void {
		$style = OdtHouseStyle::fromProfile(profile: ['colours' => 'rood', 'footer' => ['accessibilityUrl' => ' https://example.org/a11y ', 'privacyUrl' => '']]);

		$this->assertNotNull($style);
		$this->assertNull($style->headBackground);
		$this->assertSame(['https://example.org/a11y'], $style->footerLines);
		$this->assertNull(OdtHouseStyle::fromProfile(profile: ['footer' => ['lines' => ['', '  '], 'privacyUrl' => 42]]));
	}
}//end class
