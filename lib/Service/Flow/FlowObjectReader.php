<?php

/**
 * OpenRegister FlowObjectReader
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use Throwable;

/**
 * The flows a user may read, decided by the access rules of the `flow` objects.
 *
 * Unlike FlowObjectLookup, the engine's own read, this reads with RBAC and
 * multitenancy on: a flow object the user cannot read is not listed, and
 * opening it answers the same "does not exist" as a uuid that names nothing,
 * so a read is never an oracle for another organisation's flow ids.
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
 */
final class FlowObjectReader {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects The object store.
	 * @param FlowFromObject            $flows   Turns a `flow` object into its flow.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly FlowFromObject $flows = new FlowFromObject(),
	) {
	}//end __construct()

	/**
	 * The flow with this uuid, when the user may read its object.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return Flow The flow.
	 *
	 * @throws DoesNotExistException When no `flow` object has this uuid or the user may not read it.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
	 */
	public function find(string $uuid): Flow {
		try {
			$object = $this->objects->find(
				id: $uuid,
				options: new ObjectFindOptions(register: FlowObjectFields::REGISTER, schema: FlowObjectFields::SCHEMA, render: false),
				_rbac: true,
				_multitenancy: true
			);
		} catch (Throwable $e) {
			throw new DoesNotExistException('No such flow');
		}

		if ($object instanceof ObjectEntity === false) {
			throw new DoesNotExistException('No such flow');
		}

		return $this->flows->toFlow(object: $object);
	}//end find()

	/**
	 * The page size of a listing that asked for no limit.
	 *
	 * @var int
	 */
	public const UNBOUNDED_PAGE = 1000;

	/**
	 * The listing filters a flow object can be searched by.
	 *
	 * @var list<string>
	 */
	private const FILTERS = ['app', 'applicationSlug', 'enabled', 'slug', 'configuration'];

	/**
	 * One page of the flows the user may read.
	 *
	 * @param int                  $limit   The most flows to return.
	 * @param int                  $offset  How many to skip.
	 * @param array<string, mixed> $filters The `app`, `applicationSlug`, `enabled`, `slug` and `configuration`
	 *                                      filters, each null or absent for any; other keys are ignored.
	 *
	 * @return list<Flow> The flows.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
	 */
	public function list(int $limit, int $offset=0, array $filters=[]): array {
		$query = ['@self' => ['register' => FlowObjectFields::REGISTER, 'schema' => FlowObjectFields::SCHEMA], '_limit' => $limit, '_offset' => $offset];
		foreach (self::FILTERS as $filter) {
			if (($filters[$filter] ?? null) !== null) {
				$query[$filter] = $filters[$filter];
			}
		}

		$found = $this->objects->searchObjects(
			query: $query,
			_rbac: true,
			_multitenancy: true
		);
		if (is_array($found) === false) {
			return [];
		}

		$flows = [];
		foreach ($found as $object) {
			if ($object instanceof ObjectEntity) {
				$flows[] = $this->flows->toFlow(object: $object);
			}
		}

		return $flows;
	}//end list()
}//end class
