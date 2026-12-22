<?php

/**
 * OpenRegister ExampleSetRowUpdates
 *
 * Updates the rows an example set changes, inside the row's declared state.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use Closure;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Processes\DeclaredStateWritesInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * ExampleSetRowUpdates
 *
 * Updates the rows an example set changes, inside the row's declared state.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
class ExampleSetRowUpdates {

	/**
	 * Constructor.
	 *
	 * @param Closure             $objectService Answers the ObjectOperationsInterface, or null when it is not there.
	 * @param ExampleSetRowWrites $writes        Saves a row as the system.
	 * @param ContainerInterface  $container     Hands out the declared-state writes.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly Closure $objectService,
		private readonly ExampleSetRowWrites $writes,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Save an existing row with new data; '' when saved, otherwise why not.
	 *
	 * @param ObjectRef            $ref  The register slug, the schema slug and the row's id.
	 * @param array<string, mixed> $data The whole row as it should be stored.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-change-an-object-it-did-not-create-and-undo-exactly-that-req-exs-011
	 */
	public function update(ObjectRef $ref, array $data): string {
		$service = ($this->objectService)();
		if ($service === null) {
			return 'OpenRegister\'s object service is not available';
		}

		unset($data['@self'], $data['id']);
		$options = new ObjectSaveOptions(
			target: new ObjectFindTarget(register: $ref->register, schema: $ref->schema),
			uuid: $ref->id
		);
		return $this->saveInDeclaredState(service: $service, write: new ExampleSetWrite(data: $data, options: $options));
	}//end update()

	/**
	 * Save an existing object as the system while its declared lifecycle state is entered, and answer why not.
	 *
	 * @param ObjectOperationsInterface $service The object service.
	 * @param ExampleSetWrite           $write   The data and the save options, naming the object's uuid.
	 *
	 * @return string Empty when written, otherwise why not.
	 */
	private function saveInDeclaredState(ObjectOperationsInterface $service, ExampleSetWrite $write): string {
		$uuid    = (string) $write->options->uuid;
		$actions = $this->lifecycleActions();
		$actions?->enterDeclaredState(uuid: $uuid);
		try {
			$this->writes->saveAsSystem(service: $service, write: $write);
		} catch (Throwable $e) {
			return $e->getMessage();
		} finally {
			$actions?->leaveDeclaredState(uuid: $uuid);
		}

		return '';
	}//end saveInDeclaredState()

	/**
	 * The lifecycle action context, which tells the lifecycle guard that a write sets declared state; null when absent.
	 *
	 * @return DeclaredStateWritesInterface|null
	 */
	private function lifecycleActions(): ?DeclaredStateWritesInterface {
		try {
			$actions = $this->container->get(DeclaredStateWritesInterface::class);
		} catch (Throwable) {
			return null;
		}

		if ($actions instanceof DeclaredStateWritesInterface) {
			return $actions;
		}

		return null;
	}//end lifecycleActions()

}//end class
