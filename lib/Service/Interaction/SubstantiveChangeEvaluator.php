<?php

/**
 * Did this write give a reader something new to see?
 *
 * WHY THIS CLASS EXISTS AT ALL. Without it, every write marks an object unread
 * for everybody, and the first nightly recalculation of a computed field marks
 * four hundred cases unread overnight. A badge that lights up for reasons the
 * reader cannot see is a badge people learn to ignore, which costs more than
 * having no badge.
 *
 * WHERE THE ANSWER COMES FROM. The schema, per ADR-031: `x-openregister-read-state`
 * declares which properties and which sub-resources count. A leaf app's
 * controller never decides this, because two leaf apps reading the same register
 * would then disagree about what "new" means.
 *
 * WHAT AN UNDECLARED SCHEMA GETS. A change to any property that is not computed.
 * That is the safe default in the direction that matters: a schema author who
 * has declared nothing gets a badge that is occasionally too eager, never one
 * that is silently dead. Computed properties are excluded even undeclared,
 * because they are the one class of change the system makes to itself.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Interaction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-read-state/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Interaction;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Lifecycle\SchemaReading;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectReadStatePropertiesEvent;
use OCP\EventDispatcher\IEventDispatcher;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads `x-openregister-read-state` and answers one question about one write.
 */
class SubstantiveChangeEvaluator implements SubstantiveChangeEvaluatorInterface {

	/**
	 * The schema annotation this evaluator reads.
	 *
	 * @var string
	 */
	public const ANNOTATION = 'x-openregister-read-state';

	/**
	 * The sub-resource every object has, whether or not a schema declares one.
	 *
	 * Files are OpenRegister's own sub-resource: the folder exists for every
	 * object, so a schema that declares nothing still gets a files badge.
	 *
	 * @var string
	 */
	public const FILES = 'files';

	/**
	 * Resolved annotations per schema id, for this request.
	 *
	 * A bulk write touches one schema hundreds of times; re-reading the schema
	 * row per object would turn one save into an N+1 on the write path.
	 *
	 * @var array<array-key, array<string, mixed>>
	 */
	private array $annotationMemo = [];

	/**
	 * Resolves the object's schema.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Puts values in the form a reader sees.
	 *
	 * @var ValueNormaliser
	 */
	private readonly ValueNormaliser $normaliser;

	/**
	 * Constructor.
	 *
	 * @param SchemaReading         $schemas    Resolves the object's schema; logs a failed read.
	 * @param IEventDispatcher|null $dispatcher Asks leaf apps to narrow the declared properties per object.
	 */
	public function __construct(
		SchemaReading $schemas,
		private readonly ?IEventDispatcher $dispatcher = null,
	) {
		$this->schemaMapper = $schemas->schemaMapper;
		$this->logger = $schemas->logger;
		$this->normaliser = new ValueNormaliser();
	}//end __construct()

	/**
	 * Whether one write gave other readers something new to see.
	 *
	 * A write with no previous state is a creation, which is substantive by
	 * definition: nobody has seen it, and there is no read state to invalidate
	 * anyway.
	 *
	 * @param ObjectEntity $new The object as it now stands.
	 * @param ObjectEntity|null $old The object as it stood before, when known.
	 *
	 * @return boolean True when the change should make the object unread again.
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-an-object-carries-a-read-state-per-user-req-ors-001
	 */
	#[\Override]
	public function isSubstantive(ObjectEntity $new, ?ObjectEntity $old = null): bool {
		if ($old === null) {
			return true;
		}

		$changed = $this->changedProperties(new: $new, old: $old);
		if ($changed === []) {
			return false;
		}

		return $this->touchesReadableProperty(object: $new, changed: $changed);
	}//end isSubstantive()

	/**
	 * Whether a changed property is one readers see.
	 *
	 * @param ObjectEntity       $object  The object as it now stands.
	 * @param array<int, string> $changed The names of the properties the write changed.
	 *
	 * @return boolean True when at least one changed property counts.
	 */
	private function touchesReadableProperty(ObjectEntity $object, array $changed): bool {
		$schema   = $this->resolveSchema(object: $object);
		$declared = $this->narrowedProperties(object: $object, schema: $schema);

		if ($declared !== null) {
			// A schema that names its properties means exactly those: a change
			// to anything else is a technical touch. A listener may have
			// narrowed the list for this object, never widened it.
			return array_intersect($changed, $declared) !== [];
		}

		return array_diff($changed, $this->computedProperties(schema: $schema)) !== [];

	}//end touchesReadableProperty()

