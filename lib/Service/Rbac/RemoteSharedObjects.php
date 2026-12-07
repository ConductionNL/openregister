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

		$shares = [];
		foreach ($found as $row) {
			$uuid = trim((string) ($row['name'] ?? ''), '/');
			if (UuidFormat::isCanonical(value: $uuid) === false) {
				// An ordinary shared folder, not an object's.
				continue;
			}

			$shares[] = [
				'id'     => (int) $row['id'],
				'uuid'   => $uuid,
				'remote' => rtrim((string) $row['remote'], '/'),
				'token'  => (string) $row['share_token'],
				'owner'  => (string) $row['owner'],
			];
		}

		return $shares;
	}//end incomingShares()

	/**
	 * Ask the origin for one granted object; null when it refuses or does not answer.
	 *
	 * @param array<string, string|int> $share The incoming share.
	 *
	 * @return array<string, mixed>|null The row, or null.
	 */
	private function fromOrigin(array $share): ?array {
		try {
			$response = $this->clients->newClient()->get(
				$share['remote'] . self::ORIGIN_PATH,
				[
					'headers' => [self::TOKEN_HEADER => $share['token'], 'Accept' => 'application/json'],
					'timeout' => self::TIMEOUT_SECONDS,
					'http_errors' => false,
				]
			);
		} catch (Throwable $error) {
			$this->logger->info(
				message: '[RemoteSharedObjects] The origin of a remote grant did not answer',
				context: ['remote' => $share['remote'], 'shareId' => $share['id'], 'exception' => $error->getMessage()]
			);
			return null;
		}

		if ($response->getStatusCode() !== 200) {
			return null;
		}

		$body = json_decode((string) $response->getBody(), true);
		if (is_array($body) === false || is_array($body['object'] ?? null) === false) {
			return null;
		}

		$object = $body['object'];
		if (($object['id'] ?? null) !== $share['uuid']) {
			// The origin answered for another object than the folder names: refuse it.
			return null;
		}

		return [
			'shareId'     => $share['id'],
			'id'          => $share['uuid'],
			'name'        => (string) ($object['@self']['name'] ?? $share['uuid']),
			'remote'      => $share['remote'],
			'owner'       => $share['owner'],
			'permissions' => (int) ($body['permissions'] ?? 0),
			'object'      => $object,
		];
	}//end fromOrigin()
}//end class
