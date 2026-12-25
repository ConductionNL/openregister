<?php

/**
 * Finds an object's one lifecycle definition and reads its edges.
 *
 * Edges mode (change lifecycle-edges-read-from-a-definition-object) reads a
 * lifecycle's transitions from a definition object: the one object of the
 * block's `schema` whose `match` properties equal the transitioning object's
 * and whose `where` properties equal their constants. This class finds it and
 * hands its data to {@see LifecycleEdgeList}. It fails closed: no definition,
 * two, or a list with no usable edge all answer a refusal code and no
 * transitions, never "anything goes".
 *
 * The definition is read as the system (no RBAC, no organisation scope): the
 * definition governs the move whatever the caller may read, and `match` on the
 * object's own references is what scopes it. A caller who cannot read the case
 * type still has the case type's moves enforced on them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Resolves the transitions an `edges` block gives one object.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 *
 * @psalm-suppress UnusedClass
 */
final class LifecycleEdgeResolver {

	/**
	 * No definition matches the object.
	 */
	public const NO_DEFINITION = 'lifecycle-edges-no-definition';

	/**
	 * More than one definition matches the object.
	 */
	public const AMBIGUOUS = 'lifecycle-edges-ambiguous-definition';

	/**
	 * Resolutions already made in this request, keyed by the definition read.
	 *
	 * @var array<array-key, array{transitions: array<string, array<string, mixed>>, refusal: string|null}>
	 */
	private array $memo = [];

	/**
	 * Wire the resolver.
	 *
	 * The object read path comes from the container when first needed: the
	 * save-path listeners hold this resolver, and resolving ObjectService while
	 * they are built would run in a circle through ObjectService itself.
	 *
	 * @param ContainerInterface $container Supplies ObjectOperationsInterface.
	 * @param LifecycleEdgeList  $list      Reads one definition's edges.
	 * @param LoggerInterface    $logger    Where skipped edges are reported.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LifecycleEdgeList $list,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The object read path.
	 *
	 * @return ObjectOperationsInterface
	 */
	private function objects(): ObjectOperationsInterface {
		return $this->container->get(ObjectOperationsInterface::class);
	}//end objects()

	/**
	 * The transitions the object's definition gives it, or the refusal that applies instead.
	 *
	 * @param ObjectEntity         $object The transitioning object.
	 * @param array<string, mixed> $edges  The `edges` block.
	 *
	 * @return array{transitions: array<string, array<string, mixed>>, refusal: string|null}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function transitionsFor(ObjectEntity $object, array $edges): array {
		$wanted = $this->wantedValues(edges: $edges, data: $object->getObject());
		$pin = $this->pinOf(edges: $edges, data: $object->getObject());
		$register = (string)$object->getRegister();
		$key = json_encode(
			[(string)($edges['schema'] ?? ''), $register, $wanted, $pin, ($edges['list'] ?? ''), ($edges['keys'] ?? []), ($edges['defaults'] ?? [])],
			(JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)
		);
		if (isset($this->memo[$key]) === true) {
			return $this->memo[$key];
		}

		$this->memo[$key] = $this->resolve(edges: $edges, register: $register, wanted: $wanted, pin: $pin);

		return $this->memo[$key];
	}//end transitionsFor()

	/**
	 * Find the one definition and read it.
	 *
	 * @param array<string, mixed>  $edges    The `edges` block.
	 * @param string                $register The object's register.
	 * @param array<string, scalar> $wanted   Definition property to the value it must hold.
	 * @param string                $pin      The definition id the object pins, or ''.
	 *
	 * @return array{transitions: array<string, array<string, mixed>>, refusal: string|null}
	 */
	private function resolve(array $edges, string $register, array $wanted, string $pin): array {
		$schema = (string)($edges['schema'] ?? '');
		$matches = $this->definitionsFor(schema: $schema, register: $register, wanted: $wanted, pin: $pin);
		if (count($matches) !== 1) {
			$refusal = self::NO_DEFINITION;
			if (count($matches) > 1) {
				$refusal = self::AMBIGUOUS;
			}

			return ['transitions' => [], 'refusal' => $refusal];
		}

		$definition = $matches[0];
		$read = $this->list->read(definition: $definition->getObject(), edges: $edges);
		if ($read['skipped'] !== []) {
			$this->logger->warning(
				message: 'Lifecycle edges skipped in definition {definition}: positions {positions} lack a usable from/to or repeat an id.',
				context: ['definition' => (string)$definition->getUuid(), 'positions' => implode(', ', $read['skipped'])]
			);
		}

		if ($read['transitions'] === []) {
			return ['transitions' => [], 'refusal' => self::NO_DEFINITION];
		}

		return ['transitions' => $read['transitions'], 'refusal' => null];
	}//end resolve()

