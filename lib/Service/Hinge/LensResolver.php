<?php

/**
 * LensResolver — a property that shows a referenced record's field, live.
 *
 * Copying the besluit's date onto the bezwaar makes two dates that disagree the
 * moment one of them moves. A lens holds the path, not the value, and resolves
 * it on read (D-2). Where the reader may not see the referenced object, the
 * lens says withheld rather than nothing at all, because an empty date reads as
 * "there is no besluit" (D-3).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Hinge
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Hinge;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves a schema's declared lenses onto an object's rendered data.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Hinge
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) A lens reads through the object,
 *   schema and permission layers by definition.
 */
class LensResolver {

	/**
	 * The marker a lens renders as when the caller may not read through it.
	 *
	 * An empty value reads as "there is no besluit"; this reads as "you may not
	 * see it". The difference matters most exactly where the information is
	 * sensitive, so the two are never rendered the same way.
	 *
	 * @var array<string, mixed>
	 */
	public const WITHHELD = [
		'@withheld' => true,
		'reason' => 'access',
	];

	/**
	 * The most entries a per-request memo keeps before it starts over.
	 *
	 * A web request renders one page; a long-running process (a job, an
	 * export) may render many, and must neither grow without bound nor keep
	 * an answer for long.
	 *
	 * @var int
	 */
	private const MEMO_LIMIT = 256;

	/**
	 * The referenced objects this request already read, by reference; false when the read failed.
	 *
	 * Rows of one page often point at the same record (one besluit behind many
	 * rows), and the read is a lookup across every object table.
	 *
	 * @var array<string, ObjectEntity|false>
	 */
	private array $referencedMemo = [];

	/**
	 * The read verdicts this request already reached, by caller and referenced object.
	 *
	 * @var array<string, bool>
	 */
	private array $verdictMemo = [];

	/**
	 * Wire the lookups a lens resolves through.
	 *
	 * @param LensLookups                $lookups           The object storage and the schema lookup.
	 * @param PermissionHandlerInterface $permissionHandler The read check over the referenced record.
	 * @param IUserSession               $userSession       The caller, for that check.
	 * @param LoggerInterface            $logger            PSR logger for unresolvable lenses.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function __construct(
		private readonly LensLookups $lookups,
		private readonly PermissionHandlerInterface $permissionHandler,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Apply a schema's lenses to one object's data.
	 *
	 * Returns the data unchanged when the schema declares no lens, which is the
	 * whole of the backwards-compatibility promise: a schema that says nothing
	 * about lenses behaves exactly as it did.
	 *
	 * @param Schema|null $schema The schema of the object being rendered.
	 * @param array       $data   The object's rendered data.
	 * @param bool        $_rbac  Whether the caller's access is being enforced.
	 *
	 * @return array The data, with every declared lens resolved.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) `_rbac` is the established
	 *   access-flag convention across the object layer (MagicSearchHandler,
	 *   PermissionHandlerInterface, ObjectService all take it); splitting this one method
	 *   in two would make it the exception rather than the rule.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function apply(?Schema $schema, array $data, bool $_rbac = true): array {
		foreach (($schema?->getLenses() ?? []) as $name => $lens) {
			$data[$name] = $this->resolveOne(target: $this->targetOf(lens: $lens, data: $data), _rbac: $_rbac);
		}

		return $data;
	}//end apply()

	/**
	 * What one lens reads, or null when the object holds no reference to follow.
	 *
	 * @param array $lens The declaration: `through` and `property`.
	 * @param array $data The object's own data, holding the reference.
	 *
	 * @return LensTarget|null The referenced record and the property, or null.
	 */
	private function targetOf(array $lens, array $data): ?LensTarget {
		$reference = $this->referenceIdentifier(value: ($data[$lens['through']] ?? null));
		if ($reference === null) {
			return null;
		}

		return new LensTarget(reference: $reference, property: $lens['property']);
	}//end targetOf()

