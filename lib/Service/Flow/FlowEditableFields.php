<?php

/**
 * Flow editable fields
 *
 * The allowlist of client-editable flow fields and how each is applied: string
 * and array fields, the enabled flag, the owner-only credential identity and
 * the settings a flow may inherit from the administrator default. Owner,
 * organisation, uuid and the timestamps are absent on purpose. Split out of
 * FlowService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Flow
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use Closure;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Exception\FlowEditRefused;

/**
 * Applies the client-editable fields of a flow.
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */
final class FlowEditableFields {
	/**
	 * The client-editable string fields and their setters, in apply order.
	 *
	 * Part of the allowlist that IS the security boundary — see
	 * {@see apply()}.
	 *
	 * @var array<string, string>
	 */
	private const EDITABLE_STRING_FIELDS = [
		'name' => 'setName',
		'description' => 'setDescription',
		'trigger' => 'setTrigger',
		'triggerRegister' => 'setTriggerRegister',
		'triggerSchema' => 'setTriggerSchema',
		'cron' => 'setCron',
		'executionMode' => 'setExecutionMode',
		'notes' => 'setNotes',
		'comment' => 'setComment',
		'applicationSlug' => 'setApplicationSlug',
		'slug' => 'setSlug',
		'configuration' => 'setConfiguration',
	];

	/**
	 * The client-editable array fields and their setters, in apply order.
	 *
	 * @var array<string, string>
	 */
	private const EDITABLE_ARRAY_FIELDS = [
		'nodes' => 'setNodes',
		'edges' => 'setEdges',
		'limits' => 'setLimits',
	];

	/**
	 * Constructor.
	 *
	 * @param Closure $actingUser Answers the acting user's uid (or null); asked only when the credential identity changes.
	 */
	public function __construct(
		private readonly Closure $actingUser,
	) {
	}//end __construct()

	/**
	 * Copy the client-editable fields onto a flow.
	 *
	 * The allowlist IS the security boundary: `owner`, `organisation`, `uuid`
	 * and the timestamps are deliberately absent, so no payload can reach them.
	 * Only keys actually present are touched, so a partial update does not null
	 * the fields it omitted.
	 *
	 * @param Flow $flow The flow to mutate.
	 * @param array<string, mixed> $data The incoming fields.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	public function apply(Flow $flow, array $data): void {
		$data = self::withNormalisedComment(data: $data);

		self::applyStringFields(flow: $flow, data: $data);
		self::applyArrayFields(flow: $flow, data: $data);

		if (array_key_exists('enabled', $data) === true) {
			$flow->setEnabled((bool)$data['enabled']);
		}

		if (array_key_exists('credentialIdentity', $data) === true) {
			$this->applyCredentialIdentity(flow: $flow, value: $data['credentialIdentity']);
		}

		$this->applyInheritableSettings(flow: $flow, data: $data);

	}//end apply()

	/**
	 * Set whose credentials the flow's runs resolve as. The OWNER alone may change it.
	 *
	 * Stricter than editing: not even an administrator may flip somebody
	 * else's flow to `owner`, because that would lend the owner's credential
	 * on their behalf (design D4). Sending the current value is not a change.
	 *
	 * @param Flow  $flow  The flow being saved.
	 * @param mixed $value `runner`, `owner`, or null for the default.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the value is neither.
	 * @throws FlowEditRefused When somebody other than the owner changes it.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	private function applyCredentialIdentity(Flow $flow, mixed $value): void {
		$value ??= Flow::CREDENTIAL_IDENTITY_RUNNER;
		if ($value !== Flow::CREDENTIAL_IDENTITY_RUNNER && $value !== Flow::CREDENTIAL_IDENTITY_OWNER) {
			throw new InvalidArgumentException('credentialIdentity must be "runner" or "owner".');
		}

		if ($value === $flow->effectiveCredentialIdentity()) {
			return;
		}

		$this->assertActingOwner(flow: $flow);
		$flow->setCredentialIdentity($value);
	}//end applyCredentialIdentity()

	/**
	 * Refuse anyone but the flow's owner.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return void
	 *
	 * @throws FlowEditRefused When the acting user is not the owner, or the flow has none.
	 */
	private function assertActingOwner(Flow $flow): void {
		$owner = trim((string)$flow->getOwner());
		if ($owner === '' || $owner !== ($this->actingUser)()) {
			throw new FlowEditRefused(message: 'Only the owner of this flow can change whose credentials its runs use.');
		}
	}//end assertActingOwner()

