<?php

/**
 * OpenRegister FlowLookupSource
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
use OCA\OpenRegister\Db\Flow\FlowLookupInterface;
use OCA\OpenRegister\Db\Flow\TriggerLookup;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;

/**
 * The engine's flow lookup, read from the flow table or from the `flow` objects.
 *
 * The app setting `flows_read_from_objects` chooses: off (the default) reads the
 * flow table as before; on reads the `flow` objects through FlowObjectLookup.
 * An administrator turns it on once `occ openregister:flows:to-objects --apply`
 * has copied every flow, so no installation loses a flow by the move. The
 * setting is read on every question; a server that caches app settings picks up
 * a change made with occ once that cache is refreshed.
 * The object lookup is taken from the container only when the setting is on:
 * it needs the object store, whose own graph reaches the flow engine, so
 * resolving it up front could close a construction cycle.
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
 */
final class FlowLookupSource implements FlowLookupInterface {

	/**
	 * The app id the setting belongs to.
	 *
	 * @var string
	 */
	public const APP_ID = 'openregister';

	/**
	 * The setting that makes the engine read flows from the `flow` objects.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'flows_read_from_objects';

	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface $table     The flow table.
	 * @param IAppConfig          $appConfig Holds the setting.
	 * @param ContainerInterface  $container Gives the `flow` object lookup when the setting is on.
	 */
	public function __construct(
		private readonly FlowMapperInterface $table,
		private readonly IAppConfig $appConfig,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Find a flow by its public uuid in the chosen store. Not organisation-scoped.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return Flow The flow.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function findByUuid(string $uuid): Flow {
		return $this->source()->findByUuid($uuid);
	}//end findByUuid()

	/**
	 * The stored flow a schema declares under this name, in the chosen store.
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
		return $this->source()->findDeclared($name, $schemaSlug);
	}//end findDeclared()

	/**
	 * The enabled flows wired to one trigger, in the chosen store.
	 *
	 * @param TriggerLookup $lookup The trigger, the subject's register and schema, and the organisation.
	 *
	 * @return array<int, Flow> The candidate flows.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function findByTrigger(TriggerLookup $lookup): array {
		return $this->source()->findByTrigger($lookup);
	}//end findByTrigger()

	/**
	 * The flow a user opens, read with the `flow` object's access rules.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return Flow The flow.
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When there is no such flow or the user may not read it.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
	 */
	public function findReadable(string $uuid): Flow {
		return $this->container->get(FlowObjectReader::class)->find($uuid);
	}//end findReadable()

	/**
	 * One page of the flows a user lists, read with the `flow` objects' access rules.
	 *
	 * @param int                  $limit   The most flows to return.
	 * @param int                  $offset  How many to skip.
	 * @param array<string, mixed> $filters The listing filters.
	 *
	 * @return list<Flow> The flows.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
	 */
	public function listReadable(int $limit, int $offset, array $filters): array {
		return $this->container->get(FlowObjectReader::class)->list($limit, $offset, $filters);
	}//end listReadable()

	/**
	 * Whether the engine reads flows from the `flow` objects.
	 *
	 * @return bool True when the setting is on.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
	 */
	public function readsObjects(): bool {
		return $this->appConfig->getValueBool(self::APP_ID, self::CONFIG_KEY, false);
	}//end readsObjects()

	/**
	 * The store the setting chooses.
	 *
	 * @return FlowLookupInterface
	 */
	private function source(): FlowLookupInterface {
		if ($this->readsObjects() === true) {
			return $this->container->get(FlowObjectLookup::class);
		}

		return $this->table;
	}//end source()
}//end class