	/**
	 * The sub-resources this object's schema declares, with how to count them.
	 *
	 * Always includes `files`, which OpenRegister owns for every object. A
	 * declaration may add array-valued properties whose entries carry a date,
	 * which is how a case's messages and notes become tab badges without
	 * OpenRegister knowing what a message is.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<string, array<string, string>> Sub-resource name to its descriptor.
	 *
	 * @spec openspec/specs/object-read-state/spec.md#requirement-unread-is-a-filter-and-a-badge-resolved-in-the-query-req-ors-002
	 */
	public function subResources(ObjectEntity $object): array {
		$resources = [self::FILES => ['kind' => self::FILES]];

		$annotation = $this->annotation(schema: $this->resolveSchema(object: $object));
		$declared = ($annotation['subResources'] ?? null);
		if (is_array($declared) === false) {
			return $resources;
		}

		foreach ($declared as $name => $descriptor) {
			$resource = $this->declaredSubResource(name: $name, descriptor: $descriptor);
			if ($resource !== null) {
				$resources[$name] = $resource;
			}
		}

		return $resources;

	}//end subResources()

	/**
	 * One declared sub-resource, or null when its declaration cannot be counted.
	 *
	 * @param mixed $name       The declared name.
	 * @param mixed $descriptor The declared descriptor.
	 *
	 * @return array<string, string>|null The sub-resource, or null to leave it out.
	 */
	private function declaredSubResource(mixed $name, mixed $descriptor): ?array {
		if (self::isCountable(name: $name, descriptor: $descriptor) === false) {
			return null;
		}

		if ((string)($descriptor['kind'] ?? 'property') === self::FILES) {
			return ['kind' => self::FILES];
		}

		return $this->propertySubResource(name: $name, descriptor: $descriptor);
	}//end declaredSubResource()

	/**
	 * Whether a sub-resource declaration can be counted: a non-empty name with a descriptor map.
	 *
	 * @param mixed $name       The declared name.
	 * @param mixed $descriptor The declared descriptor.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true non-empty-string $name
	 * @psalm-assert-if-true array $descriptor
	 * @phpstan-assert-if-true non-empty-string $name
	 * @phpstan-assert-if-true array $descriptor
	 */
	private static function isCountable(mixed $name, mixed $descriptor): bool {
		return is_string($name) === true && $name !== '' && is_array($descriptor) === true;
	}//end isCountable()

	/**
	 * A property sub-resource, or null when it does not name both its property and its date field.
	 *
	 * @param string $name       The declared name, which is also the default property.
	 * @param array  $descriptor The declared descriptor.
	 *
	 * @return array<string, string>|null The sub-resource, or null to leave it out.
	 */
	private function propertySubResource(string $name, array $descriptor): ?array {
		// A property sub-resource must name the property it counts and the
		// date field on each entry. Without both there is nothing to
		// compare against the seen moment, and a badge that cannot be
		// computed must be absent rather than zero.
		$property = (string)($descriptor['property'] ?? $name);
		$dateField = (string)($descriptor['dateField'] ?? '');
		if ($property === '' || $dateField === '') {
			return null;
		}

		return ['kind' => 'property', 'property' => $property, 'dateField' => $dateField];
	}//end propertySubResource()

	/**
	 * The property names whose values differ between two versions.
	 *
	 * Compared by meaning rather than by storage: see ValueNormaliser.
	 *
	 * @param ObjectEntity $new The object as it now stands.
	 * @param ObjectEntity $old The object as it stood before.
	 *
	 * @return array<int, string> The changed property names.
	 */
	private function changedProperties(ObjectEntity $new, ObjectEntity $old): array {
		$newBody = $this->body(object: $new);
		$oldBody = $this->body(object: $old);

		$names = array_unique(array_merge(array_keys($newBody), array_keys($oldBody)));
		$changed = [];
		foreach ($names as $name) {
			if (is_string($name) === false) {
				continue;
			}

			if ($this->normaliser->normalised(value: ($newBody[$name] ?? null)) !== $this->normaliser->normalised(value: ($oldBody[$name] ?? null))) {
				$changed[] = $name;
			}
		}

		return $changed;

	}//end changedProperties()


	/**
	 * One object's decoded body.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<string, mixed> The body, or an empty array.
	 */
	private function body(ObjectEntity $object): array {
		return $object->getObject();
	}//end body()

