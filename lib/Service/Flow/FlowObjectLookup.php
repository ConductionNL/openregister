<?php

/**
 * OpenRegister FlowObjectLookup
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\Flow\FlowLookupInterface;
use OCA\OpenRegister\Db\Flow\TriggerLookup;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use Throwable;

/**
 * Finds flows in the `flow` objects, with the same answers as the table lookup.
 *
 * Like the table lookup it is the engine's own read: it applies no RBAC and no
 * multitenancy, because a trigger fires for every organisation and the callers
 * restrict by organisation themselves. What a user may list or open is decided
 * where the user asks, not here.
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
 */
final class FlowObjectLookup implements FlowLookupInterface {

	/**
	 * The most flow objects one trigger question reads.
	 *
	 * @var int
	 */
	private const TRIGGER_LIMIT = 1000;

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
	 * Find a flow by its public uuid. Not organisation-scoped.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return Flow The flow.
	 *
	 * @throws DoesNotExistException When no `flow` object has this uuid.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function findByUuid(string $uuid): Flow {
		try {
			$object = $this->objects->find(
				id: $uuid,
				options: new ObjectFindOptions(register: FlowObjectFields::REGISTER, schema: FlowObjectFields::SCHEMA, render: false, audit: false),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			throw new DoesNotExistException('No flow object '.$uuid.': '.$e->getMessage());
		}

		if ($object instanceof ObjectEntity === false) {
			throw new DoesNotExistException('No flow object '.$uuid);
		}

		return $this->flows->toFlow(object: $object);
	}//end findByUuid()

	/**
	 * The stored flow a schema declares under this name: the first one found.
	 *
	 * @param string $name       The declared flow's name.
	 * @param string $schemaSlug The declaring schema's slug.
	 *
	 * @return Flow|null The flow, or null when none is stored.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function findDeclared(string $name, string $schemaSlug): ?Flow {
		foreach ($this->search(filters: ['name' => $name, 'triggerSchema' => $schemaSlug], limit: 1) as $object) {
			return $this->flows->toFlow(object: $object);
		}

		return null;
	}//end findDeclared()

	/**
	 * The enabled flows wired to one trigger.
	 *
	 * An empty register or schema restriction on a flow means any, as in the table lookup.
	 *
	 * @param TriggerLookup $lookup The trigger, the subject's register and schema, and the organisation.
	 *
	 * @return array<int, Flow> The candidate flows.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function findByTrigger(TriggerLookup $lookup): array {
		$found = [];
		foreach ($this->search(filters: ['trigger' => $lookup->trigger], limit: self::TRIGGER_LIMIT) as $object) {
			$flow = $this->flows->toFlow(object: $object);
			if (self::matches(flow: $flow, lookup: $lookup) === true) {
				$found[] = $flow;
			}
		}

		return $found;
	}//end findByTrigger()

	/**
	 * Whether a flow listening to the trigger answers this lookup.
	 *
	 * @param Flow          $flow   The flow.
	 * @param TriggerLookup $lookup The lookup.
	 *
	 * @return bool True when it is enabled, its restrictions allow the subject and it is in the organisation.
	 */
	private static function matches(Flow $flow, TriggerLookup $lookup): bool {
		if ($flow->getEnabled() !== true) {
			return false;
		}

		if ($lookup->organisation !== null && $lookup->organisation !== '' && $flow->getOrganisation() !== $lookup->organisation) {
			return false;
		}

		return self::allows(restriction: $flow->getTriggerRegister(), value: $lookup->register)
			&& self::allows(restriction: $flow->getTriggerSchema(), value: $lookup->schema);
	}//end matches()

	/**
	 * Whether a flow's register or schema restriction allows the subject's: empty allows any.
	 *
	 * @param string|null $restriction The flow's restriction.
	 * @param string|null $value       The subject's slug, null when the trigger is not object-scoped.
	 *
	 * @return bool
	 */
	private static function allows(?string $restriction, ?string $value): bool {
		return $restriction === null || $restriction === '' || $value === null || $value === '' || $restriction === $value;
	}//end allows()

	/**
	 * The `flow` objects whose properties equal the filters, without RBAC or multitenancy.
	 *
	 * @param array<string, string> $filters Property filters.
	 * @param int                   $limit   The most objects to read.
	 *
	 * @return list<ObjectEntity>
	 */
	private function search(array $filters, int $limit): array {
		$found = $this->objects->searchObjects(
			query: ['@self' => ['register' => FlowObjectFields::REGISTER, 'schema' => FlowObjectFields::SCHEMA], '_limit' => $limit] + $filters,
			_rbac: false,
			_multitenancy: false
		);
		if (is_array($found) === false) {
			return [];
		}

		return array_values(array_filter($found, static fn (mixed $object): bool => $object instanceof ObjectEntity));
	}//end search()
}//end class
