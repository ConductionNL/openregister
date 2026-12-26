<?php

/**
 * The `owner` option of an object-write step: who owns the object a step writes.
 *
 * A step that names no owner writes every object as the run's acting identity,
 * as before. A step that names one (a template such as `{{case.behandelaar}}`)
 * creates the object with that owner and moves an existing object to it, so a
 * synced record belongs to the person who owns it at the source rather than to
 * the account the sync runs as.
 *
 * The run identity may only do that where it may assign records: it is an
 * administrator, or the schema's authorization block declares `assign` and
 * admits it. That is {@see ObjectOwnershipServiceInterface}'s rule, the same one
 * an administrator handing a record over passes, and the step is refused before
 * its first write otherwise. An owner change on an existing object goes through
 * that service too, so it is its own `ownership_handover` audit entry written by
 * the run identity, and the previous owner is told.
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
use OCA\OpenRegister\Service\Rbac\ObjectOwnershipServiceInterface;
use OCA\OpenRegister\Service\Rbac\OwnedRecord;
use OCA\OpenRegister\Service\Rbac\OwnershipHandover;
use OCP\IL10N;
use OCP\IUserManager;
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
	 * @var IUserManager
	 */
	private readonly IUserManager $userManager;

	/**
	 * Decides who may assign, and moves an existing object; null where the instance has none.
	 *
	 * @var ObjectOwnershipServiceInterface|null
	 */
	private readonly ?ObjectOwnershipServiceInterface $ownership;

	/**
	 * Constructor.
	 *
	 * @param ObjectWritePlatform $platform The user manager and the ownership service.
	 * @param IL10N               $l10n     Translations.
	 */
	public function __construct(ObjectWritePlatform $platform, private readonly IL10N $l10n) {
		$this->userManager = $platform->userManager;
		$this->ownership   = $platform->ownership;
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
	 * Refuse the step before its first write when the run identity may not assign owners here.
	 *
	 * Asked as the run identity, so it runs inside the step's `runAs()`.
	 *
	 * @param ObjectWritePlan $plan The step's resolved plan.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the step names an owner and the run identity may not assign one.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public function guard(ObjectWritePlan $plan): void {
		if (self::named(config: $plan->config) === false) {
			return;
		}

		if ($this->ownership === null) {
			throw new RuntimeException(
				$this->l10n->t('This step names an owner, but owner assignment is not available on this instance.')
			);
		}

		if ($this->ownership->mayAssign(record: $this->probe(plan: $plan)) === false) {
			throw new RuntimeException($this->refusal(plan: $plan));
		}
	}//end guard()

	/**
	 * A new, unowned record of the step's schema: what the guard asks about.
	 *
	 * The question is whether the run identity may give such a record away.
	 *
	 * @param ObjectWritePlan $plan The step's resolved plan.
	 *
	 * @return OwnedRecord The probe.
	 */
	private function probe(ObjectWritePlan $plan): OwnedRecord {
		// Unowned on purpose: a record owned by the caller passes the rules of the
		// authorization block as its owner, so the question would answer "yes" for
		// every run identity as soon as the schema declares `assign` for anybody.
		$object = new ObjectEntity();
		$object->setRegister((string)$plan->register->getId());
		$object->setSchema((string)$plan->schema->getId());

		return new OwnedRecord(register: $plan->register, schema: $plan->schema, object: $object);
	}//end probe()

	/**
	 * Why a run identity may not name an owner.
	 *
	 * @param ObjectWritePlan $plan The step's resolved plan.
	 *
	 * @return string The reason.
	 */
	private function refusal(ObjectWritePlan $plan): string {
		return $this->l10n->t(
			'This step names an owner, but the run\'s acting identity "%1$s" may not assign records in schema "%2$s": '
			. 'it must be an administrator, or the schema\'s authorization must grant it "assign".',
			[$plan->owner->getUID(), $plan->schemaLabel()]
		);
	}//end refusal()

	/**
	 * Resolve the owner one item names: an existing account (enabled or not), or unresolved.
	 *
	 * @param ObjectWritePlan $plan The step's resolved plan.
	 * @param ObjectWriteItem $item The item, its match found; its owner, or what did not resolve, is set.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public function resolve(ObjectWritePlan $plan, ObjectWriteItem $item): void {
		if (self::named(config: $plan->config) === false) {
			return;
		}

		$uid = $this->uidOf(template: $plan->config[self::CONFIG_KEY], json: $item->json);
		if ($uid === '' || $this->userManager->userExists($uid) === false) {
			$item->ownerUnresolved = $uid;
			return;
		}

		$item->owner = $uid;
		$item->ownerChanged = ($item->matched !== null && $item->matched->getOwner() !== $uid);
	}//end resolve()

	/**
	 * The uid a template names for one item, trimmed; '' when it resolves to nothing usable.
	 *
	 * @param mixed                $template The configured `owner`.
	 * @param array<string, mixed> $json     The item's record.
	 *
	 * @return string The uid, or ''.
	 */
	private function uidOf(mixed $template, array $json): string {
		$resolved = (new ObjectWriteTemplate())->resolve(value: $template, json: $json);
		if ($resolved['resolved'] === false || is_scalar($resolved['value']) === false) {
			return '';
		}

		return trim((string)$resolved['value']);
	}//end uidOf()

	/**
	 * Move a written (or unchanged) object to the owner its item names, when that is somebody else.
	 *
	 * @param OwnedRecord     $record The object as written, with its register and schema.
	 * @param ObjectWriteItem $item   The item, its owner resolved.
	 *
	 * @return ObjectEntity The object, carrying its new owner.
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	public function apply(OwnedRecord $record, ObjectWriteItem $item): ObjectEntity {
		$item->ownerChanged = false;
		if ($item->owner === null || $this->ownership === null || $record->previousOwner === $item->owner) {
			return $record->object;
		}

		$outcome = $this->ownership->assign(
			record: $record,
			handover: new OwnershipHandover(newOwner: $item->owner, cascade: false)
		);
		$item->ownerChanged = (($outcome['changed'] ?? false) === true);

		return $record->object;
	}//end apply()
}//end class
