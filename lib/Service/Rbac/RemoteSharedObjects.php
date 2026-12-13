<?php

/**
 * The objects other Nextcloud instances granted to a user here, read from their origin.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-remote-principal-reads-the-object-it-was-granted
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Formats\UuidFormat;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads, for one user on the receiving instance, the objects granted to them elsewhere.
 *
 * Core keeps every accepted incoming OCM share in `share_external`, with the
 * origin's address and the token the origin issued. A remote grant on an object
 * is such a share of the object's folder, named by the object's uuid. Each one
 * is asked of its origin with that token ({@see RemoteGrantObjectReader}), so the
 * origin decides every read and a revoked grant stops answering at once.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-remote-principal-reads-the-object-it-was-granted
 */
class RemoteSharedObjects {

	/**
	 * The header the origin reads the share token from.
	 *
	 * @var string
	 */
	public const TOKEN_HEADER = 'X-OpenRegister-Share-Token';

	/**
	 * The origin's route, relative to its base address.
	 *
	 * @var string
	 */
	private const ORIGIN_PATH = '/index.php/apps/openregister/api/federated/grants/object';

	/**
	 * Most incoming shares one listing asks of their origins.
	 *
	 * @var int
	 */
	private const MAX_SHARES = 50;

	/**
	 * Seconds one origin may take to answer.
	 *
	 * @var int
	 */
	private const TIMEOUT_SECONDS = 10;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db      Reads core's accepted incoming shares.
	 * @param IClientService  $clients Asks the origin.
	 * @param LoggerInterface $logger  Records an origin that did not answer.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly IClientService $clients,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Every object granted to the user from elsewhere that its origin still serves.
	 *
	 * @param string $userId The receiving user.
	 *
	 * @return list<array<string, mixed>> One row per object: `{ shareId, id, name, remote, owner, permissions, object }`.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-remote-principal-reads-the-object-it-was-granted
	 */
	public function forUser(string $userId): array {
		$rows = [];
		foreach ($this->incomingShares(userId: $userId, shareId: null) as $share) {
			$row = $this->fromOrigin(share: $share);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end forUser()

	/**
	 * One object granted to the user from elsewhere, or null when it is not theirs or not served.
	 *
	 * @param string  $userId  The receiving user.
	 * @param integer $shareId The incoming share's id here.
	 *
	 * @return array<string, mixed>|null The row, or null.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-remote-principal-reads-the-object-it-was-granted
	 */
	public function one(string $userId, int $shareId): ?array {
		foreach ($this->incomingShares(userId: $userId, shareId: $shareId) as $share) {
			return $this->fromOrigin(share: $share);
		}

		return null;
	}//end one()

	/**
	 * The user's accepted incoming shares whose name is an object uuid.
	 *
	 * @param string       $userId  The receiving user.
	 * @param integer|null $shareId One share only, or all of them.
	 *
	 * @return list<array<string, string|int>> `{ id, uuid, remote, token, owner }` per share.
	 */
	private function incomingShares(string $userId, ?int $shareId): array {
		$shares = [];
		foreach ($this->acceptedShareRows(userId: $userId, shareId: $shareId) as $row) {
			$share = $this->objectShare(row: $row);
			if ($share !== null) {
				$shares[] = $share;
			}
		}

		return $shares;
	}//end incomingShares()

	/**
	 * The raw rows of the user's accepted incoming shares; none when the table cannot be read.
	 *
	 * @param string       $userId  The receiving user.
	 * @param integer|null $shareId One share only, or all of them.
	 *
	 * @return list<array<string, mixed>> The `share_external` rows.
	 */
	private function acceptedShareRows(string $userId, ?int $shareId): array {
		$query = $this->acceptedSharesQuery(userId: $userId, shareId: $shareId);
		try {
			$result = $query->executeQuery();
			$found  = $result->fetchAll();
			$result->closeCursor();
		} catch (Throwable $error) {
			$this->logger->warning(
				message: '[RemoteSharedObjects] Could not read the incoming shares',
				context: ['exception' => $error->getMessage()]
			);
			return [];
		}

		return $found;
	}//end acceptedShareRows()

	/**
	 * The query for the user's accepted incoming shares, newest first.
	 *
	 * @param string       $userId  The receiving user.
	 * @param integer|null $shareId One share only, or all of them.
	 *
	 * @return IQueryBuilder The query, not yet run.
	 */
	private function acceptedSharesQuery(string $userId, ?int $shareId): IQueryBuilder {
		$query = $this->db->getQueryBuilder();
		$query->select('id', 'remote', 'share_token', 'name', 'owner')
			->from('share_external')
			->where($query->expr()->eq('user', $query->createNamedParameter($userId)))
			->andWhere($query->expr()->eq('accepted', $query->createNamedParameter(1, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'DESC')
			->setMaxResults(self::MAX_SHARES);
		if ($shareId !== null) {
			$query->andWhere($query->expr()->eq('id', $query->createNamedParameter($shareId, IQueryBuilder::PARAM_INT)));
		}

		return $query;
	}//end acceptedSharesQuery()

	/**
	 * One incoming share row as an object share; null for an ordinary shared folder.
	 *
	 * @param array<string, mixed> $row The `share_external` row.
	 *
	 * @return array<string, string|int>|null `{ id, uuid, remote, token, owner }`, or null.
	 */
	private function objectShare(array $row): ?array {
		$uuid = trim((string) ($row['name'] ?? ''), '/');
		if (UuidFormat::isCanonical(value: $uuid) === false) {
			// An ordinary shared folder, not an object's.
			return null;
		}

		return [
			'id'     => (int) $row['id'],
			'uuid'   => $uuid,
			'remote' => rtrim((string) $row['remote'], '/'),
			'token'  => (string) $row['share_token'],
			'owner'  => (string) $row['owner'],
		];
	}//end objectShare()

	/**
	 * Ask the origin for one granted object; null when it refuses or does not answer.
	 *
	 * @param array<string, string|int> $share The incoming share.
	 *
	 * @return array<string, mixed>|null The row, or null.
	 */
	private function fromOrigin(array $share): ?array {
		$body = $this->originAnswer(share: $share);
		if ($body === null) {
			return null;
		}

		if (($body['object']['id'] ?? null) !== $share['uuid']) {
			// The origin answered for another object than the folder names: refuse it.
			return null;
		}

		return $this->objectRow(share: $share, body: $body);
	}//end fromOrigin()

	/**
	 * The listing row of one granted object the origin served.
	 *
	 * @param array<string, string|int> $share The incoming share.
	 * @param array<string, mixed>      $body  The origin's answer, holding `object`.
	 *
	 * @return array<string, mixed> `{ shareId, id, name, remote, owner, permissions, object }`.
	 */
	private function objectRow(array $share, array $body): array {
		$object = $body['object'];
		return [
			'shareId'     => $share['id'],
			'id'          => $share['uuid'],
			'name'        => (string) ($object['@self']['name'] ?? $share['uuid']),
			'remote'      => $share['remote'],
			'owner'       => $share['owner'],
			'permissions' => (int) ($body['permissions'] ?? 0),
			'object'      => $object,
		];
	}//end objectRow()

	/**
	 * The origin's decoded answer for one share, holding an `object`; null otherwise.
	 *
	 * @param array<string, string|int> $share The incoming share.
	 *
	 * @return array<string, mixed>|null The decoded body, or null.
	 */
	private function originAnswer(array $share): ?array {
		$response = $this->askOrigin(share: $share);
		if ($response === null || $response->getStatusCode() !== 200) {
			return null;
		}

		return $this->decodedObjectAnswer(raw: (string) $response->getBody());
	}//end originAnswer()

	/**
	 * Decode an origin's answer; null unless it is a JSON object holding an `object`.
	 *
	 * @param string $raw The response body.
	 *
	 * @return array<string, mixed>|null The decoded body, or null.
	 */
	private function decodedObjectAnswer(string $raw): ?array {
		$body = json_decode($raw, true);
		if (is_array($body) === false || is_array($body['object'] ?? null) === false) {
			return null;
		}

		return $body;
	}//end decodedObjectAnswer()

	/**
	 * Send the share token to the origin; null when it does not answer.
	 *
	 * @param array<string, string|int> $share The incoming share.
	 *
	 * @return IResponse|null The origin's response, or null.
	 */
	private function askOrigin(array $share): ?IResponse {
		try {
			return $this->clients->newClient()->get($share['remote'] . self::ORIGIN_PATH, $this->originRequestOptions(token: (string) $share['token']));
		} catch (Throwable $error) {
			$this->logger->info(
				message: '[RemoteSharedObjects] The origin of a remote grant did not answer',
				context: ['remote' => $share['remote'], 'shareId' => $share['id'], 'exception' => $error->getMessage()]
			);
			return null;
		}
	}//end askOrigin()

	/**
	 * The request options for asking an origin: the share token, JSON, a timeout, no throw on 4xx/5xx.
	 *
	 * @param string $token The share token.
	 *
	 * @return array<string, mixed> The client options.
	 */
	private function originRequestOptions(string $token): array {
		return [
			'headers' => [self::TOKEN_HEADER => $token, 'Accept' => 'application/json'],
			'timeout' => self::TIMEOUT_SECONDS,
			'http_errors' => false,
		];
	}//end originRequestOptions()
}//end class
