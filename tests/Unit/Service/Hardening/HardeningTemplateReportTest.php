<?php

/**
 * HardeningTemplateReport loads the seeded template by its slug and answers from it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Hardening
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/hardening-report-engine-template/specs/instance-hardening/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Hardening;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Service\Hardening\HardeningReportAnswer;
use OCA\OpenRegister\Service\Hardening\HardeningTemplateReport;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(HardeningTemplateReport::class)]
#[UsesClass(\OCA\OpenRegister\Db\FieldTypesFile::class)]
#[UsesClass(\OCA\OpenRegister\Db\LockTerms::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterFieldTypes::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\SchemaFieldTypes::class)]
#[UsesClass(\OCA\OpenRegister\Db\SoftDeletion::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class HardeningTemplateReportTest extends TestCase {

	private Register $register;

	private Schema $schema;

	/**
	 * A catalogue whose report-templates register and schema are the two doubles above.
	 *
	 * @param MagicMapperInterface|null $tables The object tables the template is found in.
	 *
	 * @return RegisterSchemaCatalogInterface
	 */
	private function catalog(?MagicMapperInterface $tables = null): RegisterSchemaCatalogInterface {
		$this->register = new Register();
		$this->schema   = new Schema();

		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->with('report-templates')->willReturn($this->register);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->with('report-templates')->willReturn($this->schema);

		$catalog = $this->createMock(RegisterSchemaCatalogInterface::class);
		$catalog->method('registers')->willReturn($registers);
		$catalog->method('schemas')->willReturn($schemas);
		$catalog->method('tables')->willReturn($tables ?? $this->createMock(MagicMapperInterface::class));

		return $catalog;
	}

	public function testTheTemplateIsLookedUpOnlyInTheReportTemplatesRegisterAndSchema(): void {
		$template = ['slug' => 'hardening-report', 'sections' => [['key' => 'controls']]];
		$entity   = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willReturn($template);

		$objects = $this->createMock(MagicMapperInterface::class);
		$catalog = $this->catalog(tables: $objects);
		$objects->expects($this->once())->method('find')
			->with('hardening-report', $this->identicalTo($this->register), $this->identicalTo($this->schema))
			->willReturn($entity);

		$answer = $this->createMock(HardeningReportAnswer::class);
		$answer->expects($this->once())->method('answer')->with($template)->willReturn(['meetsAllFloors' => false, 'failing' => ['csp']]);

		$report = (new HardeningTemplateReport(answer: $answer, catalog: $catalog))->report();

		$this->assertSame(['meetsAllFloors' => false, 'failing' => ['csp']], $report);
	}

	public function testAMissingTemplateIsNotAnsweredAndThrows(): void {
		$objects = $this->createMock(MagicMapperInterface::class);
		$objects->method('find')->willThrowException(new DoesNotExistException('no template'));

		$answer = $this->createMock(HardeningReportAnswer::class);
		$answer->expects($this->never())->method('answer');

		$this->expectException(DoesNotExistException::class);
		(new HardeningTemplateReport(answer: $answer, catalog: $this->catalog(tables: $objects)))->report();
	}
}
