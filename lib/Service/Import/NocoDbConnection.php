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
		$session  = new NocoDbSession(address: self::address(address: $address), baseId: self::baseId(baseId: $baseId), token: self::token(token: $token));
		$document = (new NocoDbApiReader(clients: $this->clients, session: $session))->base();

		$path = tempnam(sys_get_temp_dir(), 'or_nocodb_');
		if ($path === false || file_put_contents($path, (string) json_encode($document)) === false) {
			throw new InvalidArgumentException('The base read from NocoDB could not be kept for the import.');
		}

		return $path;
	}//end export()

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
