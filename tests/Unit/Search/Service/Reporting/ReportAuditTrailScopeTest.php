<?php

/**
 * Tests for ReportAuditTrailScope: a template's register and schema as the ids the audit trail stores.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ReportAuditTrailScope::class)]
#[UsesClass(ReportSectionSource::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
class ReportAuditTrailScopeTest extends TestCase {

	/**
	 * An audit-trail source naming the given register and schema.
	 *
	 * @param array<string, string> $names `register` and/or `schema`.
	 *
	 * @return ReportSectionSource
	 */
	private function source(array $names): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['type' => 'auditTrail'] + $names], []);
	}//end source()

	/**
	 * A register or schema with an id.
	 *
	 * @param class-string<Register|Schema> $class The entity class.
	 * @param int                           $id    Its id.
	 *
	 * @return Register|Schema
	 */
	private function entity(string $class, int $id): Register|Schema {
		$entity = new $class();
		$entity->setId($id);

		return $entity;
	}//end entity()

	public function testARegisterAndSchemaResolveAsAPair(): void {
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$lookup->expects($this->once())->method('resolvePair')->with('cases', 'case')
			->willReturn(['register' => $this->entity(Register::class, 4), 'schema' => $this->entity(Schema::class, 9)]);
		$lookup->expects($this->never())->method('resolveSchema');

		$ids = (new ReportAuditTrailScope($lookup))->ids($this->source(['register' => 'cases', 'schema' => 'case']));

		$this->assertSame(['register' => 4, 'schema' => 9], $ids);
	}//end testARegisterAndSchemaResolveAsAPair()

	public function testARegisterOrASchemaAloneResolvesAlone(): void {
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$lookup->method('resolveRegister')->with('cases')->willReturn($this->entity(Register::class, 4));
		$lookup->method('resolveSchema')->with('case')->willReturn($this->entity(Schema::class, 9));
		$scope = new ReportAuditTrailScope($lookup);

		$this->assertSame(['register' => 4], $scope->ids($this->source(['register' => 'cases'])));
		$this->assertSame(['schema' => 9], $scope->ids($this->source(['schema' => 'case'])));
	}//end testARegisterOrASchemaAloneResolvesAlone()

	public function testNoRegisterOrSchemaMeansTheWholeTrail(): void {
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$lookup->expects($this->never())->method($this->anything());

		$this->assertSame([], (new ReportAuditTrailScope($lookup))->ids($this->source([])));
	}//end testNoRegisterOrSchemaMeansTheWholeTrail()

	public function testAnUnknownRegisterIsReportedAsNotFound(): void {
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$missing = new DoesNotExistException('Register cases not found');
		$lookup->method('resolveRegister')->willThrowException($missing);

		try {
			(new ReportAuditTrailScope($lookup))->ids($this->source(['register' => 'cases']));
			$this->fail('A register that does not exist must be refused.');
		} catch (RuntimeException $e) {
			$this->assertSame('Register cases not found', $e->getMessage());
			$this->assertSame($missing, $e->getPrevious());
		}
	}//end testAnUnknownRegisterIsReportedAsNotFound()
}//end class
