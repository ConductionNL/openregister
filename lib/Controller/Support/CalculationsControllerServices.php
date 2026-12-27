<?php

/**
 * OpenRegister calculations controller services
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

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicTableRowReaderInterface;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Service\Calculation\CalculationTrialServiceInterface;
use OCA\OpenRegister\Service\Calculation\OperatorCatalogueInterface;
use OCA\OpenRegister\Service\Calculation\TrialObject;
use Throwable;

/**
 * The services of the calculations API.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
final class CalculationsControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param OperatorCatalogueInterface       $catalogue     The published operator catalogue.
	 * @param CalculationTrialServiceInterface $trials        Dry-run evaluation of an unsaved declaration.
	 * @param RegisterSchemaCatalogInterface           $schemaCatalog Register and schema lookups, scoped to the caller.
	 * @param MagicTableRowReaderInterface     $objectMapper  Object lookup, scoped to the caller by RBAC and tenancy.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function __construct(
		public readonly OperatorCatalogueInterface $catalogue,
		public readonly CalculationTrialServiceInterface $trials,
		public readonly RegisterSchemaCatalogInterface $schemaCatalog,
		public readonly MagicTableRowReaderInterface $objectMapper,
	) {
	}//end __construct()
	/**
	 * Resolve the stored object a trial names, as the caller is allowed to see it.
	 *
	 * Every lookup runs with RBAC and tenancy on. The object mapper adds the
	 * caller's read-permission and organisation filters to the query itself,
	 * so an object this caller may not read yields no row and a
	 * DoesNotExistException, exactly as an absent object does. Refusing with
	 * the same not-found keeps the trial from becoming an existence oracle.
	 *
	 * @param array{register: string, schema: string, objectId: string} $target The addressed object.
	 *
	 * @return TrialObject The object and its schema.
	 *
	 * @throws Throwable When the register, schema or object is absent or not readable by the caller.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function readableTrialObject(array $target): TrialObject {
		$register = $this->schemaCatalog->registers()->find($target['register'], _rbac: true, _multitenancy: true);
		$schema = $this->schemaCatalog->schemas()->find($target['schema'], _rbac: true, _multitenancy: true);
		$object = $this->objectMapper->findInTable(
			table: new RegisterSchema(register: $register, schema: $schema),
			find: new MagicIdentifierFind(identifier: $target['objectId']),
			_rbac: true,
			_multitenancy: true
		);

		return new TrialObject(object: $object, schema: $schema);
	}//end readableTrialObject()
}//end class
