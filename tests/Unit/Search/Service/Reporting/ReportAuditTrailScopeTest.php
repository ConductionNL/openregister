<?php

/**
 * ReportAuditTrailScope: the register and schema a template names become the ids the audit trail stores.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.

use Exception;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ReportAuditTrailScopeTest extends TestCase {
	/**
	 * A register with an id.
	 *
	 * @param int $id The id.
	 */
	private function register(int $id): Register {
		$register = new Register();
		$register->setId($id);

		return $register;
	}

	/**
	 * A schema with an id.
	 *
	 * @param int $id The id.
	 */
	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);

		return $schema;
	}

	/**
	 * An audit-trail source naming the given register and schema.
	 *
	 * @param string $register The register reference, '' for none.
	 * @param string $schema   The schema reference, '' for none.
	 */
	private function source(string $register, string $schema): ReportSectionSource {
		return new ReportSectionSource(
			template: ['dataSource' => ['type' => 'auditTrail']],
			section: ['register' => $register, 'schema' => $schema]
		);
	}

	public function testARegisterAndSchemaAreResolvedTogetherWithinTheRegister(): void {
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$lookup->expects($this->once())->method('resolvePair')->with('courses', 'lesson')
			->willReturn(['register' => $this->register(4), 'schema' => $this->schema(9)]);
		$lookup->expects($this->never())->method('resolveRegister');
		$lookup->expects($this->never())->method('resolveSchema');

		$ids = (new ReportAuditTrailScope($lookup))->ids($this->source(register: 'courses', schema: 'lesson'));

		$this->assertSame(['register' => 4, 'schema' => 9], $ids);
	}

	public function testOnlyARegisterGivesOnlyTheRegisterId(): void {
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$lookup->expects($this->once())->method('resolveRegister')->with('courses')->willReturn($this->register(4));
		$lookup->expects($this->never())->method('resolvePair');

		$ids = (new ReportAuditTrailScope($lookup))->ids($this->source(register: 'courses', schema: ''));

		$this->assertSame(['register' => 4], $ids);
	}

	public function testOnlyASchemaGivesOnlyTheSchemaId(): void {
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$lookup->expects($this->once())->method('resolveSchema')->with('lesson')->willReturn($this->schema(9));
		$lookup->expects($this->never())->method('resolvePair');

		$ids = (new ReportAuditTrailScope($lookup))->ids($this->source(register: '', schema: 'lesson'));

		$this->assertSame(['schema' => 9], $ids);
	}

	public function testNoRegisterAndNoSchemaCountsEverythingAndAsksNothing(): void {
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$lookup->expects($this->never())->method($this->anything());

		$ids = (new ReportAuditTrailScope($lookup))->ids($this->source(register: '', schema: ''));

		$this->assertSame([], $ids);
	}

	public function testAReferenceThatDoesNotResolveBecomesARuntimeExceptionWithTheSameMessage(): void {
		$missing = new Exception('Register not found: nope');
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$lookup->method('resolveRegister')->willThrowException($missing);

		try {
			(new ReportAuditTrailScope($lookup))->ids($this->source(register: 'nope', schema: ''));
			$this->fail('A register that does not exist must be refused.');
		} catch (RuntimeException $e) {
			$this->assertSame('Register not found: nope', $e->getMessage());
			$this->assertSame($missing, $e->getPrevious());
		}
	}
}
