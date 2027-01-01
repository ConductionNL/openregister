<?php

/**
 * OpenRegister FlowObjectCopy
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
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * Copies each row of the flow table into an object of the `flow` schema, with the same uuid.
 *
 * The table stays the store the engine reads; this only makes the objects exist,
 * so a later change can read them. A flow whose uuid already has an object is left
 * alone, which makes a second run copy nothing.
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
 */
class FlowObjectCopy {
	/**
	 * The register the `flow` schema lives in (lib/Settings/flow_register.json).
	 *
	 * @var string
	 */
	public const REGISTER = FlowObjectFields::REGISTER;

	/**
	 * The schema a flow is stored under.
	 *
	 * @var string
	 */
	public const SCHEMA = FlowObjectFields::SCHEMA;

	/**
	 * How many flow rows one read of the table returns.
	 *
	 * @var integer
	 */
	public const PAGE = 500;

	/**
	 * The flow is copied (or, in a dry run, would be).
	 *
	 * @var string
	 */
	public const COPIED = 'copied';

	/**
	 * A dry run's word for a flow it would copy.
	 *
	 * @var string
	 */
	public const WOULD_COPY = 'would copy';

	/**
	 * The flow already has its object.
	 *
	 * @var string
	 */
	public const EXISTS = 'already an object';

	/**
	 * The row has no uuid, so its object could not keep it.
	 *
	 * @var string
	 */
	public const NO_UUID = 'skipped: no uuid';

	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface       $flows   Reads the flow table.
	 * @param ObjectOperationsInterface $objects Reads and writes the flow objects.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FlowMapperInterface $flows,
		private readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()

	/**
	 * Every row of the flow table, of every app and organisation.
	 *
	 * @return list<Flow> The flows.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
	 */
	public function flows(): array {
		$all    = [];
		$offset = 0;
		do {
			$page = $this->flows->findAllFlows(new FlowSelection(), new ListQuery(limit: self::PAGE, offset: $offset));
			foreach ($page as $flow) {
				$all[] = $flow;
			}

			$read    = count($page);
			$offset += self::PAGE;
		} while ($read === self::PAGE);

		return $all;
	}//end flows()

	/**
	 * A run over the flow table that writes when $apply is true, knowing which flows have their object.
	 *
	 * @param bool $apply Whether the run writes.
	 *
	 * @return FlowCopyRun The run.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
	 */
	public function startRun(bool $apply): FlowCopyRun {
		$uuids = [];
		foreach ($this->flowObjects() as $row) {
			if ($row instanceof ObjectEntity && (string)$row->getUuid() !== '') {
				$uuids[] = (string)$row->getUuid();
			}
		}

		return new FlowCopyRun(apply: $apply, copied: $uuids);
	}//end startRun()

	/**
	 * The stored `flow` objects, of every owner and organisation.
	 *
	 * @return array<int, mixed> The rows the search returned.
	 */
	private function flowObjects(): array {
		$slugs = new RegisterSchemaSlugs(register: self::REGISTER, schema: self::SCHEMA);
		$found = $this->objects->searchObjectsBySlug(target: $slugs, filters: ['_limit' => false], _rbac: false, _multitenancy: false);

		if (is_array($found) === false) {
			return [];
		}

		return $found;
	}//end flowObjects()

	/**
	 * Copy one flow into its object, or in a dry run say that it would.
	 *
	 * @param Flow        $flow The stored flow.
	 * @param FlowCopyRun $run  The run; a copied flow is added to it.
	 *
	 * @return string The outcome: one of the outcome constants.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
	 */
	public function copy(Flow $flow, FlowCopyRun $run): string {
		$uuid = (string)$flow->getUuid();
		if ($uuid === '') {
			return self::NO_UUID;
		}

		if ($run->has(uuid: $uuid) === true) {
			return self::EXISTS;
		}

		if ($run->apply === false) {
			return self::WOULD_COPY;
		}

		$this->write(flow: $flow, uuid: $uuid);
		$run->add(uuid: $uuid);

		return self::COPIED;
	}//end copy()

	/**
	 * Write the flow's object under its uuid, owner and organisation, as a new object only.
	 *
		 * @param Flow   $flow The stored flow.
	 * @param string $uuid Its uuid.
	 *
	 * @return void
	 */
	private function write(Flow $flow, string $uuid): void {
		$fields = new FlowObjectFields();
		$data   = $fields->fromFlow(flow: $flow);
		$this->objects->saveObject(object: $data, options: $fields->saveOptions(flow: $flow, uuid: $uuid), _rbac: false, _multitenancy: false);
	}//end write()
}//end class
