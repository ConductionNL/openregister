<?php

/**
 * Behaviour test for the related-retention service bundles.
 *
 * The recalculation job reads each collaborator from these bundles by name, so
 * each one must hand back exactly the collaborator it was given under that name.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\BackgroundJob\Support
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob\Support;

use OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionLookup;
use OCA\OpenRegister\BackgroundJob\Support\RelatedRetentionRules;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RetentionRecordRowsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Archival\ArchiveReferenceReaderInterface;
use OCA\OpenRegister\Service\Archival\DependantRetentionIndexInterface;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use PHPUnit\Framework\TestCase;

class RelatedRetentionBundlesBehaviourTest extends TestCase {

	public function testTheLookupHandsBackEachMapperUnderItsName(): void {
		$objects = $this->createMock(MagicMapperInterface::class);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$registers = $this->createMock(RegisterMapperInterface::class);
		$lookup = new RelatedRetentionLookup(new SchemaCatalog($registers, $schemas, $objects));

		$this->assertSame([$objects, $schemas, $registers], [$lookup->objectMapper, $lookup->schemaMapper, $lookup->registerMapper]);
	}

	public function testTheLookupReachesTheRowsThroughTheKernelPorts(): void {
		$constructor = (new \ReflectionClass(RelatedRetentionLookup::class))->getConstructor();
		$property = new \ReflectionProperty(RelatedRetentionLookup::class, 'objectMapper');

		$this->assertSame(RegisterSchemaCatalogInterface::class, (string)$constructor->getParameters()[0]->getType());
		$this->assertSame(RetentionRecordRowsInterface::class, (string)$property->getType());
		$this->assertTrue(is_subclass_of(MagicMapperInterface::class, RetentionRecordRowsInterface::class));
	}

	public function testTheRulesHandBackEachServiceUnderItsName(): void {
		$index = $this->createMock(DependantRetentionIndexInterface::class);
		$calculator = $this->createMock(ArchiveReferenceReaderInterface::class);
		$retention = $this->createMock(RetentionServiceInterface::class);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$rules = new RelatedRetentionRules($index, $calculator, $retention, $objects);

		$this->assertSame(
			[$index, $calculator, $retention, $objects],
			[$rules->index, $rules->calculator, $rules->retention, $rules->objects]
		);
	}
}