	/**
	 * The property names a schema declares as lenses.
	 *
	 * Written by nobody: a lens is resolved at read and refused on write, so
	 * the save path asks for this list to know what to refuse.
	 *
	 * @param Schema|null $schema The schema being written to.
	 *
	 * @return array<int, string> The lens property names.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public static function lensPropertyNames(?Schema $schema): array {
		if ($schema === null) {
			return [];
		}

		return array_keys($schema->getLenses());
	}//end lensPropertyNames()

	/**
	 * The lens properties a payload names, which is what a write is refused for.
	 *
	 * Presence is the test, not the value: a lens is stored nowhere, so there is
	 * no stored value a sent one could agree with. A client that read the object
	 * must drop its lens properties before sending it back.
	 *
	 * @param Schema|null $schema The schema being written to.
	 * @param array       $object The incoming payload.
	 *
	 * @return array<int, string> The lens properties the payload names, in declaration order.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public static function refusedLensWrites(?Schema $schema, array $object): array {
		$named = [];
		foreach (self::lensPropertyNames(schema: $schema) as $name) {
			if (array_key_exists($name, $object) === true) {
				$named[] = $name;
			}
		}

		return $named;
	}//end refusedLensWrites()

	/**
	 * Resolve one lens to a value, to the withheld marker, or to null.
	 *
	 * @param LensTarget|null $target What the lens reads; null when there is no reference.
	 * @param bool            $_rbac  Whether the caller's access is being enforced.
	 *
	 * @return mixed The referenced value, the withheld marker, or null.
	 */
	private function resolveOne(?LensTarget $target, bool $_rbac): mixed {
		if ($target === null) {
			return null;
		}

		$referenced = $this->referenced(reference: $target->reference);
		if ($referenced === null) {
			return null;
		}

		return $this->readReferencedProperty(referenced: $referenced, property: $target->property, _rbac: $_rbac);
	}//end resolveOne()

	/**
	 * Read one property of a referenced object, or answer the withheld marker.
	 *
	 * @param ObjectEntity $referenced The referenced object.
	 * @param string       $property   The property to read, dot-separated for nesting.
	 * @param bool         $_rbac      Whether the caller's access is being enforced.
	 *
	 * @return mixed The value, or the withheld marker when the caller may not read the object.
	 */
	private function readReferencedProperty(ObjectEntity $referenced, string $property, bool $_rbac): mixed {
		if ($this->mayRead(referenced: $referenced, _rbac: $_rbac) === false) {
			return self::WITHHELD;
		}

		return $this->readPath(data: $referenced->getObject(), path: $property);
	}//end readReferencedProperty()

	/**
	 * The referenced object, read once per request, or null when it cannot be read.
	 *
	 * @param string $reference The reference the lens follows.
	 *
	 * @return ObjectEntity|null The referenced object, or null.
	 */
	private function referenced(string $reference): ?ObjectEntity {
		if (array_key_exists($reference, $this->referencedMemo) === false) {
			if (count($this->referencedMemo) >= self::MEMO_LIMIT) {
				$this->referencedMemo = [];
			}

			$this->referencedMemo[$reference] = $this->readReferenced(reference: $reference);
		}

		$referenced = $this->referencedMemo[$reference];
		if ($referenced === false) {
			return null;
		}

		return $referenced;
	}//end referenced()

