<?php

/**
 * The objects other people shared with the caller, across every register.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-caller-can-list-what-was-shared-with-them
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolverInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * `GET /api/shared-with-me/objects`: what the `shared-with-me` dashboard widget lists.
 *
 * The grant list names object uuids only. Each one is then read again through the
 * ordinary object read, with RBAC and the organisation boundary ON, so this list
 * can never show an object the caller could not open on its own page: a grant
 * narrows access inside a tenant and never crosses one (design D7, task 6.3).
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-caller-can-list-what-was-shared-with-them
 */
class ObjectsSharedWithMeController extends Controller {

	/**
	 * Most rows one call answers; a widget shows a handful, the rest is `total`.
	 *
	 * @var int
	 */
	private const MAX_LIMIT = 50;

	/**
	 * Constructor.
	 *
	 * @param IRequest                     $request The request.
	 * @param IUserSession                 $session The signed-in caller.
	 * @param ObjectGrantResolverInterface $grants  The object grants the caller holds.
	 * @param MagicMapperInterface         $objects Object reads across the register tables.
	 * @param LoggerInterface              $logger  Logs a failed read without its data.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $session,
		private readonly ObjectGrantResolverInterface $grants,
		private readonly MagicMapperInterface $objects,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The objects shared with the caller, newest change first.
	 *
	 * Query `_limit` (1 to 50, default 10). Answers `{ results, total }`; every row is
	 * `{ id, name, register, schema, permissions, updated }`, `register` and `schema`
	 * each `{ id, slug, title }`, so a consumer can open the object's own page.
	 *
	 * @return JSONResponse The rows, 401 without a session, 500 on a failed read.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-caller-can-list-what-was-shared-with-them
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$uid = $this->session->getUser()?->getUID();
		if ($uid === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$granted = $this->grants->grantedObjectUuidsFor(userId: $uid, action: 'read');
		if (empty($granted) === true) {
			return new JSONResponse(['results' => [], 'total' => 0]);
		}

		try {
			$rows = $this->readableRows(granted: $granted);
		} catch (Throwable $error) {
			$this->logger->error(
				message: '[ObjectsSharedWithMe] listing failed',
				context: ['file' => __FILE__, 'line' => __LINE__, 'exception' => $error::class]
			);
			return new JSONResponse(['message' => 'Unable to list shared objects'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		usort($rows, static fn (array $a, array $b): int => strcmp((string) $b['updated'], (string) $a['updated']));

		return new JSONResponse(
			[
				'results' => array_slice($rows, 0, $this->limit()),
				'total'   => count($rows),
			]
		);
	}//end index()

	/**
	 * One row per granted object the caller can still read, the organisation boundary included.
	 *
	 * @param array<string, int> $granted Object uuid => permission bitmask.
	 *
	 * @return list<array<string, mixed>> The rows.
	 */
	private function readableRows(array $granted): array {
		$located = $this->objects->findMultipleAcrossAllMagicTables(uuids: array_keys($granted));

		$rows = [];
		foreach ($located as $hit) {
			if ($hit instanceof ObjectEntity === false || $hit->getUuid() === null) {
				continue;
			}

			$row = $this->readableRow(uuid: $hit->getUuid(), registerId: $hit->getRegister());
			if ($row === null) {
				continue;
			}

			$row['permissions'] = ($granted[$row['id']] ?? 0);
			$rows[] = $row;
		}

		return $rows;
	}//end readableRows()

	/**
	 * Read one object as the caller (RBAC and tenancy on); null when that read refuses it.
	 *
	 * @param string      $uuid       The object.
	 * @param string|null $registerId The register the batch lookup found it in.
	 *
	 * @return array<string, mixed>|null The row, or null.
	 */
	private function readableRow(string $uuid, ?string $registerId): ?array {
		$scope = null;
		if ($registerId !== null && ctype_digit($registerId) === true) {
			$scope = (int) $registerId;
		}

		try {
			$found = $this->objects->findAcrossAllSources(identifier: $uuid, registerIdScope: $scope);
		} catch (Throwable) {
			// Not readable as the caller (outside the organisation, revoked meanwhile, gone).
			return null;
		}

		$object   = $found['object'];
		$register = $found['register'];
		$schema   = $found['schema'];
		$updated  = $object->getUpdated();

		return [
			'id'       => $object->getUuid(),
			'name'     => ($object->getName() ?? $object->getUuid()),
			'register' => [
				'id'    => $register?->getId(),
				'slug'  => $register?->getSlug(),
				'title' => $register?->getTitle(),
			],
			'schema'   => [
				'id'    => $schema?->getId(),
				'slug'  => $schema?->getSlug(),
				'title' => $schema?->getTitle(),
			],
			'updated'  => $updated?->format(format: DATE_ATOM),
		];
	}//end readableRow()

	/**
	 * The `_limit` query parameter, clamped to 1..MAX_LIMIT.
	 *
	 * @return int The limit.
	 */
	private function limit(): int {
		$limit = (int) ($this->request->getParam(key: '_limit', default: 10));

		return max(1, min(self::MAX_LIMIT, $limit));
	}//end limit()
}//end class
