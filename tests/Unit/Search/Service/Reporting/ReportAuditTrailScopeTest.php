<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ReportAuditTrailScope directly: a register and schema are resolved as a
 * pair, a register or a schema alone on its own, nothing named is no scope,
 * and a lookup failure becomes the RuntimeException the controller answers
 * as not found, with the lookup's message.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Exception;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailScope
 * @uses   \OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource
 * @uses   \OCA\OpenRegister\Db\Register
 * @uses   \OCA\OpenRegister\Db\Schema
 */
final class ReportAuditTrailScopeTest extends TestCase {

	/** @var SchemaLookupInterface&MockObject */
	private SchemaLookupInterface $lookup;

	protected function setUp(): void {
		$this->lookup = $this->createMock(SchemaLookupInterface::class);
	}

	private static function source(array $dataSource): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['type' => 'auditTrail'] + $dataSource], []);
	}

	private function register(int $id): Register {
		$register = new Register();
		$register->setId($id);

		return $register;
	}

	private function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);

		return $schema;
	}

	public function testARegisterAndSchemaAreResolvedAsAPair(): void {
		$this->lookup->expects($this->once())
			->method('resolvePair')
			->with('crm', 'lead')
			->willReturn(['register' => $this->register(4), 'schema' => $this->schema(17)]);
		$this->lookup->expects($this->never())->method('resolveRegister');
		$this->lookup->expects($this->never())->method('resolveSchema');

		$ids = (new ReportAuditTrailScope($this->lookup))->ids(self::source(['register' => 'crm', 'schema' => 'lead']));

		$this->assertSame(['register' => 4, 'schema' => 17], $ids);
	}

	public function testARegisterAloneIsResolvedOnItsOwn(): void {
		$this->lookup->expects($this->once())->method('resolveRegister')->with('crm')->willReturn($this->register(4));
		$this->lookup->expects($this->never())->method('resolvePair');

		$this->assertSame(['register' => 4], (new ReportAuditTrailScope($this->lookup))->ids(self::source(['register' => 'crm'])));
	}

	public function testASchemaAloneIsResolvedOnItsOwn(): void {
		$this->lookup->expects($this->once())->method('resolveSchema')->with('lead')->willReturn($this->schema(17));
		$this->lookup->expects($this->never())->method('resolvePair');

		$this->assertSame(['schema' => 17], (new ReportAuditTrailScope($this->lookup))->ids(self::source(['schema' => 'lead'])));
	}

	public function testNothingNamedIsNoScope(): void {
		$this->lookup->expects($this->never())->method($this->anything());

		$this->assertSame([], (new ReportAuditTrailScope($this->lookup))->ids(self::source([])));
	}

	public function testALookupFailureBecomesANotFoundWithTheLookupMessage(): void {
		$failure = new Exception('Schema "lead" not found in register "crm"');
		$this->lookup->method('resolvePair')->willThrowException($failure);

		try {
			(new ReportAuditTrailScope($this->lookup))->ids(self::source(['register' => 'crm', 'schema' => 'lead']));
			$this->fail('a failed lookup was not refused');
		} catch (RuntimeException $notFound) {
			$this->assertSame('Schema "lead" not found in register "crm"', $notFound->getMessage());
			$this->assertSame($failure, $notFound->getPrevious());
		}
	}
}//end class
