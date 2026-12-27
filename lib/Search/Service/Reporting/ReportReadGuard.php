<?php

/**
 * OpenRegister ReportReadGuard.
 *
 * Refuses a report read of a schema, or of a property, the caller may not read.
 * Split from ReportRowReader, which reads the rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * Checks the schema-level read and each property read of one report figure.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
class ReportReadGuard {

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
	 * @throws NotAuthorizedException
	 */
	public function assertReadable(Schema $schema, array $fields): void {
		$this->assertSchemaReadable(schema: $schema);

		foreach ($fields as $field) {
			$this->assertFieldReadable(schema: $schema, field: $field);
		}
	}//end assertReadable()

	/**
	 * Refuse a schema the caller may not read.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller may not read the schema.
	 */
	private function assertSchemaReadable(Schema $schema): void {
		try {
			$this->permissions->checkPermission($schema, 'read');
		} catch (NotAuthorizedException $e) {
			throw $e;
		} catch (Throwable $e) {
			throw new NotAuthorizedException(message: $e->getMessage());
		}
	}//end assertSchemaReadable()

	/**
	 * Refuse a property the caller may not read.
	 *
	 * @param Schema $schema The schema.
	 * @param string $field  The property or metadata column the figure reads.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller may not read the property.
	 */
	private function assertFieldReadable(Schema $schema, string $field): void {
		if (ReportRowFields::metadataColumn(name: $field) === null && $this->propertyRbac->couldReadProperty($schema, $field) === false) {
			throw new NotAuthorizedException(
				message: sprintf('This figure reads %s, which you may not read, so it cannot be computed for you.', $field)
			);
		}
	}//end assertFieldReadable()
}//end class
