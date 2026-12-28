<?php

/**
 * IdentifierObjectRewrite — rewrite one object's issued identifier into the current format.
 *
 * Reads the value back through the previous format, keeps it as a foreign identifier issued by this
 * instance, writes the new value and moves the counter past it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Schemas\IdentityRewriteScope;
use OCA\OpenRegister\Service\Schemas\SequenceDraw;
use Throwable;

/**
 * Rewrites one object of a scheme migration run.
 *
 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
 */
final class IdentifierObjectRewrite {

	/**
	 * Constructor.
	 *
	 * @param IdentifierSchemeMigrationStores $stores    The objects.
	 * @param IdentifierSchemeCarryOver       $carryOver Keeps each previous value findable and the counter past it.
	 */
	public function __construct(
		private readonly IdentifierSchemeMigrationStores $stores,
		private readonly IdentifierSchemeCarryOver $carryOver,
	) {
	}//end __construct()

	/**
	 * Rewrite one object's identifier: keep the old value, then save the new one.
	 *
	 * @param IdentifierSchemePass $pass   The run and its two declarations.
	 * @param ObjectEntity         $object The object.
	 *
	 * @return string `rewritten`, `skipped` or `failed`.
	 *
	 * @spec openspec/changes/generated-identifier/specs/computed-fields/spec.md#requirement-a-second-human-identifier-reserved-values-and-a-scheme-change-as-a-migration-req-gid-006
	 */
	public function rewrite(IdentifierSchemePass $pass, ObjectEntity $object): string {
		$plan = self::planRewrite(pass: $pass, object: $object);
		if ($plan === null) {
			return 'skipped';
		}

		try {
			$this->applyRewrite(pass: $pass, plan: $plan);
		} catch (Throwable $e) {
			$pass->run->setLastError(sprintf('%s: %s', (string)$object->getUuid(), $e->getMessage()));
			return 'failed';
		}

		return 'rewritten';
	}//end rewrite()

	/**
	 * What rewriting one object's identifier would write, or null when there is nothing to rewrite:
	 * no value, a value the previous format does not parse, or one the current format renders the same.
	 *
	 * @param IdentifierSchemePass $pass   The run and its two declarations.
	 * @param ObjectEntity         $object The object.
	 *
	 * @return array{object: ObjectEntity, old: string, new: string, moment: DateTimeImmutable, sequence: int}|null The plan.
	 */
	private static function planRewrite(IdentifierSchemePass $pass, ObjectEntity $object): ?array {
		$old    = (string)($object->getObject()[(string)$pass->run->getProperty()] ?? '');
		$parsed = self::parsedPrevious(pass: $pass, old: $old);
		if ($parsed === null) {
			return null;
		}

		$moment = self::momentOf(object: $object, period: $parsed['period']);
		$new    = $pass->current->render(draw: new SequenceDraw(value: $parsed['sequence']), moment: $moment);
		if ($new === $old) {
			return null;
		}

		return ['object' => $object, 'old' => $old, 'new' => $new, 'moment' => $moment, 'sequence' => $parsed['sequence']];
	}//end planRewrite()

	/**
	 * The parts of an issued identifier in the previous format; null for no value or no match.
	 *
	 * @param IdentifierSchemePass $pass The run and its two declarations.
	 * @param string               $old  The issued identifier.
	 *
	 * @return array{sequence: int, period: string}|null The parts.
	 */
	private static function parsedPrevious(IdentifierSchemePass $pass, string $old): ?array {
		if ($old === '') {
			return null;
		}

		return $pass->previous->parse(value: $old);
	}//end parsedPrevious()

	/**
	 * Keep the old identifier as a foreign id, save the new one and move the sequence past it.
	 *
	 * @param IdentifierSchemePass                                                                          $pass The run and its two declarations.
	 * @param array{object: ObjectEntity, old: string, new: string, moment: DateTimeImmutable, sequence: int} $plan What planRewrite() decided.
	 *
	 * @return void
	 *
	 * @throws Throwable When recording, saving or advancing fails.
	 */
	private function applyRewrite(IdentifierSchemePass $pass, array $plan): void {
		$object = $plan['object'];
		$this->carryOver->foreignIds->record(objectUuid: (string)$object->getUuid(), issuer: $this->carryOver->previousIssuer(), value: $plan['old']);
		$this->save(pass: $pass, plan: $plan);
		$this->carryOver->sequences->advanceTo(
			'gen:'.$pass->current->sequence().'|'.$pass->current->periodAt(moment: $plan['moment']),
			reserved: $plan['sequence']
		);
	}//end applyRewrite()

	/**
	 * Save the rewritten object; the rewrite scope lets the frozen value change.
	 *
	 * @param IdentifierSchemePass $pass The run and its schema.
	 * @param array<string, mixed> $plan The plan: the object and its new value.
	 *
	 * @return void
	 */
	private function save(IdentifierSchemePass $pass, array $plan): void {
		$object = $plan['object'];
		$data   = array_replace($object->getObject(), [(string)$pass->run->getProperty() => $plan['new']]);
		(new IdentityRewriteScope())->run(
			fn (): ObjectEntity => $this->stores->objects->saveObject(
				object: $data,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: (int)$pass->run->getRegisterId(), schema: $pass->schema),
					uuid: $object->getUuid()
				),
				_rbac: false,
				_multitenancy: false
			)
		);
	}//end save()

	/**
	 * The moment the number was issued: the object's creation, in the parsed year.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string       $period The period the previous value carried, '' for none.
	 *
	 * @return DateTimeImmutable
	 */
	private static function momentOf(ObjectEntity $object, string $period): DateTimeImmutable {
		$created = DateTimeImmutable::createFromInterface($object->getCreated() ?? new DateTime());
		if (preg_match('/^\d{4}$/', $period) !== 1) {
			return $created;
		}

		return $created->setDate((int)$period, (int)$created->format('n'), (int)$created->format('j'));
	}//end momentOf()
}//end class