	/**
	 * What every matching definition must hold: `match` read off the object, `where` as declared.
	 *
	 * @param array<string, mixed> $edges The `edges` block.
	 * @param array<string, mixed> $data  The object's data.
	 *
	 * @return array<string, scalar> Definition property to value; an empty object value stays '' unless
	 *                               `matchIfEmpty` names a value for that definition property.
	 */
	private function wantedValues(array $edges, array $data): array {
		$wanted = $this->matchedValues(edges: $edges, data: $data);
		foreach ((array)($edges['where'] ?? []) as $definitionProperty => $constant) {
			if (is_scalar($constant) === true) {
				$wanted[(string)$definitionProperty] = $constant;
			}
		}

		return $wanted;
	}//end wantedValues()

	/**
	 * The `match` values read off the object, with `matchIfEmpty` standing in for an empty one.
	 *
	 * @param array<string, mixed> $edges The `edges` block.
	 * @param array<string, mixed> $data  The object's data.
	 *
	 * @return array<string, scalar> Definition property to value.
	 */
	private function matchedValues(array $edges, array $data): array {
		$wanted  = [];
		$ifEmpty = (array)($edges['matchIfEmpty'] ?? []);
		foreach ((array)($edges['match'] ?? []) as $definitionProperty => $objectProperty) {
			$wanted[(string)$definitionProperty] = $this->matchedValue(
				value: ($data[(string)$objectProperty] ?? ''),
				ifEmpty: ($ifEmpty[$definitionProperty] ?? null)
			);
		}

		return $wanted;
	}//end matchedValues()

	/**
	 * One matched value: a non-scalar reads as '', and an empty value as `ifEmpty` when that is scalar.
	 *
	 * @param mixed $value   The object's value.
	 * @param mixed $ifEmpty The declared `matchIfEmpty` value, or null.
	 *
	 * @return scalar
	 */
	private function matchedValue(mixed $value, mixed $ifEmpty): bool|int|float|string {
		if (is_scalar($value) === false) {
			$value = '';
		}

		if ($value === '' && is_scalar($ifEmpty) === true) {
			return $ifEmpty;
		}

		return $value;
	}//end matchedValue()

	/**
	 * The definitions that hold every wanted value.
	 *
	 * Non-empty string values narrow the read; every value is then checked
	 * here, because a store's filter on a boolean or on an absent property is
	 * not something this rule should depend on.
	 *
	 * @param string                $schema   The definition schema.
	 * @param string                $register The object's register.
	 * @param array<string, scalar> $wanted   Definition property to value.
	 *
	 * @return list<ObjectEntity>
	 */
	private function definitions(string $schema, string $register, array $wanted): array {
		if ($schema === '' || $wanted === []) {
			return [];
		}

		$filters = $this->narrowingFilters(schema: $schema, register: $register, wanted: $wanted);
		$found   = $this->objects()->findAll(config: ['filters' => $filters], _rbac: false, _multitenancy: false);

		return array_values(
			array_filter(
				$found,
				fn ($candidate): bool => $candidate instanceof ObjectEntity && $this->holds(data: $candidate->getObject(), wanted: $wanted) === true
			)
		);
	}//end definitions()

	/**
	 * The candidate definitions: the pinned one when the object pins one, else those `match` and `where` select.
	 *
	 * @param string                $schema   The definition schema.
	 * @param string                $register The object's register.
	 * @param array<string, scalar> $wanted   Definition property to value.
	 * @param string                $pin      The pinned definition id, or ''.
	 *
	 * @return list<ObjectEntity>
	 */
	private function definitionsFor(string $schema, string $register, array $wanted, string $pin): array {
		if ($pin !== '') {
			return $this->pinned(schema: $schema, register: $register, pin: $pin);
		}

		return $this->definitions(schema: $schema, register: $register, wanted: $wanted);
	}//end definitionsFor()

