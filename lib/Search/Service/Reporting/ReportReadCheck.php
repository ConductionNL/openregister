<?php

/**
 * Whether the caller may read what a report figure reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\PropertyReadRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaPermissionCheckInterface;
use Throwable;

/**
 * Refuses a schema, or a property of it, the caller may not read. Metadata
 * columns are not properties and are not checked.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
class ReportReadCheck {

	/**
	 * Constructor.
	 *
	 * @param SchemaPermissionCheckInterface $permissions  The schema-level read check.
	 * @param PropertyReadRulesInterface     $propertyRbac Whether the caller may read a property.
	 */
	public function __construct(
		private readonly SchemaPermissionCheckInterface $permissions,
		private readonly PropertyReadRulesInterface $propertyRbac,
	) {
	}//end __construct()

	/**
	 * Refuse a schema or property the caller may not read.
	 *
	 * @param Schema       $schema The schema.
	 * @param list<string> $fields The fields.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller may not read the schema or one of the properties.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function assertReadable(Schema $schema, array $fields): void {
		try {
			$this->permissions->checkPermission($schema, 'read');
		} catch (NotAuthorizedException $e) {
			throw $e;
		} catch (Throwable $e) {
			throw new NotAuthorizedException(message: $e->getMessage());
		}

		foreach ($fields as $field) {
			if (ReportRowFields::metadataColumn(name: $field) === null && $this->propertyRbac->couldReadProperty($schema, $field) === false) {
				throw new NotAuthorizedException(
					message: sprintf('This figure reads %s, which you may not read, so it cannot be computed for you.', $field)
				);
			}
		}
	}//end assertReadable()
}//end class
