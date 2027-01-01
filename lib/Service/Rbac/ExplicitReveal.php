<?php

/**
 * A property that is shown masked until the reader asks to see it.
 *
 * A property whose authorization block says `"reveal": "explicit"` (a BSN) is
 * rendered as its mask, "*****7609", on every read path, for administrators
 * too: the render boundary, GraphQL, access links, exports, history and MCP.
 * The value is shown only to a single-object read that names the property in
 * `_reveal` ({@see grantFor()}, set by ObjectsController::show), and only after
 * the property's read rule; that reveal is recorded through the RevealCollector.
 *
 * Masking stands down for a system operation (SystemOperationContext) and for
 * server code that asks for the value on purpose ({@see trustedDuring()}), the
 * same two doors the rest of the render boundary leaves open to trusted reads.
 *
 * Because the value never leaves masked, it must not be learnable another way:
 * filtering and sorting on it are refused ({@see refuseOracleQuery()}), and it
 * takes no part in free-text search or facets.
 *
 * Writing back what a reader was shown must not overwrite the value with its
 * mask: {@see restoreMasked()} puts the stored value back.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Kernel\Contracts\Core\RevealInterface;
use OCA\OpenRegister\Kernel\Contracts\SystemOperationContextInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnNameTrait;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\ExplicitRevealQueryException;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCA\OpenRegister\Db\MagicMapper\OrderParameter;

/**
 * The request's reveal grants, and the pure rules of explicit reveal.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) ExplicitRevealRules holds the pure, stateless rules of explicit reveal.
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */
class ExplicitReveal implements ExplicitRevealInterface, RevealInterface {
	use MagicColumnNameTrait;

	/**
	 * The properties a read may see, per object id.
	 *
	 * @var array<string, array<string, true>>
	 */
	private array $grants = [];

	/**
	 * How deep the current trusted call nests.
	 *
	 * @var int
	 */
	private int $trusted = 0;

	/**
	 * The system-operation scope; null on an instance built without its constructor.
	 *
	 * @var SystemOperationContextInterface|null
	 */
	private ?SystemOperationContextInterface $systemScope = null;

	/**
	 * Constructor.
	 *
	 * @param SystemOperationContextInterface|null $systemScope The system-operation scope.
	 */
	public function __construct(
		?SystemOperationContextInterface $systemScope = null,
	) {
		$this->systemScope = $systemScope;
	}//end __construct()