	/**
	 * The definition id the object pins through `edges.pin`, or '' when it pins none.
	 *
	 * @param array<string, mixed> $edges The `edges` block.
	 * @param array<string, mixed> $data  The object's data.
	 *
	 * @return string
	 */
	private function pinOf(array $edges, array $data): string {
		$property = ($edges['pin'] ?? '');
		if (is_string($property) === false || $property === '') {
			return '';
		}

		return $this->idOf(value: ($data[$property] ?? ''));
	}//end pinOf()

	/**
	 * The id a pin value carries: itself, or an embedded object's `id` (else `uuid`); '' when not a string or int.
	 *
	 * @param mixed $value The pin property's value.
	 *
	 * @return string
	 */
	private function idOf(mixed $value): string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['uuid'] ?? ''));
		}

		if (is_string($value) === false && is_int($value) === false) {
			return '';
		}

		return (string)$value;
	}//end idOf()

	/**
	 * The pinned definition: the definition of the edges schema whose id or uuid is the pin.
	 *
	 * A pin that names nothing readable yields no match, so the caller refuses rather
	 * than falling back to `match`: an object pinned to one version must not move
	 * along another version's edges.
	 *
	 * @param string $schema   The definition schema.
	 * @param string $register The object's register.
	 * @param string $pin      The pinned definition id or uuid.
	 *
	 * @return list<ObjectEntity>
	 */
	private function pinned(string $schema, string $register, string $pin): array {
		if ($schema === '') {
			return [];
		}

		$filters = $this->scopeFilters(schema: $schema, register: $register);
		$found   = $this->objects()->findAll(config: ['filters' => $filters, 'ids' => [$pin]], _rbac: false, _multitenancy: false);

		return array_values(
			array_filter(
				$found,
				fn ($candidate): bool => $candidate instanceof ObjectEntity && $this->isPinned(candidate: $candidate, pin: $pin) === true
			)
		);
	}//end pinned()

	/**
	 * Whether the candidate's uuid or id is the pin.
	 *
	 * @param ObjectEntity $candidate The candidate definition.
	 * @param string       $pin       The pinned definition id or uuid.
	 *
	 * @return bool
	 */
	private function isPinned(ObjectEntity $candidate, string $pin): bool {
		return (string)$candidate->getUuid() === $pin || (string)$candidate->getId() === $pin;
	}//end isPinned()

	/**
	 * The schema filter, plus the register when the object has one.
	 *
	 * @param string $schema   The definition schema.
	 * @param string $register The object's register.
	 *
	 * @return array<string, string>
	 */
	private function scopeFilters(string $schema, string $register): array {
		$filters = ['schema' => $schema];
		if ($register !== '') {
			$filters['register'] = $register;
		}

		return $filters;
	}//end scopeFilters()

	/**
	 * The store filters that narrow the read: schema, register and every non-empty string value.
	 *
	 * @param string                $schema   The definition schema.
	 * @param string                $register The object's register.
	 * @param array<string, scalar> $wanted   Definition property to value.
	 *
	 * @return array<string, scalar>
	 */
	private function narrowingFilters(string $schema, string $register, array $wanted): array {
		$filters = $this->scopeFilters(schema: $schema, register: $register);
		foreach ($wanted as $property => $value) {
			if (is_string($value) === true && $value !== '') {
				$filters[$property] = $value;
			}
		}

		return $filters;
	}//end narrowingFilters()

	/**
	 * Whether a definition holds every wanted value; an empty wanted value matches an empty or absent property.
	 *
	 * @param array<string, mixed>  $data   The definition's data.
	 * @param array<string, scalar> $wanted Definition property to value.
	 *
	 * @return bool
	 */
	private function holds(array $data, array $wanted): bool {
		foreach ($wanted as $property => $value) {
			$actual = ($data[$property] ?? '');
			if ($value === '' && $actual === '') {
				continue;
			}

			if ($actual !== $value) {
				return false;
			}
		}

		return true;
	}//end holds()
}//end class
