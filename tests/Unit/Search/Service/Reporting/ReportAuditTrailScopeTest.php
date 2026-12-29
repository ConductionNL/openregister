<?php

/**
 * Tests how a report's audit-trail source turns its register and schema references into the ids the trail stores.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailScope;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ReportAuditTrailScopeTest extends TestCase {

	private SchemaLookupInterface&MockObject $lookup;

	protected function setUp(): void {
		$this->lookup = $this->createMock(SchemaLookupInterface::class);
	}

	/**
	 * An audit-trail source naming the given register and schema.
	 *
	 * @param array<string, string> $scope `register` and `schema` where named.
	 *
	 * @return ReportSectionSource
	 */
	private static function source(array $scope): ReportSectionSource {
		return new ReportSectionSource(template: ['dataSource' => ['type' => 'auditTrail'] + $scope], section: []);
	}

	private static function register(int $id): Register {
		$register = new Register();
		$register->setId($id);

		return $register;
	}

	private static function schema(int $id): Schema {
		$schema = new Schema();
		$schema->setId($id);

		return $schema;
	}

	public function testARegisterAndSchemaAreResolvedAsAPair(): void {
		$this->lookup->expects($this->once())->method('resolvePair')
			->with('cases', 'case')
			->willReturn(['register' => self::register(7), 'schema' => self::schema(12)]);
		$this->lookup->expects($this->never())->method('resolveRegister');
		$this->lookup->expects($this->never())->method('resolveSchema');

		$ids = (new ReportAuditTrailScope($this->lookup))->ids(self::source(['register' => 'cases', 'schema' => 'case']));

		$this->assertSame(['register' => 7, 'schema' => 12], $ids);
	}

	public function testARegisterAloneScopesToThatRegister(): void {
		$this->lookup->expects($this->once())->method('resolveRegister')->with('cases')->willReturn(self::register(3));
		$this->lookup->expects($this->never())->method('resolvePair');

		$ids = (new ReportAuditTrailScope($this->lookup))->ids(self::source(['register' => 'cases']));

		$this->assertSame(['register' => 3], $ids);
	}

	public function testASchemaAloneScopesToThatSchema(): void {
		$this->lookup->expects($this->once())->method('resolveSchema')->with('42')->willReturn(self::schema(42));
		$this->lookup->expects($this->never())->method('resolveRegister');

		$ids = (new ReportAuditTrailScope($this->lookup))->ids(self::source(['schema' => '42']));

		$this->assertSame(['schema' => 42], $ids);
	}

	public function testASourceNamingNeitherReadsTheWholeTrail(): void {
		$this->lookup->expects($this->never())->method($this->anything());

		$ids = (new ReportAuditTrailScope($this->lookup))->ids(self::source([]));

		$this->assertSame([], $ids);
	}

	public function testAnUnknownReferenceIsANotFoundWithTheLookupsMessage(): void {
		$missing = new RegisterNotFoundException('nope');
		$this->lookup->method('resolveRegister')->willThrowException($missing);

		try {
			(new ReportAuditTrailScope($this->lookup))->ids(self::source(['register' => 'nope']));
			$this->fail('An unknown register was resolved.');
		} catch (RuntimeException $exception) {
			$this->assertNotInstanceOf(RegisterNotFoundException::class, $exception);
			$this->assertSame($missing->getMessage(), $exception->getMessage());
			$this->assertSame($missing, $exception->getPrevious());
		}
	}
}
