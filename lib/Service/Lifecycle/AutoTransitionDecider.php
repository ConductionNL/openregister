<?php

/**
 * OpenRegister AutoTransitionDecider
 *
 * Decides one object's automatic move against the object as stored.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Deferral\DeferredEntryObjectResolverInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\OpenRegister\Service\Rules\NamedConditionScope;

/**
 * The deciding half of {@see AutoTransitionRunner}: re-read, then select.
 *
 * The object resolver is taken from the container at the moment of the
 * decision, for the same recursion reason the runner resolves its engine
 * lazily; see {@see AutoTransitionRunner}.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class AutoTransitionDecider {

	/**
	 * Reads the schema's lifecycle annotation.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Logs an object that could not be re-read.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface     $container Resolves the deferred-entry object resolver lazily.
	 * @param SchemaReading          $schemas   Reads the schema's lifecycle annotation; logs an object that could not be re-read.
	 * @param AutoTransitionSelector $selector  Picks the one eligible move, or none.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		SchemaReading $schemas,
		private readonly AutoTransitionSelector $selector,
	) {
		$this->schemaMapper = $schemas->schemaMapper;
		$this->logger = $schemas->logger;
	}//end __construct()

	/**
	 * The move this object is eligible for right now, or null.
	 *
	 * @param array{uuid: string, register: string, schema: string} $entry    The object's identity.
	 * @param array<string, mixed>                                  $previous The object before the triggering write.
	 *
	 * @return AutoTransitionDecision|null The decided move, or null.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function decide(array $entry, array $previous): ?AutoTransitionDecision {
		$found = $this->objectAndDeclaration(entry: $entry);
		if ($found === null) {
			return null;
		}

		[$object, $declaration] = $found;
		$candidate = $this->candidateFor(object: $object, previous: $previous, declaration: $declaration);
		if ($candidate === null) {
			return null;
		}

		$subject = $this->subjectOf(entry: $entry, schemaSlug: $declaration[1]);
		return new AutoTransitionDecision(subject: $subject, candidate: $candidate, version: $object->getVersion(), updated: $object->getUpdated());
	}//end decide()

	/**
	 * The object an entry names and its schema's lifecycle declaration; the declaration
	 * is only read once the object resolves.
	 *
	 * @param array{uuid: string, register: string, schema: string} $entry The object's identity.
	 *
	 * @return array{0: ObjectEntity, 1: array}|null The object and the declaration, or null when either is missing.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function objectAndDeclaration(array $entry): ?array {
		$object = $this->resolveObject(entry: $entry);
		if ($object === null) {
			return null;
		}

		$declaration = $this->annotationFor(schema: $entry['schema']);
		if ($declaration === null) {
			return null;
		}

		return [$object, $declaration];
	}//end objectAndDeclaration()

	/**
	 * The one eligible move for the object as written, or null.
	 *
	 * @param ObjectEntity                                    $object      The object as stored.
	 * @param array<string, mixed>                            $previous    The object as it was before the write.
	 * @param array{0: array<string, mixed>, 1: string} $declaration The schema's annotation and slug.
	 *
	 * @return AutoTransitionCandidate|null The move, or null.
	 */
	private function candidateFor(ObjectEntity $object, array $previous, array $declaration): ?AutoTransitionCandidate {
		$write = new AutoTransitionWrite(objectData: $object->getObject(), previous: $previous, schemaSlug: $declaration[1]);
		return $this->selector->select(annotation: $declaration[0], write: $write);
	}//end candidateFor()

	/**
	 * The object a decision is about, named by its identity and its schema's slug.
	 *
	 * @param array{uuid: string, register: string, schema: string} $entry      The object's identity.
	 * @param string                                                $schemaSlug The schema's slug.
	 *
	 * @return AutoTransitionSubject The subject.
	 */
	private function subjectOf(array $entry, string $schemaSlug): AutoTransitionSubject {
		return new AutoTransitionSubject(uuid: $entry['uuid'], register: $entry['register'], schema: $entry['schema'], schemaSlug: $schemaSlug);
	}//end subjectOf()

	/**
	 * Re-read the object as stored, or null when it is gone or soft-deleted.
	 *
	 * @param array{uuid: string, register: string, schema: string} $entry The object's identity.
	 *
	 * @return ObjectEntity|null The stored object, or null.
	 */
	private function resolveObject(array $entry): ?ObjectEntity {
		try {
			$resolver = $this->container->get(DeferredEntryObjectResolverInterface::class);
			return $resolver->resolve(entry: $entry);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[AutoTransitionRunner] Could not re-read the object to decide an automatic transition.',
				['uuid' => $entry['uuid'], 'schema' => $entry['schema'], 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end resolveObject()

	/**
	 * The schema's lifecycle annotation and the schema's slug.
	 *
	 * @param string $schema The object's schema reference.
	 *
	 * @return array{0: array<string, mixed>, 1: string}|null The annotation and slug, or null when there is none.
	 */
	private function annotationFor(string $schema): ?array {
		try {
			$entity = $this->schemaMapper->find($schema, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}

		$annotation = (($entity->getConfiguration() ?? [])['x-openregister-lifecycle'] ?? null);
		if (is_array($annotation) === false || $annotation === []) {
			return null;
		}

		// The schema's named conditions travel with the annotation, so an
		// `autoWhen` naming one resolves against the library the save checked.
		return [NamedConditionScope::withLibrary(annotation: $annotation, configuration: $entity->getConfiguration()), (string)($entity->getSlug() ?? '')];
	}//end annotationFor()
}//end class