	/**
	 * The payload with a definition file's `$comment` carried over to `comment`.
	 *
	 * A flow authored as a definition file carries its rationale under the
	 * top-level `$comment` key — the JSON-Schema convention for "a human
	 * wrote this, no reader should interpret it". That key cannot be a
	 * column name, so it is normalised here rather than at every call site.
	 *
	 * `comment` wins when both are present: the explicit API field is a
	 * deliberate write, `$comment` is whatever the file happened to carry.
	 *
	 * @param array<string, mixed> $data The incoming fields.
	 *
	 * @return array<string, mixed> The fields, normalised.
	 */
	private static function withNormalisedComment(array $data): array {
		if (array_key_exists('$comment', $data) === true && array_key_exists('comment', $data) === false) {
			$data['comment'] = $data['$comment'];
		}

		return $data;
	}//end withNormalisedComment()

	/**
	 * Apply the present string fields: null is stored, anything else stringified.
	 *
	 * @param Flow                 $flow The flow to mutate.
	 * @param array<string, mixed> $data The incoming fields.
	 *
	 * @return void
	 */
	private static function applyStringFields(Flow $flow, array $data): void {
		foreach (self::EDITABLE_STRING_FIELDS as $key => $setter) {
			if (array_key_exists($key, $data) === false) {
				continue;
			}

			$value = $data[$key];
			if ($value === null) {
				$flow->$setter(null);
				continue;
			}

			$flow->$setter((string)$value);
		}
	}//end applyStringFields()

	/**
	 * Apply the present array fields: null becomes an empty array, a scalar a one-element array.
	 *
	 * @param Flow                 $flow The flow to mutate.
	 * @param array<string, mixed> $data The incoming fields.
	 *
	 * @return void
	 */
	private static function applyArrayFields(Flow $flow, array $data): void {
		foreach (self::EDITABLE_ARRAY_FIELDS as $key => $setter) {
			if (array_key_exists($key, $data) === true) {
				$flow->$setter((array)($data[$key] ?? []));
			}
		}
	}//end applyArrayFields()

	/**
	 * Apply the three settings a flow may inherit from the administrator default.
	 *
	 * An explicit null is meaningful here — it is how a flow returns to following
	 * the instance default — so null is STORED rather than skipped, and each
	 * value is tested for null BEFORE casting. `(int) null` and `(bool) null`
	 * would quietly turn "inherit the default" into a hard 0/false on the row,
	 * which reads identically to a deliberate choice.
	 *
	 * @param Flow $flow The flow to mutate.
	 * @param array<string, mixed> $data The incoming fields.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function applyInheritableSettings(Flow $flow, array $data): void {
		$inheritable = [
			'retentionDays' => ['setRetentionDays', static fn ($value): int => max(1, (int)$value)],
			'auditEnabled' => ['setAuditEnabled', static fn ($value): bool => (bool)$value],
		];

		foreach ($inheritable as $key => [$setter, $cast]) {
			if (array_key_exists($key, $data) === true) {
				$flow->$setter(self::castUnlessNull(value: $data[$key], cast: $cast));
			}
		}

	}//end applyInheritableSettings()

	/**
	 * A value cast for storage, or null kept as null so the flow follows the default.
	 *
	 * @param mixed    $value The incoming value.
	 * @param callable $cast  The cast for a non-null value.
	 *
	 * @return mixed The value to store.
	 */
	private static function castUnlessNull(mixed $value, callable $cast): mixed {
		if ($value === null) {
			return null;
		}

		return $cast($value);
	}//end castUnlessNull()
}//end class
