<?php

/**
 * ErrorMessageTranslationMiddleware: a 4xx answer's message reads in the caller's language.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/i18n-backend-messages/spec.md#requirement-a-refusal-answers-in-the-callers-language-req-i18n-be-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Middleware\ErrorMessageTranslationMiddleware;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * REQ-I18N-BE-001 (openregister#1904).
 *
 * @covers \OCA\OpenRegister\Middleware\ErrorMessageTranslationMiddleware
 */
class ErrorMessageTranslationMiddlewareTest extends TestCase {

	/**
	 * The middleware over a Dutch catalogue of one key.
	 *
	 * @param bool $broken Whether the translator throws.
	 *
	 * @return ErrorMessageTranslationMiddleware
	 */
	private function middleware(bool $broken=false): ErrorMessageTranslationMiddleware {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text) use ($broken): string {
				if ($broken === true) {
					throw new RuntimeException('catalogue unreadable');
				}

				return ['You may not change this object.' => 'Je mag dit object niet wijzigen.'][$text] ?? $text;
			}
		);

		return new ErrorMessageTranslationMiddleware(l10n: $l10n);
	}//end middleware()

	/**
	 * A 403 refusal's message and error read Dutch; other members stay.
	 *
	 * @return void
	 */
	public function testARefusalIsTranslated(): void {
		$response = new JSONResponse(['message' => 'You may not change this object.', 'error' => 'You may not change this object.', 'code' => 'x'], 403);

		$out = $this->middleware()->afterController(null, 'update', $response);

		$this->assertSame(
			['message' => 'Je mag dit object niet wijzigen.', 'error' => 'Je mag dit object niet wijzigen.', 'code' => 'x'],
			$out->getData()
		);
		$this->assertSame(403, $out->getStatus());
	}//end testARefusalIsTranslated()

	/**
	 * Unknown and formatted messages, success and server errors, and non-JSON answers stay as they were.
	 *
	 * @return void
	 */
	public function testEverythingElseIsLeftAlone(): void {
		$cases = [
			new JSONResponse(['message' => 'No catalogue key.'], 422),
			new JSONResponse(['message' => 'Value 100% too high: You may not change this object.'], 422),
			new JSONResponse(['message' => 'You may not change this object.'], 200),
			new JSONResponse(['message' => 'You may not change this object.'], 500),
			new JSONResponse('You may not change this object.', 403),
		];
		foreach ($cases as $response) {
			$before = $response->getData();
			$this->assertSame($before, $this->middleware()->afterController(null, 'x', $response)->getData());
		}

		$plain = new DataResponse(['message' => 'You may not change this object.'], 403);
		$this->assertSame(['message' => 'You may not change this object.'], $this->middleware()->afterController(null, 'x', $plain)->getData());
	}//end testEverythingElseIsLeftAlone()

	/**
	 * A translator failure keeps the refusal as it was.
	 *
	 * @return void
	 */
	public function testATranslatorFailureKeepsTheRefusal(): void {
		$response = new JSONResponse(['message' => 'You may not change this object.'], 403);

		$out = $this->middleware(broken: true)->afterController(null, 'x', $response);

		$this->assertSame([403, 'You may not change this object.'], [$out->getStatus(), $out->getData()['message']]);
	}//end testATranslatorFailureKeepsTheRefusal()
}//end class
