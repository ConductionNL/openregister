<?php

/**
 * The links a copy takes along: relation rows and incoming array references.
 *
 * 🔴 NOTHING THE CALLER COULD NOT DO BY HAND (D-4). Every link is written under
 * the caller's own rights. A link the caller may not write is reported as
 * `skipped` with the reason and does not stop the copy: the copy itself was
 * already allowed, and refusing it for one list the caller cannot edit would
 * make the whole act depend on somebody else's rights.
 *
 * 🔴 THE SOURCE IS NEVER CHANGED. Relation rows are written with the COPY as
 * their source; an incoming reference gains the copy BESIDE the source, it
 * never swaps one for the other. A single-valued reference is left alone and
 * reported, because the only way to point it at the copy is to take it away
 * from the source.
 *
 * Provenance rows (`split`, `derive`) and prose rows are not copied: they say
 * where the source came from or which text on the source names something, and
 * neither is true of the copy.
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
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Copies the links a caller chose onto a copy and reports each one.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
 */
class CopyObject {

	/**
	 * The link kinds this service copies.
	 *
	 * @var array<int, string>
	 */
	public const LINK_KINDS = ['relationRows', 'incoming'];

	/**
	 * Every link kind a request may name.
	 *
	 * @var array<int, string>
	 */
	public const INCLUDE_KINDS = ['relationRows', 'incoming', 'files'];

	/**
	 * The most referring objects one copy updates.
	 */
	public const MAX_REFERRERS = 500;

	/**
	 * The outcome of a link written.
	 */
	public const COPIED = 'copied';

	/**
	 * The outcome of a link left out.
	 */
	public const SKIPPED = 'skipped';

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
	 * Adds the copy to the references that point at its source.
	 *
	 * @var ObjectCopyIncoming
	 */
	private readonly ObjectCopyIncoming $incoming;

	/**
	 * Constructor.
	 *
	 * @param ObjectRelationMapperInterface $relations   The relation rows.
	 * @param PermissionHandlerInterface    $permissions The caller's rights on a referring object.
	 * @param SchemaMapperInterface         $schemas     The schema of a referring object.
	 * @param LoggerInterface               $logger      Logger.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	public function __construct(
		private readonly ObjectRelationMapperInterface $relations,
		PermissionHandlerInterface $permissions,
		SchemaMapperInterface $schemas,
		LoggerInterface $logger,
	) {
		$this->incoming = new ObjectCopyIncoming(permissions: $permissions, schemas: $schemas, logger: $logger);
	}//end __construct()

	/**
	 * The link kinds of a request that this service does not know.
	 *
	 * @param array<int|string, mixed> $include The requested kinds.
	 *
	 * @return array<int, string> The unknown ones, empty when all are known.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	public static function unknownKinds(array $include): array {
		$unknown = [];
		foreach ($include as $kind) {
			if (is_string($kind) === true && in_array($kind, self::INCLUDE_KINDS, true) === true) {
				continue;
			}

			$unknown[] = gettype($kind);
			if (is_scalar($kind) === true) {
				$unknown[array_key_last($unknown)] = (string) $kind;
			}
		}

		return $unknown;
	}//end unknownKinds()

	/**
	 * Copy the chosen links onto the copy.
	 *
	 * @param ObjectCopyLinks    $pair    The source, the copy and the object service, used under the caller's rights.
	 * @param array<int, string> $include The link kinds to take along.
	 *
	 * @return array{relationRows: list<array<string, mixed>>, incoming: list<array<string, mixed>>}
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	public function links(ObjectCopyLinks $pair, array $include): array {
		$links = ['relationRows' => [], 'incoming' => []];
		if (in_array('relationRows', $include, true) === true) {
			$links['relationRows'] = $this->relationRows(pair: $pair);
		}

		if (in_array('incoming', $include, true) === true) {
			$links['incoming'] = $this->incoming(pair: $pair);
		}

		return $links;
	}//end links()

	/**
	 * Re-create the source's own relation rows with the copy as their source.
	 *
	 * A row to another object needs the caller to be able to read that object,
	 * as adding the link by hand does.
	 *
	 * @param ObjectCopyLinks $pair The source, the copy and the object service.
	 *
	 * @return list<array<string, mixed>> One outcome per row.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	public function relationRows(ObjectCopyLinks $pair): array {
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
	}//end relationRows()

	/**
	 * Add the copy beside the source in every array-valued reference to the source.
	 *
	 * Each referring object is read and updated under the caller's own rights.
	 *
	 * @param ObjectCopyLinks $pair The source, the copy and the object service.
	 *
	 * @return list<array<string, mixed>> One outcome per referring object.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	public function incoming(ObjectCopyLinks $pair): array {
		return $this->incoming->all(pair: $pair);
	}//end incoming()

	/**
	 * Why a relation row is not copied, or null when it is.
	 *
	 * @param ObjectRelation            $row     The row.
	 * @param ObjectOperationsInterface $objects The object service.
	 *
	 * @return string|null
	 */
	private function rowRefusal(ObjectRelation $row, ObjectOperationsInterface $objects): string|null {
		$originRefusal = self::originRefusal(origin: $row->getOrigin());
		if ($originRefusal !== null) {
			return $originRefusal;
		}

		if ($row->getKind() !== ObjectRelation::KIND_OBJECT || $this->mayReadTarget(row: $row, objects: $objects) === true) {
			return null;
		}

		return 'You may not read the linked object.';
	}//end rowRefusal()

	/**
	 * Why a row of this origin is not copied, or null when its origin allows it.
	 *
	 * @param string|null $origin The row's origin.
	 *
	 * @return string|null
	 */
	private static function originRefusal(string|null $origin): string|null {
		if ($origin === ObjectRelation::ORIGIN_SPLIT || $origin === ObjectRelation::ORIGIN_DERIVE) {
			return 'It records where the source came from, which is not true of the copy.';
		}

		if ($origin === ObjectRelation::ORIGIN_PROSE) {
			return 'It belongs to a text on the source.';
		}

		return null;
	}//end originRefusal()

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
		$outcome = self::SKIPPED;
		if ($reason === null) {
			$outcome = self::COPIED;
		}

		return ['outcome' => $outcome, 'reason' => $reason];
	}//end verdict()
}//end class