	/**
	 * Let the read of one object see the named properties.
	 *
	 * @param string $objectId The object's id (uuid, or the id the route named).
	 * @param string $reveal   Property names, comma separated (the `_reveal` parameter).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public function grantFor(string $objectId, string $reveal): void {
		$objectId = trim($objectId);
		if ($objectId === '') {
			return;
		}

		foreach (explode(',', $reveal) as $name) {
			$name = trim($name);
			if ($name !== '') {
				$this->grants[$objectId][$name] = true;
			}
		}
	}//end grantFor()

	/**
	 * Whether the read may see this property of this object.
	 *
	 * @param array<int, string> $objectIds The ids the object answers to (uuid, id, slug).
	 * @param string             $property  The property name.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public function isGranted(array $objectIds, string $property): bool {
		foreach ($objectIds as $objectId) {
			if ($objectId !== '' && isset($this->grants[$objectId][$property]) === true) {
				return true;
			}
		}

		return false;
	}//end isGranted()

	/**
	 * Run server code that needs explicit-reveal values unmasked and may filter on them.
	 *
	 * @param callable $operation The code.
	 *
	 * @return mixed What the code returns.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public function trustedDuring(callable $operation): mixed {
		$this->trusted++;
		try {
			return $operation();
		} finally {
			$this->trusted--;
		}
	}//end trustedDuring()

	/**
	 * Whether masking and the query refusal stand down: a system operation, or trusted server code.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public function isTrusted(): bool {
		// NOSEMGREP: php.lang.security.exec-use.exec-use -- SystemOperationContext is a scope flag, no process is started.
		return $this->trusted > 0 || ($this->systemScope ?? new SystemOperationContext())->isActive() === true;
	}//end isTrusted()

	/**
	 * Whether a property definition makes it explicit-reveal. Only the
	 * `authorization.reveal` form counts: a property with an authorization
	 * block is one every read route filters (Schema::hasPropertyAuthorization),
	 * so a top-level `reveal` is ignored rather than half honoured.
	 *
	 * @param mixed $definition The property definition.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public static function isExplicit(mixed $definition): bool {
		return ExplicitRevealRules::isExplicit(definition: $definition);
	}//end isExplicit()

	/**
	 * Whether a property's authorization block makes it explicit-reveal.
	 *
	 * @param mixed $rules The authorization block.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public static function isExplicitRules(mixed $rules): bool {
		return ExplicitRevealRules::isExplicitRules(rules: $rules);
	}//end isExplicitRules()

	/**
	 * The explicit-reveal properties of a schema.
	 *
	 * @param Schema|null $schema The schema.
	 *
	 * @return array<int, string> The property names.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public static function explicitProperties(?Schema $schema): array {
		return ExplicitRevealRules::explicitProperties(schema: $schema);
	}//end explicitProperties()

	/**
	 * The mask of a value: its last four characters behind five stars. A value
	 * of at most twice that length shows no character at all, since its tail
	 * would be most (or all) of the value.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The mask, '' for an empty value.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public static function mask(mixed $value): string {
		return ExplicitRevealRules::mask(value: $value);
	}//end mask()

	/**
	 * Mask every explicit-reveal value of an object, with no grant: the routes
	 * that never reveal (GraphQL, access links, exports).
	 *
	 * @param Schema|null          $schema The object's schema.
	 * @param array<string, mixed> $object The object.
	 *
	 * @return array<string, mixed> The object, masked.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public static function maskAll(?Schema $schema, array $object): array {
		return ExplicitRevealRules::maskAll(schema: $schema, object: $object);
	}//end maskAll()

	/**
	 * Mask the explicit-reveal values of a history entry's change set:
	 * `{prop: {old, new}}` or `{prop: value}`.
	 *
	 * @param Schema|null          $schema  The object's schema.
	 * @param array<string, mixed> $changed The change set.
	 *
	 * @return array<string, mixed> The change set, masked.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public static function maskChanges(?Schema $schema, array $changed): array {
		return ExplicitRevealRules::maskChanges(schema: $schema, changed: $changed);
	}//end maskChanges()

	/**
	 * Refuse a query that filters or sorts on an explicit-reveal property.
	 *
	 * A filter or a sort on a value that is only ever shown masked would let
	 * a reader learn it without the logged reveal (try values, read the order).
	 * Trusted server code may filter: it asked for the value on purpose.
	 *
	 * @param array<mixed> $query  The search query.
	 * @param Schema|null  $schema The schema searched.
	 *
	 * @return void
	 *
	 * @throws ExplicitRevealQueryException When the query names such a property.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public function refuseOracleQuery(array $query, ?Schema $schema): void {
		$names = self::explicitProperties(schema: $schema);
		if ($names === [] || $this->isTrusted() === true) {
			return;
		}

		$name = $this->firstFilteredOrSorted(names: $names, query: $query);
		if ($name !== null) {
			throw new ExplicitRevealQueryException(
				message: sprintf('\'%s\' is shown only on request, so it cannot be filtered or sorted on.', $name)
			);
		}
	}//end refuseOracleQuery()

	/**
	 * The first of these properties, in schema order, the query filters or sorts on.
	 *
	 * A key counts when it names the property's column in any spelling: a
	 * cross-schema search orders and filters on the column, and another schema
	 * may spell the same column differently (`first_name` for `firstName`).
	 *
	 * @param array<int, string> $names The explicit-reveal properties.
	 * @param array<mixed>       $query The search query.
	 *
	 * @return string|null The property, or null when the query names none of them.
	 */
	private function firstFilteredOrSorted(array $names, array $query): ?string {
		$order = (new OrderParameter(order: $query['_order'] ?? []))->fields();
		$columns = array_map(
			fn (int|string $key): string => $this->sanitizeColumnName(name: $key),
			array_merge(array_keys($query), array_keys($order))
		);

		foreach ($names as $name) {
			if (in_array($this->sanitizeColumnName(name: $name), $columns, true) === true) {
				return $name;
			}
		}

		return null;
	}//end firstFilteredOrSorted()

	/**
	 * Put a stored value back where a write sends its mask.
	 *
	 * @param MaskedWrite $write The schema, the write payload and the stored object, unrendered.
	 *
	 * @return array<string, mixed> The payload.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public static function restoreMasked(MaskedWrite $write): array {
		return ExplicitRevealRules::restoreMasked(write: $write);
	}//end restoreMasked()

}//end class
