<?php

/**
 * NocoDbApiClient: the GETs of one NocoDB API session, decoded or refused.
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
 * Sends GETs to the NocoDB API a NocoDbSession names, with its token, and turns every
 * answer into decoded JSON or a refusal that names what went wrong. It lives for one
 * export call only, with the reader that owns it.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
final class NocoDbApiClient {

	/**
	 * Constructor.
	 *
	 * @param IClientService $clients Nextcloud's HTTP client (it refuses local addresses unless the instance allows them).
	 * @param NocoDbSession  $session The checked address, base id and token.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function __construct(
		private readonly IClientService $clients,
		private readonly NocoDbSession $session,
	) {
	}//end __construct()

	/**
	 * One GET on the NocoDB API, decoded.
	 *
	 * @param string        $path    The path with query.
	 *
	 * @return array<string, mixed> The decoded answer.
	 *
	 * @throws InvalidArgumentException When NocoDB refuses or answers something else than JSON.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function get(string $path): array {
		$response = $this->request(path: $path);

		return $this->decodedAnswer(response: $response, path: $path);
	}//end get()

	/**
	 * Send one GET to the NocoDB API with the session's token.
	 *
	 * @param string        $path    The path with query.
	 *
	 * @return IResponse The answer, whatever its status.
	 *
	 * @throws InvalidArgumentException When NocoDB cannot be reached.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	private function request(string $path): IResponse {
		try {
			return $this->clients->newClient()->get(
				$this->session->address.$path,
				[
					'headers'     => ['xc-token' => $this->session->token, 'Accept' => 'application/json'],
					'timeout'     => 30,
					'http_errors' => false,
				]
			);
		} catch (Throwable $exception) {
			throw new InvalidArgumentException('NocoDB at '.$this->session->address.' could not be reached.');
		}
	}//end request()

	/**
	 * A NocoDB answer decoded, or the refusal that names what went wrong.
	 *
	 * @param IResponse $response The answer.
	 * @param string    $path     The path with query.
	 *
	 * @return array<string, mixed> The decoded answer.
	 *
	 * @throws InvalidArgumentException When NocoDB refuses or answers something else than JSON.
	 */
	private function decodedAnswer(IResponse $response, string $path): array {
		$status  = $response->getStatusCode();
		$baseId  = $this->session->baseId;
		$decoded = json_decode((string) $response->getBody(), true);
		if (in_array($status, [401, 403], true) === true) {
			throw new InvalidArgumentException('NocoDB refused the token for base "'.$baseId.'".');
		}

		if (self::isNoBase(status: $status, path: $path) === true) {
			throw new InvalidArgumentException('NocoDB has no base "'.$baseId.'" this token can read.');
		}

		if ($status >= 300 || is_array($decoded) === false) {
			throw new InvalidArgumentException($this->unreadable(status: $status, path: $path));
		}

		return $decoded;
	}//end decodedAnswer()

	/**
	 * Whether an answer's status says the base does not exist for this token: a 404, or a 400 on a base's
	 * meta path. A success without JSON there says the same; unreadable() names that one.
	 *
	 * @param int    $status The HTTP status.
	 * @param string $path   The path with query.
	 *
	 * @return bool
	 */
	private static function isNoBase(int $status, string $path): bool {
		if ($status === 404) {
			return true;
		}

		if (str_contains($path, '/meta/bases/') === false) {
			return false;
		}

		return $status === 400;
	}//end isNoBase()

	/**
	 * The refusal for an answer that is not a usable JSON success. On a base's meta path a success
	 * without JSON means the base does not exist (NocoDB answers an unknown base id with 200 and an
	 * empty body); anything else names its status.
	 *
	 * @param int    $status The HTTP status.
	 * @param string $path   The path with query.
	 *
	 * @return string The message.
	 */
	private function unreadable(int $status, string $path): string {
		$baseId = $this->session->baseId;
		if ($status < 300 && str_contains($path, '/meta/bases/') === true) {
			return 'NocoDB has no base "'.$baseId.'" this token can read.';
		}

		return 'NocoDB answered '.$status.' while the base "'.$baseId.'" was read.';
	}//end unreadable()
}//end class
