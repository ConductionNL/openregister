<?php

/**
 * Unit test for RevalidatedJson.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\RevalidatedJson;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A list answer the browser keeps and revalidates.
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\RevalidatedJson::class)]
#[CoversClass(\OCA\OpenRegister\Controller\Support\EncodedJsonResponse::class)]
class RevalidatedJsonTest extends TestCase {
	public function testTheAnswerCarriesItsPayloadAnETagAndRevalidation(): void {
		$data     = ['results' => [['id' => 1, 'title' => 'Case']]];
		$response = RevalidatedJson::response(data: $data);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($data, $response->getData());
		$this->assertSame(hash('xxh128', json_encode($data, JSON_HEX_TAG)), $response->getETag());
		$this->assertSame('private, no-cache', $response->getHeaders()['Cache-Control']);
		$this->assertStringNotContainsString('no-store', $response->getHeaders()['Cache-Control']);
	}

	public function testTheSamePayloadGivesTheSameTag(): void {
		$data = ['results' => [['id' => 1], ['id' => 2]]];

		$this->assertSame(
			RevalidatedJson::response(data: $data)->getETag(),
			RevalidatedJson::response(data: $data)->getETag()
		);
	}

	public function testAnyChangeInThePayloadGivesANewTag(): void {
		$before = RevalidatedJson::response(data: ['results' => [['id' => 1, 'title' => 'Case']]]);
		$after  = RevalidatedJson::response(data: ['results' => [['id' => 1, 'title' => 'Cases']]]);
		$fewer  = RevalidatedJson::response(data: ['results' => []]);

		$this->assertNotSame($before->getETag(), $after->getETag());
		$this->assertNotSame($before->getETag(), $fewer->getETag());
	}

	public function testTheBodyIsTheTaggedJsonEncodedOnce(): void {
		$data     = ['results' => [['id' => 1, 'title' => '<b>Case</b>', 'path' => 'a/b']]];
		$response = RevalidatedJson::response(data: $data);
		$plain    = new JSONResponse(data: $data);

		$this->assertSame($plain->render(), $response->render());
		$this->assertSame(hash('xxh128', $response->render()), $response->getETag());
		$this->assertSame($response->render(), $response->render());
	}

	public function testANewPayloadIsEncodedAnew(): void {
		$response = RevalidatedJson::response(data: ['results' => [['id' => 1]]]);
		$response->render();
		$response->setData(['results' => [['id' => 2]]]);

		$this->assertSame('{"results":[{"id":2}]}', $response->render());
	}

	public function testAPayloadThatCannotBeEncodedGoesOutUntaggedAndUnstored(): void {
		$response = RevalidatedJson::response(data: ['results' => ["\xB1\x31"]]);

		$this->assertNull($response->getETag());
		$this->assertSame('no-cache, no-store, must-revalidate', $response->getHeaders()['Cache-Control']);
	}
}
