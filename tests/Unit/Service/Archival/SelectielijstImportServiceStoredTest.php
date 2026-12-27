<?php

/**
 * SelectielijstImportService: a selectielijst table that cannot be read gives no stored rows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchivalSettingsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Service\Archival\SelectielijstImportService;
use OCA\OpenRegister\Service\Archival\SelectielijstStorage;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Archival\SelectielijstImportService
 * @uses   \OCA\OpenRegister\Service\Archival\SelectielijstStorage
 * @uses   \OCA\OpenRegister\Db\Register
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Db\RegisterSchema
 * @uses   \OCA\OpenRegister\Db\MagicMapper\MagicListRequest
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ListQuery
 * @uses   \OCA\OpenRegister\Db\MagicMapper\QueryLimit
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class SelectielijstImportServiceStoredTest extends TestCase {

	/**
	 * A table read that throws is logged and reads as no rows.
	 *
	 * @return void
	 */
	public function testAnUnreadableTableHasNoRows(): void {
		$settings = $this->createMock(ArchivalSettingsInterface::class);
		$settings->method('getArchivalSettingsOnly')->willReturn(['selectielijstRegister' => 3, 'selectielijstSchema' => 9]);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->method('find')->with(3)->willReturn(new Register());
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->with(9)->willReturn(new Schema());
		$tables = $this->createMock(MagicMapperInterface::class);
		$tables->expects($this->once())->method('findAllListed')->willThrowException(new RuntimeException('table missing'));
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('registers')->willReturn($registers);
		$catalog->method('schemas')->willReturn($schemas);
		$catalog->method('tables')->willReturn($tables);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('[SelectielijstImportService] Could not read the selectielijst: table missing');

		$service = new SelectielijstImportService(new SelectielijstStorage($settings, $catalog, $this->createMock(ObjectWriterInterface::class)), $logger);

		$this->assertSame([], (new ReflectionMethod(SelectielijstImportService::class, 'storedObjects'))->invoke($service));
	}//end testAnUnreadableTableHasNoRows()
}//end class
