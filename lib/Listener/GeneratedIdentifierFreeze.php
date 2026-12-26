<?php

/**
 * GeneratedIdentifierFreeze: refuses an update that changes an issued generated identifier.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Service\Schemas\IdentityRewriteScope;
/**
 * The freeze half of the generated-identifier listener.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
final class GeneratedIdentifierFreeze {

	/**
	 * Constructor.
	 *
	 * @param GeneratedIdentifierDeclarations $declarations Reads the declared properties.
	 */
	public function __construct(private readonly GeneratedIdentifierDeclarations $declarations) {
	}//end __construct()

	/**
	 * Refuse an update that changes a generated identifier.
	 *
	 * An update that OMITS the property is not a change: a partial write that
	 * never mentioned the number is not an attempt to renumber the record, and
	 * treating it as one would refuse most ordinary edits.
	 *
	 * @param ObjectUpdatingEvent $event The update being prepared.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
	 */
	public function apply(ObjectUpdatingEvent $event): void {
		$old = $event->getOldObject();
		// The audited identifier scheme migration is the one writer that may
		// change an issued value; it keeps the old one as a foreign identifier.
		if ($old === null || (new IdentityRewriteScope())->isActive() === true) {
			return;
		}

		$run = $this->runOf(event: $event, old: $old);
		$field = $this->changedIdentifier(run: $run, fields: array_keys($this->declarations->forObject(object: $event->getNewObject())));
		if ($field !== null) {
			$this->refuseChange(run: $run, field: $field);
		}

	}//end apply()

	/**
	 * The update with its data before and after.
	 *
	 * @param ObjectUpdatingEvent $event The update being prepared.
	 * @param ObjectEntity        $old   The stored object.
	 *
	 * @return GeneratedIdentifierFreezeRun The run.
	 */
	private function runOf(ObjectUpdatingEvent $event, ObjectEntity $old): GeneratedIdentifierFreezeRun {
		$run = new GeneratedIdentifierFreezeRun();
		$run->event = $event;
		$run->before = $old->getObject();
		$run->after = $event->getNewObject()->getObject();

		return $run;
	}//end runOf()

	/**
	 * The first declared property whose issued value the update changes, or null.
	 *
	 * Only the property NAMES matter here: the freeze compares the value before
	 * with the value after, and never renders anything.
	 *
	 * @param GeneratedIdentifierFreezeRun $run    The update, with the data before and after.
	 * @param array<int, string>           $fields The declared property names.
	 *
	 * @return string|null The property, or null when none changed.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
	 */
	private function changedIdentifier(GeneratedIdentifierFreezeRun $run, array $fields): ?string {
		foreach ($fields as $field) {
			if ($this->isRenumbered(run: $run, field: $field) === true) {
				return $field;
			}
		}

		return null;

	}//end changedIdentifier()

	/**
	 * Whether the update writes a different value over an issued identifier.
	 *
	 * An update that OMITS the property is not a change.
	 *
	 * @param GeneratedIdentifierFreezeRun $run   The update, with the data before and after.
	 * @param string                       $field The property.
	 *
	 * @return bool True when the identifier changes.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
	 */
	private function isRenumbered(GeneratedIdentifierFreezeRun $run, string $field): bool {
		$was = (string)($run->before[$field] ?? '');
		return $was !== '' && array_key_exists($field, $run->after) === true && (string)$run->after[$field] !== $was;

	}//end isRenumbered()

	/**
	 * Refuse the update: it changes a generated identifier.
	 *
	 * @param GeneratedIdentifierFreezeRun $run   The update; its data before holds the value issued.
	 * @param string                       $field The property it changes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-generated-identifier-is-frozen-after-creation
	 */
	private function refuseChange(GeneratedIdentifierFreezeRun $run, string $field): void {
		$was = (string)$run->before[$field];
		$run->event->setErrors(
			[
				'code' => GeneratedIdentifierListener::ERROR_CODE,
				'message' => sprintf('"%s" is a generated identifier and cannot be changed. It was issued as "%s".', $field, $was),
				'property' => $field,
				'issued' => $was,
			]
		);
		$run->event->stopPropagation();

	}//end refuseChange()
}//end class
