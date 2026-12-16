<?php

/**
 * RelationScanner over a schema whose properties cannot be read: the scan
 * stops and answers what it found so far instead of failing the save.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObject\RelationScanLevel;
use OCA\OpenRegister\Service\Object\SaveObject\RelationScanner;
use OCA\OpenRegister\Service\Object\SaveObject\RelationScanRun;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealRules;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(RelationScanner::class)]
#[UsesClass(RelationScanRun::class)]
#[UsesClass(RelationScanLevel::class)]
#[UsesClass(ExplicitRevealRules::class)]
final class RelationScannerUnreadableSchemaTest extends TestCase {

	public function testAnUnreadableSchemaEndsTheScanWithTheRelationsSoFar(): void {
		$schema = $this->createMock(Schema::class);
		$schema->method('getSchemaObject')->willReturn((object) ['properties' => []]);
		$schema->method('getSchemaArray')->willReturn(['properties' => []]);
		$schema->method('getProperties')->willThrowException(new RuntimeException('properties column unreadable'));

		$relations = (new RelationScanner($this->createMock(IURLGenerator::class)))->scan(
			data: ['owner' => '5b9a4d5e-1c2f-4a3b-9d8e-7f6a5b4c3d2e'],
			scan: new RelationScanRun(schema: $schema)
		);

		$this->assertSame([], $relations);
	}//end testAnUnreadableSchemaEndsTheScanWithTheRelationsSoFar()
}//end class
