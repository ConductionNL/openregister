<?php

/**
 * Loads and re-saves the object of a fired calculation moment.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation\Moment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation\Moment;

use OCA\OpenRegister\Db\CalculationMoment;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\StringTypedValuesRestorerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\CauseFrame;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Container\ContainerInterface;

/**
 * The write side of moment firing (design D-4): the object is read as the system without an audit row
 * (design D-6) and saved back unchanged under the `scheduled` write cause, through the normal write path.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */
class MomentResave {

	/**
	 * The object service, taken from the container when first needed (it depends on this app's listeners).
	 *
	 * @var ObjectOperationsInterface|null
	 */
	private ?ObjectOperationsInterface $objectService = null;

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface                   $schemas   Loads the object's schema.
	 * @param StringTypedValuesRestorerInterface $types     Hands `type: string` values back in their stored form.
	 * @param ContainerInterface                 $container Gives the object service.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly StringTypedValuesRestorerInterface $types,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * The moment's object, read as the system without an audit row, or null when it no longer exists.
	 *
	 * @param CalculationMoment $moment The moment.
	 *
	 * @return ObjectEntity|null The object.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function load(CalculationMoment $moment): ?ObjectEntity {
		try {
			$object = (new WriteCause())->asLookup(
				fn () => $this->objects()->find(
					id: $moment->getObjectUuid(),
					options: new ObjectFindOptions(register: $moment->getRegisterId(), schema: $moment->getSchemaId(), render: false, audit: false),
					_rbac: false,
					_multitenancy: false
				)
			);
		} catch (DoesNotExistException) {
			return null;
		}

		if ($object instanceof ObjectEntity) {
			return $object;
		}

		return null;
	}//end load()

	/**
	 * Re-save the object unchanged as the system, under the `scheduled` write cause.
	 *
	 * @param CalculationMoment $moment The moment that fired.
	 * @param ObjectEntity      $object The object.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function resave(CalculationMoment $moment, ObjectEntity $object): void {
		$schema = $this->schemas->find(id: $moment->getSchemaId(), _rbac: false, _multitenancy: false);
		$data   = $this->types->restoreStringTypedValues(data: $object->getObject(), properties: $schema->getProperties());

		(new WriteCause())->runAs(
			frame: new CauseFrame(cause: WriteCause::SCHEDULED, run: 'calculation-moment:' . $moment->getSubject()),
			operation: fn () => $this->objects()->saveObject(
				object: $data,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $moment->getRegisterId(), schema: $schema),
					uuid: $moment->getObjectUuid()
				),
				_rbac: false,
				_multitenancy: false
			)
		);
	}//end resave()

	/**
	 * The object service.
	 *
	 * @return ObjectOperationsInterface The object service.
	 */
	private function objects(): ObjectOperationsInterface {
		return $this->objectService ??= $this->container->get(ObjectOperationsInterface::class);
	}//end objects()
}//end class
