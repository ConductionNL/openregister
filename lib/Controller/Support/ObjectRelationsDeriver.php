<?php

/**
 * OpenRegister object relations deriver
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Relation\ObjectRelationServiceInterface;
use OCA\OpenRegister\Service\Relation\ParentInheritance;

/**
 * Creates an object out of another one and records where it came from: the
 * body of the derive route, after the route has read the source under the
 * caller's RBAC.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
final class ObjectRelationsDeriver {
	/**
	 * The relation rows and the declared inheritance.
	 *
	 * @var ObjectRelationServiceInterface
	 */
	private readonly ObjectRelationServiceInterface $relations;

	/**
	 * Saves the derived object.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * Constructor.
	 *
	 * @param ObjectRelationsGraph   $graph  The relation services; the relation rows and the write path are used here.
	 * @param ObjectRelationsRequest $params The parameters the derive route takes.
	 */
	public function __construct(
		ObjectRelationsGraph $graph,
		private readonly ObjectRelationsRequest $params,
	) {
		$this->relations     = $graph->relations;
		$this->objectService = $graph->objectService;
	}//end __construct()

	/**
	 * Create the derived object; the caller records where it came from.
	 *
	 * @param ObjectDerivation     $derivation The object it comes out of, already read under the caller's RBAC, and where the new one goes.
	 * @param array<string, mixed> $data       The body the new object starts from.
	 *
	 * @return array{created: ObjectEntity, inherited: array, link: array}|string The created object, what it inherited and
	 *   the link to record, or why the save refused it.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	public function derive(ObjectDerivation $derivation, array $data): array|string {
		$source      = $derivation->source;
		$inheritance = $this->inheritance(source: $source, data: $data);
		$created     = $this->saveDerived(data: $inheritance['applied']['data'], derivation: $derivation);
		if (is_string($created) === true) {
			return $created;
		}

		return ['created' => $created, 'inherited' => $inheritance['applied']['inherited'], 'link' => $inheritance['link']];
	}//end derive()

	/**
	 * The source's declared link and the data with what it passes down applied.
	 *
	 * @param ObjectEntity         $source The object the new one comes out of.
	 * @param array<string, mixed> $data   The body the new object starts from.
	 *
	 * @return array{link: array, applied: array}
	 */
	private function inheritance(ObjectEntity $source, array $data): array {
		$link    = $this->declaredLink(source: $source);
		$applied = $this->relations->inherit(
			inheritance: new ParentInheritance(parent: $source, childData: $data, inherits: $link['inherits'])
		);

		return ['link' => $link, 'applied' => $applied];
	}//end inheritance()

	/**
	 * The link a derive asks for: its entry, its type and what the type inherits.
	 *
	 * The inheritance a relation type declares is read off the SOURCE object's
	 * schema, because that is where the property naming the link lives. The
	 * declared type applies only when the request names none.
	 *
	 * @param ObjectEntity $source The object the derive starts from.
	 *
	 * @return array{entry: ?string, type: ?string, inherits: array} The link.
	 */
	private function declaredLink(ObjectEntity $source): array {
		$link = ['entry' => $this->params->stringParam(name: 'entry'), 'type' => $this->params->stringParam(name: 'type'), 'inherits' => []];
		$descriptor = $this->declaration(source: $source);
		if ($descriptor === null) {
			return $link;
		}

		$link['inherits'] = ($descriptor['inherits'] ?? []);
		if ($link['type'] === null) {
			$link['type'] = ($descriptor['type'] ?? null);
		}

		return $link;
	}//end declaredLink()

	/**
	 * The declaration of the property the request names on the source's schema, or null.
	 *
	 * @param ObjectEntity $source The object the derive starts from.
	 *
	 * @return array<string, mixed>|null The descriptor, or null when no property is named or none is declared.
	 */
	private function declaration(ObjectEntity $source): ?array {
		$property = $this->params->stringParam(name: 'property');
		if ($property === null) {
			return null;
		}

		return $this->relations->declarationFor(
			schemaId: $this->params->idOf(reference: $source->getSchema()),
			property: $property,
			language: $this->params->language()
		);
	}//end declaration()

	/**
	 * Save the derived object.
	 *
	 * @param array<string, mixed> $data       The object's data, with what it inherited.
	 * @param ObjectDerivation     $derivation The register and schema the new object goes into.
	 *
	 * @return ObjectEntity|string The created object, or the message when the save refuses it.
	 */
	private function saveDerived(array $data, ObjectDerivation $derivation): ObjectEntity|string {
		try {
			return $this->objectService->saveObject(
				object: $data,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $derivation->register, schema: $derivation->schema)
				)
			);
		} catch (\Exception $e) {
			return $e->getMessage();
		}
	}//end saveDerived()
}//end class
