<?php

/**
 * Unit tests for NocoDbApiReader: a running NocoDB base read with a personal token.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Service\Import\NocoDbApiClient;
use OCA\OpenRegister\Service\Import\NocoDbApiReader;
use OCA\OpenRegister\Service\Import\NocoDbSession;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NocoDbApiReader::class)]
#[UsesClass(NocoDbApiClient::class)]
#[UsesClass(NocoDbSession::class)]
final class NocoDbApiReaderTest extends TestCase {

	/**
	 * Paths asked, in order.
	 *
	 * @var array<int, string>
	 */
	private array $asked = [];

	/**
	 * A reader over canned answers keyed by path (without the address).
	 *
	 * @param array<string, array{0: int, 1: mixed}> $answers Path => [status, body].
	 *
	 * @return NocoDbApiReader
	 */
	private function reader(array $answers): NocoDbApiReader {
		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturnCallback(
			function (string $url) use ($answers): IResponse {
				$path = substr($url, strlen('https://noco.example.org'));
				$this->asked[] = $path;
				[$status, $body] = ($answers[$path] ?? [404, ['msg' => 'not found']]);
				$response = $this->createMock(IResponse::class);
				$response->method('getStatusCode')->willReturn($status);
				$text = '';
				if ($body !== null) {
					$text = json_encode($body);
				}

				$response->method('getBody')->willReturn($text);
				return $response;
			}
		);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);
		return new NocoDbApiReader(clients: $clients, session: new NocoDbSession(address: 'https://noco.example.org', baseId: 'pb1', token: 't'));
	}

	/**
	 * One table with a stored link column, a has-many link and a system link.
	 *
	 * @return array<string, array{0: int, 1: mixed}>
	 */
	private function answers(): array {
		$last = ['isLastPage' => true];
		return [
			'/api/v2/meta/bases/pb1'          => [200, ['title' => 'Projecten']],
			'/api/v2/meta/bases/pb1/tables'   => [200, ['list' => [['id' => 'mt1', 'title' => 'Taken'], ['title' => 'Zonder id']]]],
			'/api/v2/meta/tables/mt1'         => [200, [
				'title'   => 'Taken',
				'columns' => [
					['id' => 'c1', 'title' => 'Naam', 'uidt' => 'SingleLineText'],
					['id' => 'c2', 'title' => 'Eigenaar', 'uidt' => 'Links'],
					['id' => 'c3', 'title' => 'Subtaken', 'uidt' => 'Links', 'colOptions' => ['type' => 'hm']],
					['id' => 'c4', 'title' => 'Systeem', 'uidt' => 'LinkToAnotherRecord', 'system' => true],
				],
				'views'   => [['title' => 'Alles']],
			]],
			'/api/v2/tables/mt1/records?limit=1000&offset=0' => [200, ['list' => [
				['Id' => 1, 'Naam' => 'Bouwen', 'Eigenaar' => 1],
				['Id' => 2, 'Naam' => 'Testen', 'Eigenaar' => 0],
			], 'pageInfo' => $last]],
			'/api/v2/tables/mt1/links/c2/records/1?limit=1000&offset=0' => [200, ['list' => ['Id' => 7, 'Naam' => 'Noor'], 'pageInfo' => $last]],
		];
	}

	public function testTheBaseIsReadInTheExportShapeWithStoredLinksAsIds(): void {
		$base = $this->reader(answers: $this->answers())->base();

		$this->assertSame('Projecten', $base['title']);
		$this->assertCount(1, $base['tables'], 'a table without an id is skipped');
		$table = $base['tables'][0];
		$this->assertSame(['mt1', 'Taken'], [$table['id'], $table['title']]);
		$this->assertSame([['title' => 'Alles']], $table['views']);
		$this->assertSame([['Id' => 7]], $table['records'][0]['Eigenaar'], 'a single linked record answered on its own is wrapped');
		$this->assertSame([], $table['records'][1]['Eigenaar'], 'a record without links reads no link page');
		$this->assertSame(1, $table['records'][0]['Subtaken'] ?? 1, 'a has-many link column is left as listed');
		$this->assertNotContains('/api/v2/tables/mt1/links/c2/records/2?limit=1000&offset=0', $this->asked);
		$this->assertNotContains('/api/v2/tables/mt1/links/c3/records/1?limit=1000&offset=0', $this->asked);
		$this->assertNotContains('/api/v2/tables/mt1/links/c4/records/1?limit=1000&offset=0', $this->asked);
	}

	public function testARefusedTokenNamesTheBase(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('NocoDB refused the token for base "pb1".');
		$this->reader(answers: ['/api/v2/meta/bases/pb1' => [401, ['msg' => 'no']]])->base();
	}

	public function testAnEmptyAnswerForTheBaseNamesItUnknown(): void {
		$this->expectExceptionMessage('NocoDB has no base "pb1" this token can read.');
		$this->reader(answers: ['/api/v2/meta/bases/pb1' => [200, null]])->base();
	}

	public function testAServerErrorNamesItsStatus(): void {
		$this->expectExceptionMessage('NocoDB answered 500 while the base "pb1" was read.');
		$this->reader(answers: ['/api/v2/meta/bases/pb1' => [500, ['msg' => 'boom']]])->base();
	}
}