	/**
	 * Read the referenced object, or false when it cannot be read.
	 *
	 * @param string $reference The reference the lens follows.
	 *
	 * @return ObjectEntity|false The referenced object, or false.
	 */
	private function readReferenced(string $reference): ObjectEntity|false {
		try {
			// Read the referenced object WITHOUT the access filter, then decide.
			// A filtered read cannot tell "there is no besluit" from "you may not
			// see it", and rendering those two the same way is the defect D-3
			// exists to prevent. Nothing but the one declared property leaves
			// resolveOne(), and only after mayRead() says so.
			return $this->objectFinder()->find(
				identifier: $reference,
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->debug(
				sprintf('[LensResolver] Referenced object "%s" could not be read: %s', $reference, $e->getMessage())
			);
			return false;
		}
	}//end readReferenced()

	/**
	 * Whether the caller may read the referenced object.
	 *
	 * A referenced object whose schema cannot be resolved is treated as
	 * unreadable, not as readable: a lens that fails open is a disclosure.
	 *
	 * @param ObjectEntity $referenced The referenced object.
	 * @param bool         $_rbac      Whether the caller's access is being enforced.
	 *
	 * @return bool True when the caller may read it.
	 */
	private function mayRead(ObjectEntity $referenced, bool $_rbac): bool {
		if ($_rbac === false) {
			return true;
		}

		$userId = $this->userSession->getUser()?->getUID();
		$key = ($userId ?? '') . '|' . ($referenced->getUuid() ?? spl_object_id($referenced));
		if (array_key_exists($key, $this->verdictMemo) === false) {
			if (count($this->verdictMemo) >= self::MEMO_LIMIT) {
				$this->verdictMemo = [];
			}

			$this->verdictMemo[$key] = $this->decideRead(referenced: $referenced, userId: $userId);
		}

		return $this->verdictMemo[$key];
	}//end mayRead()

	/**
	 * Run the read check of the referenced object's schema for the caller.
	 *
	 * @param ObjectEntity $referenced The referenced object.
	 * @param string|null  $userId     The caller, null when anonymous.
	 *
	 * @return bool True when the caller may read it.
	 */
	private function decideRead(ObjectEntity $referenced, ?string $userId): bool {
		try {
			$schema = $this->lookups->schemaMapper->find(
				id: $referenced->getSchema(),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->debug(
				sprintf('[LensResolver] Schema of a referenced object could not be read: %s', $e->getMessage())
			);
			return false;
		}

		return $this->permissionHandler->hasPermission(
			ask: (new PermissionAsk(schema: $schema, action: 'read'))
				->askedBy(userId: $userId, objectOwner: $referenced->getOwner())
				->about(object: $referenced, register: null),
			_rbac: true
		);
	}//end decideRead()

	/**
	 * The object storage the referenced record is read from.
	 *
	 * @return MagicObjectFinderInterface The finder role of the object storage.
	 */
	private function objectFinder(): MagicObjectFinderInterface {
		return $this->lookups->magicMapper;
	}//end objectFinder()

	/**
	 * The uuid or id a reference property holds.
	 *
	 * A `$ref` property may hold a bare identifier, a uri ending in one, or an
	 * already-extended object carrying its own id.
	 *
	 * @param mixed $value The reference property's value.
	 *
	 * @return string|null The identifier, or null when there is none.
	 */
	private function referenceIdentifier(mixed $value): ?string {
		if (is_array($value) === true) {
			return $this->embeddedIdentifier(object: $value);
		}

		return $this->scalarIdentifier(value: $value);
	}//end referenceIdentifier()

	/**
	 * The identifier a scalar reference holds: a bare identifier, the last segment of a uri, or an integer.
	 *
	 * @param mixed $value The reference property's value.
	 *
	 * @return string|null The identifier, or null when there is none.
	 */
	private function scalarIdentifier(mixed $value): ?string {
		if (is_string($value) === true && $value !== '') {
			$segments = explode('/', rtrim($value, '/'));
			return end($segments);
		}

		if (is_int($value) === true) {
			return (string)$value;
		}

		return null;
	}//end scalarIdentifier()

	/**
	 * The id an already-extended referenced object carries: its `id`, else its `uuid`.
	 *
	 * @param array $object The extended object.
	 *
	 * @return string|null The identifier, or null when it is not a non-empty string.
	 */
	private function embeddedIdentifier(array $object): ?string {
		$candidate = ($object['id'] ?? ($object['uuid'] ?? null));
		if (is_string($candidate) === true && $candidate !== '') {
			return $candidate;
		}

		return null;
	}//end embeddedIdentifier()

	/**
	 * Read a dot path out of the referenced record's data.
	 *
	 * @param array  $data The referenced record's data.
	 * @param string $path The property to read, dot-separated for nesting.
	 *
	 * @return mixed The value, or null when the path leads nowhere.
	 */
	private function readPath(array $data, string $path): mixed {
		$cursor = $data;
		foreach (explode('.', $path) as $segment) {
			if (is_array($cursor) === false || array_key_exists($segment, $cursor) === false) {
				return null;
			}

			$cursor = $cursor[$segment];
		}

		return $cursor;
	}//end readPath()
}//end class
