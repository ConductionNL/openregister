<?php

/**
 * The `owner` option of an object-write step: who owns the object a step writes.
 *
 * A step that names no owner writes every object as the run's acting identity,
 * as before. A step that names one (a template such as `{{case.behandelaar}}`,
 * or a list of them, the first that names an account winning) creates the
 * object with that owner and moves an existing object to it, so a synced record
 * belongs to the person who owns it at the source rather than to the account
 * the sync runs as.
 *
 * The run identity may only do that where it may assign the record: it is an
 * administrator, or the record's authorization declares `assign` and admits it.
 * That is {@see RecordOwnerAssignmentInterface}'s rule, asked per item about
 * the stored record (an update) or the record about to be created (a create),
 * before anything of that item is written. An owner change on an existing object
 * goes through that service too, so it is its own `ownership_handover` audit
 * entry written by the run identity, and the previous owner is told unless that
 * is the run identity itself.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\OwnerTarget;
use OCA\OpenRegister\Kernel\Contracts\Core\RecordOwnerAssignmentInterface;
use OCP\IL10N;
use RuntimeException;

/**
 * Resolves, guards and applies the owner an object-write step names.
 *
 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
 */
final class ObjectWriteOwner {

	/**
	 * The config key naming the owner.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'owner';

	/**
	 * Tells an account from a name nobody answers to.
	 *
	 * @var ObjectWritePlatform
	 */
	private readonly ObjectWritePlatform $platform;

	/**
	 * Decides who may assign, and moves an existing object; null where the instance has none.
	 *
	 * @var RecordOwnerAssignmentInterface|null
	 */
	private readonly ?RecordOwnerAssignmentInterface $ownership;

	/**
	 * Builds what the ownership port is passed.
	 *
	 * @var ObjectWriteOwnerPort
	 */
	private readonly ObjectWriteOwnerPort $port;

	/**
	 * Constructor.
	 *
	 * @param ObjectWritePlatform $platform The user manager and the ownership service.
	 * @param IL10N               $l10n     Translations.
	 */
	public function __construct(ObjectWritePlatform $platform, private readonly IL10N $l10n) {
		$this->platform  = $platform;
		$this->ownership = $platform->checks->ownership;
		$this->port      = new ObjectWriteOwnerPort();
	}//end __construct()

	/**
	 * Whether the step names an owner.
	 *
	 * An empty value, as an editor saves a cleared field, names none.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return bool True when `owner` is set.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public static function named(array $config): bool {
		$value = ($config[self::CONFIG_KEY] ?? null);

		return $value !== null && $value !== '';
	}//end named()

	/**
	 * Refuse the step before its first write when this instance cannot assign owners at all.
	 *
	 * @param ObjectWritePlan $plan The step's resolved plan.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the step names an owner and no ownership service is available.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public function guard(ObjectWritePlan $plan): void {
		if (self::named(config: $plan->config) === true && $this->ownership === null) {
			throw new RuntimeException(
				$this->l10n->t('This step names an owner, but owner assignment is not available on this instance.')
			);
		}
	}//end guard()

	/**
	 * Resolve the owner one item names and refuse the item when the run identity may not assign it.
	 *
	 * The first candidate that names an existing account (enabled or not) wins;
	 * when none does, the first name that did not resolve is reported.
	 *
	 * @param ObjectWritePlan $plan The step's resolved plan.
	 * @param ObjectWriteItem $item The item, its payload built and its match found.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the run identity may not assign the record to that owner.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public function resolve(ObjectWritePlan $plan, ObjectWriteItem $item): void {
		if (self::named(config: $plan->config) === false) {
			return;
		}

		$tried = [];
		foreach ((array)$plan->config[self::CONFIG_KEY] as $template) {
			$tried[] = $this->uidOf(template: $template, json: $item->json);
			$item->ownership->uid = $this->accountOf(uid: end($tried));
			if ($item->ownership->uid !== null) {
				$this->settle(plan: $plan, item: $item);
				return;
			}
		}

		$item->ownership->unresolved = self::firstNamed(tried: $tried);
	}//end resolve()

	/**
	 * The first candidate that named somebody, or '' when none named anyone.
	 *
	 * @param array<int, string> $tried The names the candidates resolved to, in order.
	 *
	 * @return string The name.
	 */
	private static function firstNamed(array $tried): string {
		foreach ($tried as $named) {
			if ($named !== '') {
				return $named;
			}
		}

		return '';
	}//end firstNamed()

	/**
	 * Mark whether the item moves an object, and check the run identity may assign it.
	 *
	 * @param ObjectWritePlan $plan The step's resolved plan.
	 * @param ObjectWriteItem $item The item, its owner set.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the run identity may not assign the record to that owner.
	 */
	private function settle(ObjectWritePlan $plan, ObjectWriteItem $item): void {
		$stored = $item->matched?->getOwner();
		$item->ownership->changed = ($item->matched !== null && $stored !== $item->ownership->uid);
		$item->ownership->fromRunIdentity = ($stored === $plan->owner->getUID());

		$object = $this->objectToAssign(plan: $plan, item: $item);
		if ($object !== null && $this->ownership?->mayAssignOwner(target: $this->target(plan: $plan, object: $object)) === false) {
			throw new RuntimeException($this->refusal(plan: $plan));
		}
	}//end settle()

