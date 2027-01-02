<?php

/**
 * Unit tests for the translation search switches.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/register-i18n/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit and static call helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\TranslationSearchOptions;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Only `1`, `true`, `yes` and `on` turn a switch on.
 */
final class TranslationSearchOptionsTest extends TestCase {

	/**
	 * Raw query values and whether they turn a switch on.
	 *
	 * @return array<string, array{0: string|null, 1: bool}>
	 */
	public static function switches(): array {
		return [
			'absent'        => [null, false],
			'empty'         => ['', false],
			'one'           => ['1', true],
			'true'          => ['true', true],
			'yes upper'     => ['YES', true],
			'on, padded'    => [' on ', true],
			'zero'          => ['0', false],
			'false'         => ['false', false],
			'something else' => ['maybe', false],
		];
	}//end switches()

	/**
	 * Each switch reads its own raw value.
	 *
	 * @param string|null $raw      The raw query value.
	 * @param bool        $expected Whether the switch is on.
	 *
	 * @return void
	 */
	#[DataProvider('switches')]
	public function testTheSwitchesReadTheirRawValue(?string $raw, bool $expected): void {
		$listing = new ListQuery();

		$this->assertSame($expected, (new TranslationSearchOptions($listing, $raw, null))->outdatedOnly());
		$this->assertSame($expected, (new TranslationSearchOptions($listing, null, $raw))->withSource());
	}//end testTheSwitchesReadTheirRawValue()

	/**
	 * The two switches do not read each other's value, and the listing is kept.
	 *
	 * @return void
	 */
	public function testTheSwitchesAreIndependent(): void {
		$listing = new ListQuery(5);
		$options = new TranslationSearchOptions($listing, 'true', 'false');

		$this->assertTrue($options->outdatedOnly());
		$this->assertFalse($options->withSource());
		$this->assertSame($listing, $options->listing);
	}//end testTheSwitchesAreIndependent()
}//end class
