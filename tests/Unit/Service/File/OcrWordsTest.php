<?php

/**
 * What OcrWords accepts as the recognised words of a page image, and what it refuses.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use InvalidArgumentException;
use OCA\OpenRegister\Service\File\OcrWords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Words need a text, an optional page from 1, and a box of four fractions inside the image.
 */
#[CoversClass(\OCA\OpenRegister\Service\File\OcrWords::class)]
final class OcrWordsTest extends TestCase {
	/**
	 * A word with a box inside the image.
	 *
	 * @param array<string, mixed> $override Keys that replace the defaults.
	 *
	 * @return array<string, mixed>
	 */
	private function word(array $override = []): array {
		return array_merge(['text' => 'Jansen', 'box' => ['x' => 0.1, 'y' => 0.2, 'w' => 0.3, 'h' => 0.05]], $override);
	}//end word()

	/**
	 * Refusal message of a call that must throw.
	 *
	 * @param callable $call The call under test.
	 *
	 * @return string
	 */
	private function refusal(callable $call): string {
		try {
			$call();
		} catch (InvalidArgumentException $exception) {
			return $exception->getMessage();
		}

		self::fail('Expected the input to be refused.');
	}//end refusal()

	/**
	 * Valid words are returned with a list index, text, page and float box; the list keys are dropped.
	 *
	 * @return void
	 */
	public function testValidWordsAreNormalised(): void {
		$result = OcrWords::normalise(['a' => $this->word(['page' => 2, 'box' => ['x' => 0, 'y' => 1, 'w' => 1, 'h' => 0]]), 'b' => $this->word()]);

		self::assertSame(
			[
				['text' => 'Jansen', 'page' => 2, 'box' => ['x' => 0.0, 'y' => 1.0, 'w' => 1.0, 'h' => 0.0]],
				['text' => 'Jansen', 'page' => null, 'box' => ['x' => 0.1, 'y' => 0.2, 'w' => 0.3, 'h' => 0.05]],
			],
			$result
		);
		self::assertSame([], OcrWords::normalise([]));
	}//end testValidWordsAreNormalised()

	/**
	 * More than the maximum number of words is refused.
	 *
	 * @return void
	 */
	public function testMoreThanTheMaximumIsRefused(): void {
		$message = $this->refusal(static fn () => OcrWords::normalise(array_fill(0, (OcrWords::MAX_WORDS + 1), [])));

		self::assertSame('words may hold at most 200000 entries.', $message);
	}//end testMoreThanTheMaximumIsRefused()

	/**
	 * A word that is not an array, or has no string text, is refused with its position.
	 *
	 * @return void
	 */
	public function testAWordNeedsAText(): void {
		self::assertSame('words[1] needs a text.', $this->refusal(fn () => OcrWords::normalise([$this->word(), 'Jansen'])));
		self::assertSame('words[0] needs a text.', $this->refusal(fn () => OcrWords::normalise([['box' => $this->word()['box']]])));
		self::assertSame('words[0] needs a text.', $this->refusal(fn () => OcrWords::normalise([$this->word(['text' => 12])])));
	}//end testAWordNeedsAText()

	/**
	 * A page must be a whole number from 1 when given.
	 *
	 * @return void
	 */
	public function testThePageMustBeAWholeNumberFromOne(): void {
		self::assertSame('words[0].page must be a whole number from 1.', $this->refusal(fn () => OcrWords::normalise([$this->word(['page' => 0])])));
		self::assertSame('words[0].page must be a whole number from 1.', $this->refusal(fn () => OcrWords::normalise([$this->word(['page' => '2'])])));
		self::assertSame(1, OcrWords::normalise([$this->word(['page' => 1])])[0]['page']);
	}//end testThePageMustBeAWholeNumberFromOne()

	/**
	 * A box must be an object, and each side a number from 0 to 1.
	 *
	 * @return void
	 */
	public function testABoxNeedsFourFractions(): void {
		$noBox   = fn () => OcrWords::normalise([$this->word(['box' => null])]);
		$noWidth = fn () => OcrWords::normalise([$this->word(['box' => ['x' => 0.1, 'y' => 0.1, 'h' => 0.1]])]);

		self::assertSame('words[0].box must be an object with x, y, w and h.', $this->refusal($noBox));
		self::assertSame('words[0].box.w must be a number from 0 to 1.', $this->refusal($noWidth));
		$negative = fn () => OcrWords::box(['x' => -0.1, 'y' => 0, 'w' => 0.1, 'h' => 0.1], 'box');
		self::assertSame('box.x must be a number from 0 to 1.', $this->refusal($negative));
		$tooHigh = fn () => OcrWords::box(['x' => 0, 'y' => 0, 'w' => 0.1, 'h' => 1.5], 'box');
		$asText  = fn () => OcrWords::box(['x' => 0, 'y' => '0.1', 'w' => 0.1, 'h' => 0.1], 'box');

		self::assertSame('box.h must be a number from 0 to 1.', $this->refusal($tooHigh));
		self::assertSame('box.y must be a number from 0 to 1.', $this->refusal($asText));
	}//end testABoxNeedsFourFractions()

	/**
	 * A box that reaches past the edge of the image is refused, with a hair of rounding allowed.
	 *
	 * @return void
	 */
	public function testABoxMustStayInsideTheImage(): void {
		$tooWide = fn () => OcrWords::box(['x' => 0.8, 'y' => 0, 'w' => 0.3, 'h' => 0.1], 'crop');
		$tooTall = fn () => OcrWords::box(['x' => 0, 'y' => 0.9, 'w' => 0.1, 'h' => 0.2], 'crop');

		self::assertSame('crop reaches outside the image.', $this->refusal($tooWide));
		self::assertSame('crop reaches outside the image.', $this->refusal($tooTall));
		self::assertSame(
			['x' => 0.5, 'y' => 0.5, 'w' => 0.5, 'h' => 0.5000001],
			OcrWords::box(['x' => 0.5, 'y' => 0.5, 'w' => 0.5, 'h' => 0.5000001], 'crop')
		);
	}//end testABoxMustStayInsideTheImage()
}//end class
