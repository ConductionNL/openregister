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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;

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
	public const REGISTER = 'flows';

	/**
	 * The schema a flow is stored under.
	 *
	 * @var string
	 */
	public const SCHEMA = 'flow';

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
	 * The uuids that already have a `flow` object, read without RBAC or tenant filtering.
	 *
	 * @return array<string, true> The uuids, as keys.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
	 */
	public function copiedUuids(): array {
		$rows = $this->objects->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: self::REGISTER, schema: self::SCHEMA),
			filters: ['_limit' => false],
			_rbac: false,
			_multitenancy: false
		);

		$uuids = [];
		if (is_array($rows) === false) {
			return $uuids;
		}

		foreach ($rows as $row) {
			if ($row instanceof ObjectEntity && (string)$row->getUuid() !== '') {
				$uuids[(string)$row->getUuid()] = true;
			}
		}

		return $uuids;
	}//end copiedUuids()

	/**
	 * Copy one flow into its object, or with $apply false say that it would.
	 *
	 * The object keeps the row's uuid, owner and organisation. It is written as a
	 * new object only (failIfExists), so a race with another run cannot overwrite one.
	 *
	 * @param Flow                $flow   The stored flow.
	 * @param array<string, true> $copied The uuids that already have an object; the copy adds to it.
	 * @param bool                $apply  Whether to write.
	 *
	 * @return string The outcome: one of the outcome constants.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
	 */
	public function copy(Flow $flow, array &$copied, bool $apply): string {
		$uuid = (string)$flow->getUuid();
		if ($uuid === '') {
			return self::NO_UUID;
		}

		if (isset($copied[$uuid]) === true) {
			return self::EXISTS;
		}

		if ($apply === false) {
			return self::WOULD_COPY;
		}

		$this->objects->saveObject(
			object: (new FlowObjectFields())->fromFlow(flow: $flow),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA),
				uuid: $uuid,
				policy: new SavePolicy(failIfExists: true),
				actor: new SaveActor(owner: $flow->getOwner(), organisation: $flow->getOrganisation())
			),
			_rbac: false,
			_multitenancy: false
		);
		$copied[$uuid] = true;

		return self::COPIED;
	}//end copy()
}//end class