	/**
	 * The object whose handover the item asks for: the stored one, or the one about to be created; null when nothing changes hands.
	 *
	 * @param ObjectWritePlan $plan The step's resolved plan.
	 * @param ObjectWriteItem $item The item, its owner settled.
	 *
	 * @return ObjectEntity|null The object, or null.
	 */
	private function objectToAssign(ObjectWritePlan $plan, ObjectWriteItem $item): ?ObjectEntity {
		if ($item->matched === null) {
			return $this->objectToCreate(plan: $plan, item: $item);
		}

		if ($item->ownership->changed === false) {
			return null;
		}

		return $item->matched;
	}//end objectToAssign()

	/**
	 * The object a create would give away, or null when the run identity is to own it itself.
	 *
	 * @param ObjectWritePlan $plan The step's resolved plan.
	 * @param ObjectWriteItem $item The item, its owner settled and its payload built.
	 *
	 * @return ObjectEntity|null The object, or null.
	 */
	private function objectToCreate(ObjectWritePlan $plan, ObjectWriteItem $item): ?ObjectEntity {
		if ($item->ownership->uid === $plan->owner->getUID()) {
			return null;
		}

		return $this->draft(plan: $plan, item: $item);
	}//end objectToCreate()

	/**
	 * The object an insert would create, still unowned: its payload, register, schema and organisation.
	 *
	 * Unowned on purpose: a record owned by the caller passes the authorization
	 * block's rules as its owner, so the question would answer "yes" for every
	 * run identity as soon as the schema declares `assign` for anybody.
	 *
	 * @param ObjectWritePlan $plan The step's resolved plan.
	 * @param ObjectWriteItem $item The item, its payload built.
	 *
	 * @return ObjectEntity The unsaved object.
	 */
	private function draft(ObjectWritePlan $plan, ObjectWriteItem $item): ObjectEntity {
		$object = new ObjectEntity();
		$object->setObject($item->payload);
		$object->setRegister((string)$plan->register->getId());
		$object->setSchema((string)$plan->schema->getId());
		$organisation = ($item->payload['@self']['organisation'] ?? null);
		if (is_string($organisation) === true && $organisation !== '') {
			$object->setOrganisation($organisation);
		}

		return $object;
	}//end draft()

	/**
	 * Why a run identity may not name this owner.
	 *
	 * @param ObjectWritePlan $plan The step's resolved plan.
	 *
	 * @return string The reason.
	 */
	private function refusal(ObjectWritePlan $plan): string {
		return $this->l10n->t(
			'This step names an owner, but the run\'s acting identity "%1$s" may not assign records in schema "%2$s": '
			. 'it must be an administrator, or the record\'s authorization must grant it "assign".',
			[$plan->owner->getUID(), $plan->schemaLabel()]
		);
	}//end refusal()

	/**
	 * The uid a template names for one item, trimmed; '' when it resolves to nothing usable.
	 *
	 * Only a string or an integer names an account: a boolean `true` is not uid "1".
	 *
	 * @param mixed                $template One configured candidate.
	 * @param array<string, mixed> $json     The item's record.
	 *
	 * @return string The uid, or ''.
	 */
	private function uidOf(mixed $template, array $json): string {
		$value = (new ObjectWriteTemplate())->resolve(value: $template, json: $json);
		if ($value['resolved'] === false || (is_string($value['value']) === false && is_int($value['value']) === false)) {
			return '';
		}

		return trim((string)$value['value']);
	}//end uidOf()

	/**
	 * The account a uid names, as the directory spells it, or null.
	 *
	 * The directory matches a uid regardless of case, and ownership checks
	 * compare the stored owner exactly, so the directory's spelling is stored.
	 *
	 * @param string $uid The uid as the item names it.
	 *
	 * @return string|null The account's uid, or null.
	 */
	private function accountOf(string $uid): ?string {
		if ($uid === '') {
			return null;
		}

		return $this->platform->accountOf(uid: $uid);
	}//end accountOf()

	/**
	 * Move a written (or unchanged) object to the owner its item names, when that is somebody else.
	 *
	 * A record the run identity held itself changes hands without a notice to it.
	 *
	 * @param OwnerTarget     $target The object as written, with its register and schema.
	 * @param ObjectWriteItem $item   The item, its owner resolved.
	 *
	 * @return ObjectEntity The object, carrying its new owner.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public function apply(OwnerTarget $target, ObjectWriteItem $item): ObjectEntity {
		$item->ownership->changed = false;
		if ($item->ownership->uid === null || $this->ownership === null || $target->object->getOwner() === $item->ownership->uid) {
			return $target->object;
		}

		$item->ownership->changed = $this->ownership->assignOwner(
			target: $target,
			handoff: $this->port->handoff(item: $item)
		);

		return $target->object;
	}//end apply()

	/**
	 * An object of the step's register and schema, as the ownership port takes it.
	 *
	 * @param ObjectWritePlan $plan   The step's resolved plan.
	 * @param ObjectEntity    $object The object.
	 *
	 * @return OwnerTarget The target.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public function target(ObjectWritePlan $plan, ObjectEntity $object): OwnerTarget {
		return $this->port->target(plan: $plan, object: $object);
	}//end target()
}//end class
