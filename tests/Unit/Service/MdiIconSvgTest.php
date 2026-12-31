<?php

/**
 * Unit tests for MdiIconSvg, the entry the icon endpoint calls to render a
 * curated MDI icon.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\MdiIconSvgInterface;
use OCA\OpenRegister\Service\MdiIconSvg;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Targets MdiIconSvg::of() and MdiIconSvg::svg().
 */
class MdiIconSvgTest extends TestCase {

	/**
	 * A curated icon renders as a standalone 24 by 24 SVG document.
	 *
	 * @return void
	 */
	public function testACuratedIconRendersAStandaloneSvg(): void {
		$svg = MdiIconSvg::of(icon: 'mdi-dog');

		$this->assertIsString($svg);
		$this->assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24">', $svg);
		$this->assertStringEndsWith('</svg>', $svg);
		$this->assertMatchesRegularExpression('/<path fill="#[0-9a-f]{6}" d="M[^"]+"\/>/', $svg);

	}//end testACuratedIconRendersAStandaloneSvg()

	/**
	 * The spellings of one icon render the same document.
	 *
	 * @return void
	 */
	public function testSpellingsOfOneIconRenderTheSameDocument(): void {
		$expected = MdiIconSvg::of(icon: 'dog');

		foreach (['Dog', 'mdi-dog', 'mdiDog', 'MDI_DOG'] as $spelling) {
			$this->assertSame($expected, MdiIconSvg::of(icon: $spelling), $spelling);
		}

	}//end testSpellingsOfOneIconRenderTheSameDocument()

	/**
	 * Two different icons render different paths.
	 *
	 * @return void
	 */
	public function testDifferentIconsRenderDifferentPaths(): void {
		$this->assertNotSame(MdiIconSvg::of(icon: 'dog'), MdiIconSvg::of(icon: 'cat'));

	}//end testDifferentIconsRenderDifferentPaths()

	/**
	 * Icon references that name nothing in the curated set.
	 *
	 * @return array<string, array{0: string|null}>
	 */
	public static function unknownIcons(): array {
		return [
			'null'          => [null],
			'empty'         => [''],
			'not curated'   => ['mdi-spaceship-unknown'],
			'only a prefix' => ['mdi-'],
		];

	}//end unknownIcons()

	/**
	 * An empty or unknown icon renders nothing.
	 *
	 * @param string|null $icon The icon reference.
	 *
	 * @return void
	 */
	#[DataProvider('unknownIcons')]
	public function testAnEmptyOrUnknownIconRendersNothing(?string $icon): void {
		$this->assertNull(MdiIconSvg::of(icon: $icon));
		$this->assertNull((new MdiIconSvg())->svg(icon: $icon));

	}//end testAnEmptyOrUnknownIconRendersNothing()

	/**
	 * The instance method behind the interface answers what the static entry answers.
	 *
	 * @return void
	 */
	public function testTheInterfaceMethodAnswersAsTheStaticEntry(): void {
		$service = new MdiIconSvg();

		$this->assertInstanceOf(MdiIconSvgInterface::class, $service);
		foreach (['Dog', 'cat', 'mdi-bird', 'fish', 'turtle'] as $icon) {
			$this->assertSame(MdiIconSvg::of(icon: $icon), $service->svg(icon: $icon), $icon);
			$this->assertNotNull($service->svg(icon: $icon), $icon);
		}

	}//end testTheInterfaceMethodAnswersAsTheStaticEntry()
}//end class
