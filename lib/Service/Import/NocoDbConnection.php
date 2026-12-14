<?php

/**
 * NocoDbConnection: read a running NocoDB base with a personal API token.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use InvalidArgumentException;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use Throwable;

/**
 * Reads a base from NocoDB's REST API (v2) and writes it in the shape of a
 * NocoDB base export, so the export reader, the plan and the import job read
 * it unchanged.
 *
 * The token is sent as `xc-token` and only lives in the call: it is not
 * stored, not written to the file and not named in an error. Link fields come
 * back from the records list as a count, so their ids are read per record
 * from the links endpoint.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
class NocoDbConnection {

	/**
	 * The most rows read from one base; a larger base is imported from its export.
	 *
	 * @var int
	 */
	public const MAX_ROWS = 100000;

	/**
	 * Rows per page of the records and links endpoints.
	 *
	 * @var int
	 */
	private const PAGE = 1000;

	/**
	 * NocoDB's link column types.
	 *
	 * @var array<int, string>
	 */
	private const LINKS = ['LinkToAnotherRecord', 'Links'];

	/**
	 * Constructor.
	 *
	 * @param IClientService $clients Nextcloud's HTTP client (it refuses local addresses unless the instance allows them).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function __construct(
		private readonly IClientService $clients,
	) {
	}//end __construct()

	/**
	 * Read the base and write it to a temporary file in NocoDB's export shape.
	 *
	 * @param string $address The NocoDB address, for example https://app.nocodb.com.
	 * @param string $baseId  The base id (starts with `p`).
	 * @param string $token   The personal API token; used for this call only.
	 *
	 * @return string Path of the temporary file; the caller removes it.
	 *
	 * @throws InvalidArgumentException When the input is incomplete, NocoDB refuses or the base cannot be read.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function export(string $address, string $baseId, string $token): string {
		$document = $this->base(
			session: new NocoDbSession(address: self::address(address: $address), baseId: self::baseId(baseId: $baseId), token: self::token(token: $token))
		);

		$path = tempnam(sys_get_temp_dir(), 'or_nocodb_');
		if ($path === false || file_put_contents($path, (string) json_encode($document)) === false) {
			throw new InvalidArgumentException('The base read from NocoDB could not be kept for the import.');
		}

		return $path;
	}//end export()

	/**
	 * Read the base: title, tables with columns and views, and every record.
	 *
	 * @param NocoDbSession $session The checked address, base id and token.
	 *
	 * @return array<string, mixed> The base in the export's shape.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private function base(NocoDbSession $session): array {
		$baseId = $session->baseId;
		$base   = $this->get(session: $session, path: '/api/v2/meta/bases/'.$baseId);
		$listed = $this->get(session: $session, path: '/api/v2/meta/bases/'.$baseId.'/tables');
		$tables = $this->tables(session: $session, entries: (array) ($listed['list'] ?? []));
		if ($tables === []) {
			throw new InvalidArgumentException('The NocoDB base "'.$baseId.'" holds no tables.');
		}

		return ['title' => (string) ($base['title'] ?? $baseId), 'tables' => $tables];
	}//end base()

	/**
	 * Read every listed table that carries an id, within the row limit.
	 *
	 * @param NocoDbSession     $session The address, base id and token.
	 * @param array<int, mixed> $entries The tables as the base lists them.
	 *
	 * @return array<int, array<string, mixed>> The tables in the export's shape.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private function tables(NocoDbSession $session, array $entries): array {
		$tables = [];
		$rows   = 0;
		foreach ($entries as $entry) {
			$table = $this->table(session: $session, entry: $entry, budget: (self::MAX_ROWS - $rows));
			if ($table === null) {
				continue;
			}

			$rows    += count($table['records']);
			$tables[] = $table;
		}

		return $tables;
	}//end tables()

	/**
	 * Read one table: its meta, its records and their links.
	 *
	 * @param NocoDbSession $session The address, base id and token.
	 * @param mixed         $entry   The table as the base lists it.
	 * @param int           $budget  How many rows may still be read.
	 *
	 * @return array<string, mixed>|null The table in the export's shape, or null when it carries no id.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private function table(NocoDbSession $session, mixed $entry, int $budget): ?array {
		$tableId = (string) ($entry['id'] ?? '');
		if ($tableId === '') {
			return null;
		}

		$meta    = $this->get(session: $session, path: '/api/v2/meta/tables/'.rawurlencode($tableId));
		$records = $this->records(session: $session, tableId: $tableId, budget: $budget);
		return [
			'id'      => $tableId,
			'title'   => (string) ($meta['title'] ?? $entry['title'] ?? $tableId),
			'columns' => (array) ($meta['columns'] ?? []),
			'views'   => (array) ($meta['views'] ?? []),
			'records' => $this->withLinks(session: $session, tableId: $tableId, meta: $meta, records: $records),
		];
	}//end table()

	/**
	 * Every record of one table as listed (link fields still hold a count).
	 *
	 * @param NocoDbSession $session The address, base id and token.
	 * @param string        $tableId The table id.
	 * @param int           $budget  How many rows may still be read.
	 *
	 * @return array<int, array<string, mixed>> The records.
	 *
	 * @throws InvalidArgumentException When the table holds more rows than the budget.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private function records(NocoDbSession $session, string $tableId, int $budget): array {
		$records = [];
		$offset  = 0;
		do {
			$page    = $this->get(session: $session, path: '/api/v2/tables/'.rawurlencode($tableId).'/records'.self::pageQuery(offset: $offset));
			$list    = (array) ($page['list'] ?? []);
			$records = [...$records, ...self::arrayRows(list: $list)];
			if (count($records) > $budget) {
				throw self::tooManyRows(baseId: $session->baseId);
			}

			$offset += count($list);
		} while (self::isLastPage(page: $page, list: $list) === false);

		return $records;
	}//end records()

	/**
	 * The query of one page of a NocoDB list, from an offset.
	 *
	 * @param int $offset How many entries earlier pages held.
	 *
	 * @return string The query string, with its leading `?`.
	 */
	private static function pageQuery(int $offset): string {
		return '?limit='.self::PAGE.'&offset='.$offset;
	}//end pageQuery()

	/**
	 * The refusal of a base that holds more rows than one import reads.
	 *
	 * @param string $baseId The base id, for the message.
	 *
	 * @return InvalidArgumentException The refusal to throw.
	 */
	private static function tooManyRows(string $baseId): InvalidArgumentException {
		return new InvalidArgumentException(
			'The NocoDB base "'.$baseId.'" holds more than '.self::MAX_ROWS.' rows; import it from its export instead.'
		);
	}//end tooManyRows()

	/**
	 * The records of one table with each link field as the list of linked ids.
	 *
	 * @param NocoDbSession                    $session The address, base id and token.
	 * @param string                           $tableId The table id.
	 * @param array<string, mixed>             $meta    The table's meta (columns).
	 * @param array<int, array<string, mixed>> $records The records as listed.
	 *
	 * @return array<int, array<string, mixed>> The records.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private function withLinks(NocoDbSession $session, string $tableId, array $meta, array $records): array {
		foreach (self::linkColumns(meta: $meta) as $columnId => $title) {
			$links = '/api/v2/tables/'.rawurlencode($tableId).'/links/'.rawurlencode((string) $columnId).'/records/';
			foreach ($records as $index => $record) {
				$records[$index][$title] = $this->linked(session: $session, links: $links, record: $record, title: $title);
			}
		}

		return $records;
	}//end withLinks()

	/**
	 * The ids one record links to through one link column.
	 *
	 * @param NocoDbSession        $session The address, base id and token.
	 * @param string               $links   The link column's records path, up to the record id.
	 * @param array<string, mixed> $record  The record as listed (the link field holds a count or the linked record).
	 * @param string               $title   The link column's title.
	 *
	 * @return array<int, array{Id: mixed}> The linked records by id.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private function linked(NocoDbSession $session, string $links, array $record, string $title): array {
		if (self::hasLinks(record: $record, title: $title) === false) {
			return [];
		}

		$linked = [];
		$offset = 0;
		do {
			$page   = $this->get(session: $session, path: $links.rawurlencode((string) $record['Id']).self::pageQuery(offset: $offset));
			$list   = self::pageList(page: $page);
			$linked = [...$linked, ...self::idsOf(list: $list)];

			$offset += count($list);
		} while (self::isLastPage(page: $page, list: $list) === false);

		return $linked;
	}//end linked()

	/**
	 * Whether a listed record has an id and a link field that names any link.
	 *
	 * @param array<string, mixed> $record The record as listed.
	 * @param string               $title  The link column's title.
	 *
	 * @return bool
	 */
	private static function hasLinks(array $record, string $title): bool {
		return isset($record['Id']) === true && in_array(($record[$title] ?? null), [null, 0, []], true) === false;
	}//end hasLinks()

	/**
	 * Whether a page is the last: NocoDB says so, or it came back empty.
	 *
	 * @param array<string, mixed> $page The decoded page.
	 * @param array<int, mixed>    $list The page's records.
	 *
	 * @return bool
	 */
	private static function isLastPage(array $page, array $list): bool {
		return ($page['pageInfo']['isLastPage'] ?? true) === true || $list === [];
	}//end isLastPage()

	/**
	 * The records of a list that are records (arrays).
	 *
	 * @param array<mixed> $list The listed entries.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function arrayRows(array $list): array {
		$rows = [];
		foreach ($list as $record) {
			if (is_array($record) === true) {
				$rows[] = $record;
			}
		}

		return $rows;
	}//end arrayRows()

	/**
	 * A page's records as a list; a single record answered on its own is wrapped.
	 *
	 * @param array<string, mixed> $page The decoded page.
	 *
	 * @return array<int, mixed>
	 */
	private static function pageList(array $page): array {
		$list = (array) ($page['list'] ?? []);
		if (array_is_list($list) === false) {
			return [$list];
		}

		return $list;
	}//end pageList()

	/**
	 * The ids of the records in a list that carry one.
	 *
	 * @param array<int, mixed> $list The records.
	 *
	 * @return array<int, array{Id: mixed}>
	 */
	private static function idsOf(array $list): array {
		$ids = [];
		foreach ($list as $target) {
			if (is_array($target) === true && isset($target['Id']) === true) {
				$ids[] = ['Id' => $target['Id']];
			}
		}

		return $ids;
	}//end idsOf()

	/**
	 * The stored link columns of a table, by column id.
	 *
	 * @param array<string, mixed> $meta The table's meta.
	 *
	 * @return array<string, string> Column id => title.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private static function linkColumns(array $meta): array {
		$links = [];
		foreach ((array) ($meta['columns'] ?? []) as $column) {
			if (self::isStoredLink(column: $column) === true) {
				$links[(string) ($column['id'] ?? '')] = (string) ($column['title'] ?? '');
			}
		}

		unset($links['']);
		return $links;
	}//end linkColumns()

	/**
	 * Whether a column is a link the records store: a link type, not a system
	 * column and not the has-many side of a relation.
	 *
	 * @param mixed $column The column as listed.
	 *
	 * @return bool
	 */
	private static function isStoredLink(mixed $column): bool {
		if (is_array($column) === false || in_array(($column['uidt'] ?? ''), self::LINKS, true) === false) {
			return false;
		}

		return in_array(($column['system'] ?? false), [true, 1, '1'], true) === false && ($column['colOptions']['type'] ?? '') !== 'hm';
	}//end isStoredLink()

	/**
	 * One GET on the NocoDB API, decoded.
	 *
	 * @param NocoDbSession $session The address, base id (for messages) and token.
	 * @param string        $path    The path with query.
	 *
	 * @return array<string, mixed> The decoded answer.
	 *
	 * @throws InvalidArgumentException When NocoDB refuses or answers something else than JSON.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private function get(NocoDbSession $session, string $path): array {
		$response = $this->request(session: $session, path: $path);

		return self::decodedAnswer(
			status: $response->getStatusCode(),
			body: (string) $response->getBody(),
			path: $path,
			baseId: $session->baseId
		);
	}//end get()

	/**
	 * Send one GET to the NocoDB API with the session's token.
	 *
	 * @param NocoDbSession $session The address and token.
	 * @param string        $path    The path with query.
	 *
	 * @return IResponse The answer, whatever its status.
	 *
	 * @throws InvalidArgumentException When NocoDB cannot be reached.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private function request(NocoDbSession $session, string $path): IResponse {
		try {
			return $this->clients->newClient()->get(
				$session->address.$path,
				[
					'headers'     => ['xc-token' => $session->token, 'Accept' => 'application/json'],
					'timeout'     => 30,
					'http_errors' => false,
				]
			);
		} catch (Throwable $exception) {
			throw new InvalidArgumentException('NocoDB at '.$session->address.' could not be reached.');
		}
	}//end request()

	/**
	 * A NocoDB answer decoded, or the refusal that names what went wrong.
	 *
	 * @param int    $status  The HTTP status.
	 * @param string $body    The body.
	 * @param string $path    The path with query.
	 * @param string $baseId  The base id, for messages.
	 *
	 * @return array<string, mixed> The decoded answer.
	 *
	 * @throws InvalidArgumentException When NocoDB refuses or answers something else than JSON.
	 */
	private static function decodedAnswer(int $status, string $body, string $path, string $baseId): array {
		$decoded = json_decode($body, true);
		if (in_array($status, [401, 403], true) === true) {
			throw new InvalidArgumentException('NocoDB refused the token for base "'.$baseId.'".');
		}

		if (self::isNoBase(status: $status, path: $path, isJson: is_array($decoded)) === true) {
			throw new InvalidArgumentException('NocoDB has no base "'.$baseId.'" this token can read.');
		}

		if ($status >= 300 || is_array($decoded) === false) {
			throw new InvalidArgumentException('NocoDB answered '.$status.' while the base "'.$baseId.'" was read.');
		}

		return $decoded;
	}//end decodedAnswer()

	/**
	 * Whether an answer says the base does not exist for this token: a 404, or on a base's
	 * meta path a 400 or a success without JSON (NocoDB answers an unknown base id with 200 and an empty body).
	 *
	 * @param int    $status The HTTP status.
	 * @param string $path   The path with query.
	 * @param bool   $isJson Whether the body decoded to JSON.
	 *
	 * @return bool
	 */
	private static function isNoBase(int $status, string $path, bool $isJson): bool {
		if ($status === 404) {
			return true;
		}

		if (str_contains($path, '/meta/bases/') === false) {
			return false;
		}

		return $status === 400 || ($status < 300 && $isJson === false);
	}//end isNoBase()

	/**
	 * The address, checked: http or https, no credentials, no trailing slash.
	 *
	 * @param string $address The address as typed.
	 *
	 * @return string The address.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private static function address(string $address): string {
		$address = rtrim(trim($address), '/');
		if (self::isWebAddress(address: $address) === false) {
			throw new InvalidArgumentException('The NocoDB address must be an http or https address, for example https://app.nocodb.com.');
		}

		return $address;
	}//end address()

	/**
	 * Whether an address parses as http or https with a host, and no credentials or query.
	 *
	 * @param string $address The trimmed address.
	 *
	 * @return bool
	 */
	private static function isWebAddress(string $address): bool {
		$parts = parse_url($address);
		if ($address === '' || is_array($parts) === false) {
			return false;
		}

		return self::isBareWebOrigin(parts: $parts);
	}//end isWebAddress()

	/**
	 * Whether parsed address parts name an http or https host, with no credentials or query.
	 *
	 * @param array<string, mixed> $parts The parsed address.
	 *
	 * @return bool
	 */
	private static function isBareWebOrigin(array $parts): bool {
		return in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true) === true
			&& ($parts['host'] ?? '') !== '' && isset($parts['user']) === false && isset($parts['query']) === false;
	}//end isBareWebOrigin()

	/**
	 * The base id, checked.
	 *
	 * @param string $baseId The base id as typed.
	 *
	 * @return string The base id.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private static function baseId(string $baseId): string {
		$baseId = trim($baseId);
		if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $baseId) !== 1) {
			throw new InvalidArgumentException('Name the NocoDB base by its id, as in the base\'s address (for example p8x3k2m9q1w7e5r).');
		}

		return $baseId;
	}//end baseId()

	/**
	 * The token, checked to be present.
	 *
	 * @param string $token The token.
	 *
	 * @return string The token.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private static function token(string $token): string {
		$token = trim($token);
		if ($token === '') {
			throw new InvalidArgumentException('A personal API token is needed to read the NocoDB base.');
		}

		return $token;
	}//end token()
}//end class
