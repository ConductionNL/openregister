<?php

/**
 * Unit tests for NocoDbConnection: a running NocoDB base read with a personal token.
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
use OCA\OpenRegister\Service\Import\BaseColumn;
use OCA\OpenRegister\Service\Import\NocoDbBaseReader;
use OCA\OpenRegister\Service\Import\NocoDbConnection;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NocoDbConnection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseColumn::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseExportDocuments::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseSet::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\BaseTable::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\NocoDbBaseReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\NocoDbApiReader::class)]
#[UsesClass(\OCA\OpenRegister\Service\Import\NocoDbApiClient::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Import\BaseViewNames::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Import\NocoDbSession::class)]
final class NocoDbConnectionTest extends TestCase {

	/**
	 * Paths asked, in order.
	 *
	 * @var array<int, string>
	 */
	private array $asked = [];

	/**
	 * Tokens sent, in order.
	 *
	 * @var array<int, string>
	 */
	private array $tokens = [];

	/**
	 * A connection over canned answers keyed by path (without the address).
	 *
	 * @param array<string, array{0: int, 1: mixed}> $answers Path => [status, body].
	 *
	 * @return NocoDbConnection
	 */
	private function connection(array $answers): NocoDbConnection {
		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturnCallback(
			function (string $url, array $options) use ($answers): IResponse {
				$path = substr($url, strlen('https://noco.example.org'));
				$this->asked[]  = $path;
				$this->tokens[] = (string) ($options['headers']['xc-token'] ?? '');
				[$status, $body] = ($answers[$path] ?? [404, ['msg' => 'not found']]);
				$response = $this->createMock(IResponse::class);
				$response->method('getStatusCode')->willReturn($status);
				$response->method('getBody')->willReturn(json_encode($body));
				return $response;
			}
		);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);
		return new NocoDbConnection(clients: $clients);
	}

	/**
	 * The scheme is read case-insensitively, and surrounding blanks and a trailing slash are dropped.
	 *
	 * @return void
	 */
	public function testAnUppercaseSchemeWithBlanksIsAccepted(): void {
		$path = $this->connection(answers: $this->base())->export(address: '  HTTPS://noco.example.org/ ', baseId: 'pbase1', token: 't');
		unlink($path);

		$this->assertNotSame([], $this->asked);
	}

	/**
	 * The two-table base NocoDB answers for: Wijken, and Meldingen linking to it.
	 *
	 * @return array<string, array{0: int, 1: mixed}>
	 */
	private function base(): array {
		$page = ['isLastPage' => true];
		return [
			'/api/v2/meta/bases/pbase1' => [200, ['id' => 'pbase1', 'title' => 'Meldingen openbare ruimte']],
			'/api/v2/meta/bases/pbase1/tables' => [200, ['list' => [['id' => 'mwijk', 'title' => 'Wijken'], ['id' => 'mmeld', 'title' => 'Meldingen']]]],
			'/api/v2/meta/tables/mwijk' => [200, [
				'title' => 'Wijken',
				'columns' => [
					['id' => 'c1', 'title' => 'Id', 'uidt' => 'ID', 'pk' => 1],
					['id' => 'c2', 'title' => 'Naam', 'uidt' => 'SingleLineText', 'pv' => true],
					['id' => 'c3', 'title' => 'Inwoners', 'uidt' => 'Number'],
				],
				'views' => [['title' => 'Wijken', 'type' => 3]],
			]],
			'/api/v2/meta/tables/mmeld' => [200, [
				'title' => 'Meldingen',
				'columns' => [
					['id' => 'd1', 'title' => 'Id', 'uidt' => 'ID', 'pk' => true],
					['id' => 'd2', 'title' => 'Onderwerp', 'uidt' => 'SingleLineText', 'pv' => true],
					['id' => 'd3', 'title' => 'Wijk', 'uidt' => 'Links', 'colOptions' => ['type' => 'mm', 'fk_related_model_id' => 'mwijk']],
					['id' => 'd4', 'title' => 'm2m', 'uidt' => 'LinkToAnotherRecord', 'system' => 1, 'colOptions' => ['type' => 'hm']],
				],
				'views' => [['title' => 'Meldingen', 'type' => 3], ['title' => 'Per status', 'type' => 3]],
			]],
			'/api/v2/tables/mwijk/records?limit=1000&offset=0' => [200, [
				'list' => [['Id' => 1, 'Naam' => 'Centrum', 'Inwoners' => 4200], ['Id' => 2, 'Naam' => 'Noordhoek', 'Inwoners' => 3100]],
				'pageInfo' => $page,
			]],
			'/api/v2/tables/mmeld/records?limit=1000&offset=0' => [200, [
				'list' => [
					['Id' => 1, 'Onderwerp' => 'Losse stoeptegel', 'Wijk' => 1],
					['Id' => 2, 'Onderwerp' => 'Zwerfvuil', 'Wijk' => 2],
					['Id' => 3, 'Onderwerp' => 'Nergens', 'Wijk' => 0],
				],
				'pageInfo' => $page,
			]],
			'/api/v2/tables/mmeld/links/d3/records/1?limit=1000&offset=0' => [200, ['list' => [['Id' => 1, 'Naam' => 'Centrum']], 'pageInfo' => $page]],
			'/api/v2/tables/mmeld/links/d3/records/2?limit=1000&offset=0' => [200, ['list' => [['Id' => 1], ['Id' => 2]], 'pageInfo' => $page]],
		];
	}

	public function testABaseReadOverItsConnectionReadsAsItsExport(): void {
		$path = $this->connection(answers: $this->base())->export(address: 'https://noco.example.org/', baseId: 'pbase1', token: 'secret-token');

		try {
			$this->assertStringNotContainsString('secret-token', (string) file_get_contents($path), 'the token is not written to the file');
			$set = (new NocoDbBaseReader())->read(filePath: $path);
		} finally {
			unlink($path);
		}

		$this->assertSame('Meldingen openbare ruimte', $set->name);
		$this->assertSame(['Wijken', 'Meldingen'], array_values(array_map(static fn ($table): string => $table->name, $set->tables)));
		$meldingen = array_values($set->tables)[1];
		$link = array_values(array_filter($meldingen->columns, static fn (BaseColumn $column): bool => $column->name === 'Wijk'))[0];
		$this->assertTrue($link->isLink());
		$this->assertSame('Wijken', $link->linkTable);
		$this->assertSame(['1'], $meldingen->rows['1']['Wijk']);
		$this->assertSame(['1', '2'], $meldingen->rows['2']['Wijk']);
		$this->assertSame([], $meldingen->rows['3']['Wijk'] ?? [], 'a record without links asks nothing');
		$this->assertSame(['Meldingen', 'Per status'], $meldingen->views);
		$this->assertNotContains('/api/v2/tables/mmeld/links/d3/records/3?limit=1000&offset=0', $this->asked);
		$this->assertSame(['secret-token'], array_values(array_unique($this->tokens)));
	}

	public function testRecordsArePagedUntilTheLastPage(): void {
		$answers = $this->base();
		$first  = '/api/v2/tables/mwijk/records?limit=1000&offset=0';
		$second = '/api/v2/tables/mwijk/records?limit=1000&offset=1';
		$answers[$first]  = [200, ['list' => [['Id' => 1, 'Naam' => 'Centrum']], 'pageInfo' => ['isLastPage' => false]]];
		$answers[$second] = [200, ['list' => [['Id' => 2, 'Naam' => 'Noordhoek']], 'pageInfo' => ['isLastPage' => true]]];

		$path = $this->connection(answers: $answers)->export(address: 'https://noco.example.org', baseId: 'pbase1', token: 't');
		try {
			$set = (new NocoDbBaseReader())->read(filePath: $path);
		} finally {
			unlink($path);
		}

		$this->assertCount(2, array_values($set->tables)[0]->rows);
	}

	public function testARefusedTokenIsNamedWithoutTheToken(): void {
		$answers = ['/api/v2/meta/bases/pbase1' => [401, ['msg' => 'Invalid token']]];

		try {
			$this->connection(answers: $answers)->export(address: 'https://noco.example.org', baseId: 'pbase1', token: 'secret-token');
			$this->fail('a refused token is refused');
		} catch (InvalidArgumentException $exception) {
			$this->assertSame('NocoDB refused the token for base "pbase1".', $exception->getMessage());
		}
	}

	public function testAnUnknownBaseIsNamed(): void {
		$this->expectExceptionMessage('NocoDB has no base "pother" this token can read.');
		$this->connection(answers: [])->export(address: 'https://noco.example.org', baseId: 'pother', token: 't');
	}

	public function testAnEmptyAnswerForTheBaseNamesItUnknown(): void {
		$this->expectExceptionMessage('NocoDB has no base "pother" this token can read.');
		$this->connection(answers: ['/api/v2/meta/bases/pother' => [200, null]])->export(address: 'https://noco.example.org', baseId: 'pother', token: 't');
	}

	public function testIncompleteInputIsRefusedBeforeAnyCall(): void {
		$inputs = [
			['ftp://noco.example.org', 'pbase1', 't'],
			['https://noco.example.org', '../x', 't'],
			['https://noco.example.org', 'pbase1', ' '],
			['  /  ', 'pbase1', 't'],
			['https://user:pw@noco.example.org', 'pbase1', 't'],
			['https://noco.example.org/?x=1', 'pbase1', 't'],
			['https:///path-only', 'pbase1', 't'],
			['noco.example.org', 'pbase1', 't'],
		];
		foreach ($inputs as [$address, $baseId, $token]) {
			try {
				$this->connection(answers: $this->base())->export(address: $address, baseId: $baseId, token: $token);
				$this->fail('refused: '.$address.' '.$baseId);
			} catch (InvalidArgumentException $exception) {
				$this->assertNotSame('', $exception->getMessage());
			}
		}

		$this->assertSame([], $this->asked);
	}

	public function testABaseWhoseTablesCarryNoIdHoldsNoTables(): void {
		$answers = [
			'/api/v2/meta/bases/pbase1' => [200, ['title' => 'Leeg']],
			'/api/v2/meta/bases/pbase1/tables' => [200, ['list' => [['title' => 'Zonder id'], ['id' => '']]]],
		];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The NocoDB base "pbase1" holds no tables.');
		$this->connection(answers: $answers)->export(address: 'https://noco.example.org', baseId: 'pbase1', token: 't');
	}

	public function testAnUnreachableServerIsNamed(): void {
		$client = $this->createMock(IClient::class);
		$client->expects($this->once())->method('get')->willThrowException(new \RuntimeException('connection refused'));
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('NocoDB at https://noco.example.org could not be reached.');
		(new NocoDbConnection(clients: $clients))->export(address: 'https://noco.example.org', baseId: 'pbase1', token: 't');
	}

	public function testAServerErrorIsNamedWithItsStatus(): void {
		$answers = ['/api/v2/meta/bases/pbase1' => [500, ['msg' => 'boom']]];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('NocoDB answered 500 while the base "pbase1" was read.');
		$this->connection(answers: $answers)->export(address: 'https://noco.example.org', baseId: 'pbase1', token: 't');
	}

	public function testABaseOverTheRowLimitIsRefused(): void {
		$answers = $this->base();
		$answers['/api/v2/tables/mwijk/records?limit=1000&offset=0'] = [200, [
			'list' => array_fill(0, (NocoDbConnection::MAX_ROWS + 1), ['Id' => 1]),
			'pageInfo' => ['isLastPage' => true],
		]];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The NocoDB base "pbase1" holds more than 100000 rows; import it from its export instead.');
		$this->connection(answers: $answers)->export(address: 'https://noco.example.org', baseId: 'pbase1', token: 't');
	}

	public function testALinkPageAnsweringOneRecordOnItsOwnIsWrapped(): void {
		$answers = $this->base();
		$answers['/api/v2/tables/mmeld/links/d3/records/2?limit=1000&offset=0'] = [200, ['list' => ['Id' => 2, 'Naam' => 'Noordhoek'], 'pageInfo' => ['isLastPage' => true]]];

		$path = $this->connection(answers: $answers)->export(address: 'https://noco.example.org', baseId: 'pbase1', token: 't');
		try {
			$document = json_decode((string) file_get_contents($path), true);
		} finally {
			unlink($path);
		}

		$this->assertSame([['Id' => 2]], $document['tables'][1]['records'][1]['Wijk']);
		$this->assertSame([['Id' => 1]], $document['tables'][1]['records'][0]['Wijk']);
	}

	public function testLinkPagesAreReadUntilTheLastAfterEveryRecordPageInTableOrder(): void {
		$answers = $this->base();
		$first   = '/api/v2/tables/mmeld/links/d3/records/2?limit=1000&offset=0';
		$second  = '/api/v2/tables/mmeld/links/d3/records/2?limit=1000&offset=1';
		$answers[$first]  = [200, ['list' => [['Id' => 1]], 'pageInfo' => ['isLastPage' => false]]];
		$answers[$second] = [200, ['list' => [['Id' => 2]], 'pageInfo' => ['isLastPage' => true]]];

		$path = $this->connection(answers: $answers)->export(address: 'https://noco.example.org', baseId: 'pbase1', token: 't');
		try {
			$document = json_decode((string) file_get_contents($path), true);
		} finally {
			unlink($path);
		}

		$this->assertSame([['Id' => 1], ['Id' => 2]], $document['tables'][1]['records'][1]['Wijk']);
		$this->assertSame(
			[
				'/api/v2/meta/bases/pbase1',
				'/api/v2/meta/bases/pbase1/tables',
				'/api/v2/meta/tables/mwijk',
				'/api/v2/tables/mwijk/records?limit=1000&offset=0',
				'/api/v2/meta/tables/mmeld',
				'/api/v2/tables/mmeld/records?limit=1000&offset=0',
				'/api/v2/tables/mmeld/links/d3/records/1?limit=1000&offset=0',
				$first,
				$second,
			],
			$this->asked
		);
	}

	public function testABaseThatCannotBeKeptIsRefused(): void {
		$kept = [];
		FunctionShadow::override(
			'file_put_contents',
			static function (array $args, callable $real) use (&$kept): bool {
				$kept[] = $args[0];
				return false;
			}
		);

		try {
			$this->connection(answers: $this->base())->export(address: 'https://noco.example.org/', baseId: 'pbase1', token: 'secret-token');
			$this->fail('a base that cannot be kept must be refused');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('The base read from NocoDB could not be kept for the import.', $e->getMessage());
		} finally {
			FunctionShadow::reset();
			array_map('unlink', array_filter($kept, 'is_file'));
		}

		$this->assertCount(1, $kept, 'the base was read before it was kept');
	}
}
