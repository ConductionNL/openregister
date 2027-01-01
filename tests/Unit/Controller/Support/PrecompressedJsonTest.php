<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-parameterless-schema-list-is-served-from-a-stamp-keyed-cache
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\PrecompressedJson;
use OCA\OpenRegister\Controller\Support\RevalidatedJson;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Controller\Support\PrecompressedJson::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\RevalidatedJson::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\EncodedJsonResponse::class)]
class PrecompressedJsonTest extends TestCase {

	public function testAnEncodedBodyGoesOutAsItIs(): void {
		$response = new PrecompressedJson(encoded: '{"results":[1]}');

		$this->assertSame('{"results":[1]}', $response->render());
		$this->assertSame('application/json; charset=utf-8', $response->getHeaders()['Content-Type']);
		$this->assertSame('Accept-Encoding', $response->getHeaders()['Vary']);
		$this->assertArrayNotHasKey('Content-Encoding', $response->getHeaders());
	}

	public function testACompressedBodyGoesOutCompressed(): void {
		$gzipped  = (string) gzencode('{"results":[1]}', 4);
		$response = new PrecompressedJson(encoded: '{"results":[1]}', gzipped: $gzipped);

		$this->assertSame($gzipped, $response->render());
		$this->assertSame('gzip', $response->getHeaders()['Content-Encoding']);
	}

	public function testItIsNotAJsonResponseSoNextcloudDoesNotCompressItAgain(): void {
		$this->assertNotInstanceOf(JSONResponse::class, new PrecompressedJson(encoded: '{}'));
	}

	public function testTheCachedAnswerCarriesTheTagAndHeadersOfTheBuiltOne(): void {
		$data    = ['results' => [['id' => 1, 'title' => 'Zaak <b>']]];
		$built   = RevalidatedJson::response(data: $data);
		$encoded = $built->render();
		$cached  = RevalidatedJson::fromEncoded(encoded: $encoded, gzipped: (string) gzencode($encoded, 4));

		$this->assertSame($built->getETag(), $cached->getETag());
		$this->assertSame($built->getHeaders()['Cache-Control'], $cached->getHeaders()['Cache-Control']);
		$this->assertSame($encoded, gzdecode($cached->render()));
	}
}
