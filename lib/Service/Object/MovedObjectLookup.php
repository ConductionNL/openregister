<?php

/**
 * OpenRegister MovedObjectLookup
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use DateTimeImmutable;
use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditHistoryInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use Throwable;
use DateInterval;

/**
 * Follows a moved object from its old address, for one year.
 *
 * The `moved` audit entry MoveObject writes IS the pointer: it names both
 * addresses and when, and it lives on the object's unbroken chain. So the old
 * address is answered from the trail, on a miss only, and the read path every
 * object goes through is not touched. A year after the move the entry no
 * longer counts and the old address is a plain miss again.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
 */
final class MovedObjectLookup implements MovedObjectLookupInterface {

	/**
	 * How long the old address keeps answering.
	 */
	public const WINDOW = 'P1Y';

	/**
	 * How many `moved` entries are read; an object moved more often than this
	 * in a year answers at its most recent old addresses only.
	 */
	private const MOVES_READ = 20;

	/**
	 * Constructor.
	 *
	 * @param MagicMapperInterface      $objects The object tables, searched across every source.
	 * @param AuditHistoryInterface     $trail   The object's `moved` entries.
	 * @param ITimeFactory              $time    Now, for the one-year window.
	 */
	public function __construct(
		private readonly MagicMapperInterface $objects,
		private readonly AuditHistoryInterface $trail,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * The address an object moved to from the given address, or null.
	 *
	 * @param string     $identifier The id the caller asked for.
	 * @param int|string $register   The register id of the address asked for.
	 * @param int|string $schema     The schema id of the address asked for.
	 * @param bool       $scoped     Whether the caller's RBAC and organisation apply.
	 *
	 * @return array{register: string, schema: string, uuid: string, movedAt: string}|null The new address.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-the-old-address-keeps-answering
	 */
	#[\Override]
	public function movedFrom(string $identifier, int|string $register, int|string $schema, bool $scoped): ?array {
		$object = $this->readable(identifier: $identifier, scoped: $scoped);
		if ($object === null) {
			return null;
		}

		$current = ['register' => (string)$object->getRegister(), 'schema' => (string)$object->getSchema()];
		if (self::placeOf(register: $current['register'], schema: $current['schema']) === self::placeOf(register: $register, schema: $schema)) {
			// It lives here; the miss was something else, and is not ours to answer.
			return null;
		}

		$movedAt = $this->movedAwayAt(uuid: (string)$object->getUuid(), here: self::placeOf(register: $register, schema: $schema));
		if ($movedAt === null) {
			return null;
		}

		return ['register' => $current['register'], 'schema' => $current['schema'], 'uuid' => (string)$object->getUuid(), 'movedAt' => $movedAt];
	}//end movedFrom()

	/**
	 * The object, wherever it lives, if the caller may read it.
	 *
	 * @param string $identifier The id the caller asked for.
	 * @param bool   $scoped     Whether the caller's RBAC and organisation apply.
	 *
	 * @return ObjectEntity|null The object, or null when it is not there for this caller.
	 */
	private function readable(string $identifier, bool $scoped): ?ObjectEntity {
		try {
			$found = $this->objects->findAcross(find: new MagicIdentifierFind(identifier: $identifier), _rbac: $scoped, _multitenancy: $scoped);
		} catch (Throwable $e) {
			return null;
		}

		$object = ($found['object'] ?? null);
		if (($object instanceof ObjectEntity) === false || $object->isSoftDeleted() === true) {
			return null;
		}

		return $object;
	}//end readable()

	/**
	 * When the object moved away from the address, within the window, or null.
	 *
	 * @param string $uuid The object.
	 * @param string $here The old address, as placeOf() writes it.
	 *
	 * @return string|null The move's time (ATOM), or null when it did not move from here this year.
	 */
	private function movedAwayAt(string $uuid, string $here): ?string {
		$since   = DateTimeImmutable::createFromInterface($this->time->now())->sub(new DateInterval(self::WINDOW));
		$entries = $this->trail->findObjectActions(
			objectUuid: $uuid,
			options: new ActionLookupOptions(actions: [MoveObject::ACTION], limit: self::MOVES_READ)
		);

		return $this->firstMoveFrom(entries: $entries, here: $here, since: $since);
	}//end movedAwayAt()

	/**
	 * The time of the first move from an address within the window, or null.
	 *
	 * @param array<int, \OCA\OpenRegister\Db\AuditTrail> $entries The move entries of the object's trail.
	 * @param string             $here    The old address, as placeOf() writes it.
	 * @param DateTimeImmutable  $since   The start of the window.
	 *
	 * @return string|null The move's time (ATOM), or null when none moved from here within the window.
	 */
	private function firstMoveFrom(array $entries, string $here, DateTimeImmutable $since): ?string {
		foreach ($entries as $entry) {
			$created = $entry->getCreated();
			if (self::isSince(created: $created, since: $since) === false) {
				continue;
			}

			if (self::movedFromPlace(changed: $entry->getChanged()) === $here) {
				return $created->format(DATE_ATOM);
			}
		}

		return null;
	}//end firstMoveFrom()

	/**
	 * A register and schema as one comparable key.
	 *
	 * @param int|string $register The register.
	 * @param int|string $schema   The schema.
	 *
	 * @return string The key.
	 */
	private static function placeOf(int|string $register, int|string $schema): string {
		return json_encode([(string)$register, (string)$schema], JSON_THROW_ON_ERROR);
	}//end placeOf()

	/**
	 * Whether an audit entry was created at or after a moment.
	 *
	 * @param mixed              $created The entry's creation time.
	 * @param \DateTimeInterface $since   The moment.
	 *
	 * @return bool True for a time at or after the moment.
	 *
	 * @phpstan-assert-if-true \DateTimeInterface $created
	 */
	private static function isSince(mixed $created, \DateTimeInterface $since): bool {
		return ($created instanceof \DateTimeInterface) === true && $created >= $since;
	}//end isSince()

	/**
	 * The place a move entry moved the object from.
	 *
	 * @param array<string, mixed> $changed The entry's changes.
	 *
	 * @return string The place key, or '' when the entry names none.
	 */
	private static function movedFromPlace(array $changed): string {
		$from = ($changed['from'] ?? null);
		if (is_array($from) === false) {
			return '';
		}

		return self::placeOf(register: (string)($from['register'] ?? ''), schema: (string)($from['schema'] ?? ''));
	}//end movedFromPlace()
}//end class
