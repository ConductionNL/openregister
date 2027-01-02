<?php

/**
 * DocumentStyleFontReader reads a house-style profile's uploaded fonts from thematiq's font store.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

use OCA\OpenRegister\Service\Export\DocumentStyleFontReader;
use OCA\OpenRegister\Service\Export\DocumentStyleReader;
use OCA\OpenRegister\Tests\Unit\Service\Export\Odt\OdtFontTest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

require_once __DIR__ . '/Stubs/ThematiqFontService.php';
require_once __DIR__ . '/Odt/OdtFontTest.php';

#[CoversClass(DocumentStyleFontReader::class)]
class DocumentStyleFontReaderTest extends TestCase {

	/**
	 * The ids the font store double was asked for.
	 *
	 * @var list<string>
	 */
	private array $asked = [];

	/**
	 * A reader whose font store answers from $stored, or throws it.
	 *
	 * @param array<string, string>|\Throwable $stored The stored fonts by id, or what reading throws.
	 * @param LoggerInterface|null             $logger The logger, or a mock that expects nothing.
	 *
	 * @return DocumentStyleFontReader
	 */
	private function reader(array|\Throwable $stored, ?LoggerInterface $logger=null): DocumentStyleFontReader {
		$store = new class($stored, $this->asked) {

			public function __construct(private mixed $stored, private array &$asked) {
			}

			public function readFontBytes(string $id): ?string {
				$this->asked[] = $id;
				if ($this->stored instanceof \Throwable) {
					throw $this->stored;
				}

				return ($this->stored[$id] ?? null);
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(DocumentStyleFontReader::FONT_SERVICE)->willReturn($store);

		return new DocumentStyleFontReader($container, ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end reader()

	/**
	 * A profile's fonts section as thematiq builds it.
	 *
	 * @param string|null $headingUrl The heading font URL.
	 * @param string|null $bodyUrl    The body font URL.
	 *
	 * @return array<string, mixed>
	 */
	private function profile(?string $headingUrl, ?string $bodyUrl): array {
		return ['fonts' => [
			'heading' => ['family' => 'Kop', 'url' => $headingUrl],
			'body' => ['family' => 'Tekst', 'url' => $bodyUrl],
		]];
	}//end profile()

	public function testTheFormerNamesOfTheFontStoreStillPointHere(): void {
		$this->assertSame(DocumentStyleFontReader::FONT_SERVICE, DocumentStyleReader::FONT_SERVICE);
		$this->assertSame('OCA\\Thematiq\\Service\\FontService', DocumentStyleFontReader::FONT_SERVICE);
		$this->assertSame(DocumentStyleReader::THEMATIQ_APP, DocumentStyleFontReader::THEMATIQ_APP);
	}

	public function testBothRolesAreReadByTheIdInTheirUrlHeadingFirst(): void {
		$ttf = OdtFontTest::sfnt();
		$reader = $this->reader(stored: ['custom-kop' => $ttf, 'custom-tekst' => OdtFontTest::woff()]);

		$fonts = $reader->fonts(profile: $this->profile(headingUrl: '/apps/thematiq/fonts/custom-kop.woff2', bodyUrl: '/index.php/apps/thematiq/fonts/custom-tekst.woff2?v=3'));

		$this->assertSame(['heading', 'Kop', $ttf], [$fonts[0]->role, $fonts[0]->family, $fonts[0]->bytes]);
		$this->assertSame(['body', 'Tekst', $ttf], [$fonts[1]->role, $fonts[1]->family, $fonts[1]->bytes]);
		$this->assertSame(['custom-kop', 'custom-tekst'], $this->asked);
	}

	public function testAFontThatCannotBeEmbeddedIsLoggedAndLeftOut(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with($this->stringContains('the heading font is not a TrueType'));
		$reader = $this->reader(stored: ['custom-kop' => 'wOF2' . substr(OdtFontTest::sfnt(), 4), 'custom-tekst' => OdtFontTest::sfnt()], logger: $logger);

		$fonts = $reader->fonts(profile: $this->profile(headingUrl: '/apps/thematiq/fonts/custom-kop.woff2', bodyUrl: '/apps/thematiq/fonts/custom-tekst.woff2'));

		$this->assertCount(1, $fonts);
		$this->assertSame('body', $fonts[0]->role);
	}

	public function testAThrowingStoreIsLoggedPerRoleAndGivesNoFonts(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('debug')->with($this->stringContains('font could not be read: storage down'));
		$reader = $this->reader(stored: new RuntimeException('storage down'), logger: $logger);

		$this->assertSame([], $reader->fonts(profile: $this->profile(headingUrl: '/apps/thematiq/fonts/custom-a.woff2', bodyUrl: '/apps/thematiq/fonts/custom-b.woff2')));
	}

	public function testOnlyThematiqsFontRouteWithACustomIdIsRead(): void {
		$reader = $this->reader(stored: ['custom-kop' => OdtFontTest::sfnt()]);

		$this->assertSame([], $reader->fonts(profile: null));
		$this->assertSame([], $reader->fonts(profile: ['fonts' => 'Fira Sans']));
		$this->assertSame([], $reader->fonts(profile: $this->profile(headingUrl: null, bodyUrl: null)));
		$this->assertSame([], $reader->fonts(profile: $this->profile(headingUrl: '/apps/thematiq/fonts/Custom-Kop.woff2', bodyUrl: '/apps/thematiq/img/custom-kop.woff2')));
		$this->assertSame([], $reader->fonts(profile: ['fonts' => ['heading' => 'custom-kop', 'body' => ['url' => 42]]]));
		$this->assertSame([], $this->asked);
	}

	public function testAStoreAnsweringNoBytesGivesNoFont(): void {
		$reader = $this->reader(stored: []);

		$this->assertSame([], $reader->fonts(profile: $this->profile(headingUrl: '/apps/thematiq/fonts/custom-weg.woff2', bodyUrl: null)));
		$this->assertSame(['custom-weg'], $this->asked);
	}
}//end class
