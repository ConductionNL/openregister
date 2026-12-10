<?php

/**
 * NocoDbConnection edges: tables without an id, an empty base, the row ceiling, a single linked record and failing answers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Service\Import\NocoDbConnection;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The branches NocoDbConnectionTest leaves unrun.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
#[CoversClass(NocoDbConnection::class)]
final class NocoDbConnectionEdgesTest extends TestCase {

	private const ADDRESS = 'https://noco.example.org';

	/** @var list<string> */
	private array $asked = [];

	/** @var list<string> */
	private array $written = [];

	protected function tearDown(): void {
		foreach ($this->written as $path) {
			@unlink($path);
		}
	}

	/**
	 * @param array<string, array{0: int, 1: mixed}> $answers Path => [status, body].
	 */
	private function connection(array $answers, ?\Throwable $unreachable=null): NocoDbConnection {
		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturnCallback(
			function (string $url) use ($answers, $unreachable): IResponse {
				if ($unreachable !== null) {
					throw $unreachable;
				}

				$path          = substr($url, strlen(self::ADDRESS));
				$this->asked[] = $path;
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
	 * A base with one table, whose meta and records the caller gives.
	 *
	 * @param array<int, mixed>  $tables  The table list.
	 * @param array<string, mixed> $more  More answers.
	 */
	private static function base(array $tables, array $more=[]): array {
		return [
			'/api/v2/meta/bases/pb' => [200, ['id' => 'pb', 'title' => 'Basis']],
			'/api/v2/meta/bases/pb/tables' => [200, ['list' => $tables]],
		] + $more;
	}

	private function export(NocoDbConnection $connection): array {
		$path            = $connection->export(address: self::ADDRESS, baseId: 'pb', token: 't');
		$this->written[] = $path;
		return json_decode((string) file_get_contents($path), true);
	}

	private function refusal(callable $call): string {
		try {
			$call();
		} catch (InvalidArgumentException $error) {
			return $error->getMessage();
		}

		$this->fail('the read was not refused');
	}

	public function testABaseWhoseTablesCarryNoIdHoldsNoTables(): void {
		$connection = $this->connection(self::base([['title' => 'Zonder id'], ['id' => '', 'title' => 'Leeg id']]));

		$this->assertSame('The NocoDB base "pb" holds no tables.', $this->refusal(fn () => $this->export($connection)));
		$this->assertSame(['/api/v2/meta/bases/pb', '/api/v2/meta/bases/pb/tables'], $this->asked, 'a table without an id is never asked for');
	}

	public function testATableWithoutAnIdIsLeftOutAndTheOthersAreRead(): void {
		$document = $this->export($this->connection(self::base(
			[['title' => 'Zonder id'], ['id' => 'mt', 'title' => 'Wijken']],
			[
				'/api/v2/meta/tables/mt' => [200, ['title' => 'Wijken', 'columns' => []]],
				'/api/v2/tables/mt/records?limit=1000&offset=0' => [200, ['list' => [['Id' => 1]], 'pageInfo' => ['isLastPage' => true]]],
			]
		)));

		$this->assertSame(['mt'], array_column($document['tables'], 'id'));
	}

	public function testABaseAboveTheRowCeilingIsRefusedAndNamesTheExportInstead(): void {
		$rows       = array_fill(0, NocoDbConnection::MAX_ROWS + 1, ['Id' => 1]);
		$connection = $this->connection(self::base(
			[['id' => 'mt', 'title' => 'Groot']],
			[
				'/api/v2/meta/tables/mt' => [200, ['title' => 'Groot', 'columns' => []]],
				'/api/v2/tables/mt/records?limit=1000&offset=0' => [200, ['list' => $rows, 'pageInfo' => ['isLastPage' => true]]],
			]
		));

		$this->assertSame(
			'The NocoDB base "pb" holds more than '.NocoDbConnection::MAX_ROWS.' rows; import it from its export instead.',
			$this->refusal(fn () => $this->export($connection))
		);
	}

	public function testALinkAnsweredAsOneRecordIsReadAsAListOfOne(): void {
		$document = $this->export($this->connection(self::base(
			[['id' => 'mt', 'title' => 'Meldingen']],
			[
				'/api/v2/meta/tables/mt' => [200, ['title' => 'Meldingen', 'columns' => [
					['id' => 'c1', 'title' => 'Wijk', 'uidt' => 'LinkToAnotherRecord', 'colOptions' => ['type' => 'bt']],
				]]],
				'/api/v2/tables/mt/records?limit=1000&offset=0' => [200, ['list' => [['Id' => 7, 'Wijk' => ['Id' => 3]]], 'pageInfo' => ['isLastPage' => true]]],
				'/api/v2/tables/mt/links/c1/records/7?limit=1000&offset=0' => [200, ['list' => ['Id' => 3, 'Naam' => 'Centrum']]],
			]
		)));

		$this->assertSame([['Id' => 3]], $document['tables'][0]['records'][0]['Wijk']);
	}

	public function testANocoDbThatCannotBeReachedIsNamedByItsAddress(): void {
		$connection = $this->connection([], new RuntimeException('Connection refused for token t'));

		$message = $this->refusal(fn () => $this->export($connection));

		$this->assertSame('NocoDB at https://noco.example.org could not be reached.', $message);
	}

	public function testAServerErrorWhileRecordsAreReadIsNamedWithItsStatus(): void {
		$connection = $this->connection(self::base(
			[['id' => 'mt', 'title' => 'Wijken']],
			[
				'/api/v2/meta/tables/mt' => [200, ['title' => 'Wijken', 'columns' => []]],
				'/api/v2/tables/mt/records?limit=1000&offset=0' => [502, ['msg' => 'bad gateway']],
			]
		));

		$this->assertSame('NocoDB answered 502 while the base "pb" was read.', $this->refusal(fn () => $this->export($connection)));
	}
}