	/**
	 * The schema's declared properties, narrowed for this one object by any listener.
	 *
	 * A schema that names no properties gets null, so the caller keeps its
	 * "every non-computed property" default; no listener is asked then,
	 * because there is no floor to narrow. A listener can only narrow, so
	 * the schema's list stays the most a write can count. A listener that
	 * throws is logged and the schema's list stands: a failed narrowing
	 * makes a badge too eager, never silently dark.
	 *
	 * @param ObjectEntity $object The object as it will be stored.
	 * @param Schema|null  $schema The object's schema, when it resolved.
	 *
	 * @return array<int, string>|null The properties that count, or null when the schema names none.
	 *
	 * @spec openspec/specs/object-read-state/spec.md
	 */
	private function narrowedProperties(ObjectEntity $object, ?Schema $schema): ?array {
		$declared = $this->declaredProperties(schema: $schema);
		if ($declared === []) {
			return null;
		}

		if ($schema === null) {
			return $declared;
		}

		return $this->dispatchedProperties(event: new ObjectReadStatePropertiesEvent(object: $object, schema: $schema, declared: $declared));
	}//end narrowedProperties()

	/**
	 * Ask the listeners to narrow the properties; the schema's list stands without a
	 * dispatcher or when a listener throws.
	 *
	 * @param ObjectReadStatePropertiesEvent $event The event, carrying the schema's list.
	 *
	 * @return array<int, string> The properties that count.
	 */
	private function dispatchedProperties(ObjectReadStatePropertiesEvent $event): array {
		if ($this->dispatcher === null) {
			return $event->getDeclared();
		}

		try {
			$this->dispatcher->dispatchTyped($event);
		} catch (Throwable $e) {
			$this->logger->warning(
				sprintf('[SubstantiveChangeEvaluator] narrowing the read-state properties failed, the schema\'s list stands: %s', $e->getMessage())
			);
			return $event->getDeclared();
		}

		return $event->getProperties();
	}//end dispatchedProperties()

	/**
	 * The properties the schema declares as substantive.
	 *
	 * @param Schema|null $schema The object's schema, when it resolved.
	 *
	 * @return array<int, string> The declared property names.
	 */
	private function declaredProperties(?Schema $schema): array {
		$declared = ($this->annotation(schema: $schema)['properties'] ?? null);
		if (is_array($declared) === false) {
			return [];
		}

		return array_values(array_filter($declared, static fn ($name): bool => is_string($name) === true && $name !== ''));

	}//end declaredProperties()

	/**
	 * The names of the schema's computed properties.
	 *
	 * A computed value is written by the system, so it is the one class of
	 * change that can never be news to a reader.
	 *
	 * @param Schema|null $schema The object's schema, when it resolved.
	 *
	 * @return array<int, string> The computed property names.
	 */
	private function computedProperties(?Schema $schema): array {
		if ($schema === null) {
			return [];
		}

		$computed = [];
		foreach ($schema->getProperties() as $name => $property) {
			if (self::isComputed(name: $name, property: $property) === true) {
				$computed[] = $name;
			}
		}

		return $computed;

	}//end computedProperties()

	/**
	 * Whether a property declaration is a computed property: a named map with a `computed` map.
	 *
	 * @param mixed $name     The property name.
	 * @param mixed $property The property declaration.
	 *
	 * @return bool
	 */
	private static function isComputed(mixed $name, mixed $property): bool {
		return is_string($name) === true
			&& is_array($property) === true
			&& isset($property['computed']) === true
			&& is_array($property['computed']) === true;
	}//end isComputed()

	/**
	 * The `x-openregister-read-state` block, memoised per schema.
	 *
	 * @param Schema|null $schema The object's schema, when it resolved.
	 *
	 * @return array<string, mixed> The block, or an empty array.
	 */
	private function annotation(?Schema $schema): array {
		if ($schema === null) {
			return [];
		}

		$key = (string)$schema->getId();
		if (array_key_exists($key, $this->annotationMemo) === true) {
			return $this->annotationMemo[$key];
		}

		$block = (($schema->getConfiguration() ?? [])[self::ANNOTATION] ?? null);
		if (is_array($block) === false) {
			$block = [];
		}

		$this->annotationMemo[$key] = $block;

		return $block;

	}//end annotation()

	/**
	 * The object's schema, or null when it cannot be resolved.
	 *
	 * A failure here means the evaluator falls back to the undeclared default,
	 * which is the eager direction. An object whose schema has gone missing is
	 * a bigger problem than an over-eager badge.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Schema|null The schema, or null.
	 */
	private function resolveSchema(ObjectEntity $object): ?Schema {
		$schemaId = $object->getSchema();
		if ($schemaId === null || (string)$schemaId === '') {
			return null;
		}

		try {
			// Plumbing read: serves another operation, not returned to the reader (register-schema-read-rbac).
			return $this->schemaMapper->find((string)$schemaId, _rbac: false);
		} catch (\Throwable $e) {
			$this->logger->debug(
				sprintf('[SubstantiveChangeEvaluator] schema %s did not resolve: %s', (string)$schemaId, $e->getMessage())
			);
			return null;
		}

	}//end resolveSchema()
}//end class
