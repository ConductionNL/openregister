<?php

/**
 * Copies a source object's relation rows onto its copy, where they are true of the copy.
 *
 * Split from CopyObject, which copies an object with the links the caller chooses.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Db\ObjectRelationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Throwable;

/**
 * The relation rows of a copy: each source row the copy may carry, under the caller's rights.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
 */
final class ObjectCopyRelationRows {

	/**
	 * The fields of a relation row that describe the link, carried onto the copy's row.
	 *
	 * @var array<int, string>
	 */
	private const ROW_FIELDS = [
		'targetUuid',
		'targetRegister',
		'targetSchema',
		'targetUrl',
		'targetTitle',
		'kind',
		'relationType',
		'label',
		'inverseLabel',
		'symmetric',
		'origin',
	];

	/**
	 * Why a row of each of these origins is not copied.
	 *
	 * @var array<string, string>
	 */
	private const ORIGIN_REFUSALS = [
		ObjectRelation::ORIGIN_SPLIT  => 'It records where the source came from, which is not true of the copy.',
		ObjectRelation::ORIGIN_DERIVE => 'It records where the source came from, which is not true of the copy.',
		ObjectRelation::ORIGIN_PROSE  => 'It belongs to a text on the source.',
	];

	/**
	 * Constructor.
	 *
	 * @param ObjectRelationMapperInterface $relations The relation rows.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	public function __construct(
		private readonly ObjectRelationMapperInterface $relations,
	) {
	}//end __construct()

	/**
	 * Copy the source's relation rows the copy may carry; one outcome per row.
	 *
	 * @param ObjectCopyLinks $pair The source, the copy and the object service.
	 *
	 * @return list<array<string, mixed>> One outcome per row.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	public function rows(ObjectCopyLinks $pair): array {
		$outcomes = [];
		foreach ($this->relations->findBySource(sourceUuid: (string) $pair->source->getUuid()) as $row) {
			$reason = $this->rowRefusal(row: $row, objects: $pair->objects);
			if ($reason === null) {
				$this->relations->createFromArray($this->rowFor(row: $row, copy: $pair->copy));
			}

			$outcomes[] = [
				'id' => (string) $row->getUuid(),
				'title' => (string) ($row->getTargetTitle() ?? ($row->getTargetUuid() ?? ($row->getTargetUrl() ?? ''))),
				...$this->verdict(reason: $reason),
			];
		}

		return $outcomes;
	}//end rows()

	/**
	 * Why a relation row is not copied, or null when it is.
	 *
	 * @param ObjectRelation            $row     The row.
	 * @param ObjectOperationsInterface $objects The object service.
	 *
	 * @return string|null
	 */
	private function rowRefusal(ObjectRelation $row, ObjectOperationsInterface $objects): ?string {
		$refusal = (self::ORIGIN_REFUSALS[(string) $row->getOrigin()] ?? null);
		if ($refusal !== null) {
			return $refusal;
		}

		if ($row->getKind() !== ObjectRelation::KIND_OBJECT || $this->mayReadTarget(row: $row, objects: $objects) === true) {
			return null;
		}

		return 'You may not read the linked object.';
	}//end rowRefusal()

	/**
	 * Whether the caller may read the object a row links to.
	 *
	 * @param ObjectRelation            $row     The row.
	 * @param ObjectOperationsInterface $objects The object service.
	 *
	 * @return bool
	 */
	private function mayReadTarget(ObjectRelation $row, ObjectOperationsInterface $objects): bool {
		try {
			return $objects->find(id: (string) $row->getTargetUuid(), _rbac: true, _multitenancy: true) !== null;
		} catch (Throwable) {
			return false;
		}
	}//end mayReadTarget()

	/**
	 * The copy's relation row for a row of the source.
	 *
	 * @param ObjectRelation $row  The source's row.
	 * @param ObjectEntity   $copy The new object.
	 *
	 * @return array<string, mixed>
	 */
	private function rowFor(ObjectRelation $row, ObjectEntity $copy): array {
		$fields = [
			'sourceUuid' => (string) $copy->getUuid(),
			'sourceRegister' => $this->intOrNull(value: $copy->getRegister()),
			'sourceSchema' => $this->intOrNull(value: $copy->getSchema()),
		];
		foreach (self::ROW_FIELDS as $field) {
			$fields[$field] = $row->{'get'.ucfirst($field)}();
		}

		return $fields;
	}//end rowFor()

	/**
	 * A numeric id as an int; null otherwise.
	 *
	 * @param mixed $value The value.
	 *
	 * @return int|null
	 */
	private function intOrNull(mixed $value): ?int {
		if (is_numeric($value) === true) {
			return (int) $value;
		}

		return null;
	}//end intOrNull()

	/**
	 * The outcome and reason of one link, which follow its id and title.
	 *
	 * @param string|null $reason Why it was skipped; null when copied.
	 *
	 * @return array{outcome: string, reason: string|null}
	 */
	private function verdict(?string $reason): array {
		$outcome = CopyObject::SKIPPED;
		if ($reason === null) {
			$outcome = CopyObject::COPIED;
		}

		return ['outcome' => $outcome, 'reason' => $reason];
	}//end verdict()
}//end class
