<?php

/**
 * OpenRegister FlowObjectFields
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

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;

/**
 * The data of the `flow` object that stands for one stored flow.
 *
 * Carries the definition only. The uuid, owner and organisation travel as the
 * object's own metadata, created and updated are the object's timestamps, and the
 * last-run fields stay with the runs. `sharedUsers` and `sharedGroups` are derived
 * from `sharedWith` by the entity, so only the list itself is copied.
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
 */
final class FlowObjectFields {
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
	 * The fields of a flow row that are its definition, in schema order.
	 *
	 * @var list<string>
	 */
	public const DEFINITION = [
		'name',
		'description',
		'enabled',
		'trigger',
		'cron',
		'executionMode',
		'sharedWith',
		'credentialIdentity',
		'triggerRegister',
		'triggerSchema',
		'nodes',
		'edges',
		'app',
		'applicationSlug',
		'slug',
		'configuration',
		'version',
		'semver',
		'semverSource',
		'lifecycleStatus',
		'annotations',
		'pins',
		'limits',
		'retentionDays',
		'auditEnabled',
		'notes',
		'comment',
	];

	/**
	 * The object data for one flow: every definition field that holds a value.
	 *
	 * An empty field is left out, so the object falls back to the schema default
	 * and a null retention or audit setting keeps following the administrator.
	 *
	 * @param Flow $flow The stored flow.
	 *
	 * @return array<string, mixed> The object data.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
	 */
	public function fromFlow(Flow $flow): array {
		$values = $flow->jsonSerialize();
		$data   = [];
		foreach (self::DEFINITION as $field) {
			if (array_key_exists($field, $values) === true && $values[$field] !== null) {
				$data[$field] = $values[$field];
			}
		}

		return $data;
	}//end fromFlow()

	/**
	 * How the object for one flow is saved: under its uuid, owner and organisation, as a new object only.
	 *
	 * The failIfExists policy keeps a race with another run from overwriting an object.
	 *
	 * @param Flow   $flow The stored flow.
	 * @param string $uuid Its uuid.
	 *
	 * @return ObjectSaveOptions The save options.
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md#requirement-every-flow-definition-is-copied-into-a-flow-object
	 */
	public function saveOptions(Flow $flow, string $uuid): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA),
			uuid: $uuid,
			policy: new SavePolicy(failIfExists: true),
			actor: new SaveActor(owner: $flow->getOwner(), organisation: $flow->getOrganisation())
		);
	}//end saveOptions()
}//end class
