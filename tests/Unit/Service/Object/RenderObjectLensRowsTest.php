<?php

/**
 * Lenses on the list fast path.
 *
 * A plain list read of a magic-mapped schema bypasses renderEntity, where a
 * schema's declared lenses are resolved, so a lens column (dossiq's caseObject
 * `objectTitle` / `objectStatus`) came back absent from the list while the same
 * object read on its own carried it. These tests pin the row helper the fast
 * paths call.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-lenses/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Hinge\LensResolver;
use OCA\OpenRegister\Service\Object\RenderObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\RenderObject::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RecordAnnotations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RecurrenceOccurrences::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\VirtualCalculations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseBatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExtendTargetReads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationCache::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationPreload::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRelationRender::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseRenderSupport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseSchemaLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseObjectHooks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\InverseTarget::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\PresentationAnnotations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderDerivations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderEnrichers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderFileSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderMappers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderReadExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderTranslations::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Schema\SchemaHydrateInput::class)]
class RenderObjectLensRowsTest extends TestCase {

	/**
	 * A schema, with or without the caseObject lenses.
	 *
	 * @param bool $withLenses Whether it declares lenses.
	 *
	 * @return Schema
	 */
	private function schema(bool $withLenses): Schema {
		$schema = new Schema();
		$schema->setSlug('caseObject');
		$configuration = [];
		if ($withLenses === true) {
			$configuration['x-openregister-lenses'] = [
				'objectTitle' => ['through' => 'objectUrl', 'property' => 'name'],
			];
		}

		$schema->setConfiguration($configuration);

		return $schema;
	}//end schema()

	/**
	 * The renderer over a schema mapper answering `$schema` and the given lens resolver.
	 *
	 * @param Schema $schema The schema every row names.
	 * @param LensResolver&MockObject $lenses The lens resolver.
	 *
	 * @return RenderObject
	 */
	private function renderer(Schema $schema, LensResolver&MockObject $lenses): RenderObject {
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturn($schema);

		return new RenderObject(
			stores: new \OCA\OpenRegister\Service\Object\RenderStores(
				mappers: new \OCA\OpenRegister\Service\Object\RenderMappers(
					catalog: new \OCA\OpenRegister\Db\SchemaCatalog(registers: $this->createMock(\OCA\OpenRegister\Db\RegisterMapper::class), schemas: $schemaMapper, tables: $this->createMock(\OCA\OpenRegister\Db\MagicMapper::class)),
					objectCacheService: $this->createMock(\OCA\OpenRegister\Service\Object\CacheHandler::class)
				),
				files: new \OCA\OpenRegister\Service\Object\RenderFileSources(
					fileMapper: $this->createMock(\OCA\OpenRegister\Files\Db\FileMapper::class),
					fileService: $this->createMock(\OCA\OpenRegister\Service\FileService::class),
					systemTagManager: $this->createMock(\OCP\SystemTag\ISystemTagManager::class),
					systemTagMapper: $this->createMock(\OCP\SystemTag\ISystemTagObjectMapper::class)
				)
			),
			enrichers: new \OCA\OpenRegister\Service\Object\RenderEnrichers(
				translations: new \OCA\OpenRegister\Service\Object\RenderTranslations(
					translationHandler: $this->createMock(\OCA\OpenRegister\Service\Object\TranslationHandler::class),
					translationStatus: $this->createMock(\OCA\OpenRegister\Service\TranslationStatusService::class),
					translationMapper: $this->createMock(\OCA\OpenRegister\Db\TranslationMapper::class),
					languageService: $this->createMock(\OCA\OpenRegister\Service\LanguageService::class)
				),
				derivations: new \OCA\OpenRegister\Service\Object\RenderDerivations(
					computedFieldHandler: $this->createMock(\OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler::class),
					calculationEvaluator: $this->createMock(\OCA\OpenRegister\Service\Calculation\CalculationEvaluator::class),
					linkedEntityEnricher: $this->createMock(\OCA\OpenRegister\Service\Object\LinkedEntityEnricher::class),
					urnService: $this->createMock(\OCA\OpenRegister\Service\UrnService::class)
				)
			),
			runtime: new \OCA\OpenRegister\Service\Object\RenderRuntime(
				logger: $this->createMock(\Psr\Log\LoggerInterface::class),
				extensions: new \OCA\OpenRegister\Service\Object\RenderReadExtensions(lensResolver: $lenses)
			),
			propertyRbacHandler: $this->createMock(\OCA\OpenRegister\Service\PropertyRbacHandler::class)
		);
	}//end renderer()

	/**
	 * A row of a list.
	 *
	 * @return ObjectEntity
	 */
	private function row(): ObjectEntity {
		$row = new ObjectEntity();
		$row->setSchema('186');
		$row->setObject(['objectUrl' => 'http://x/api/objects/public-space/street-light/57507f0e', 'objectType' => 'Lichtmast']);

		return $row;
	}//end row()

	/**
	 * A list row of a schema with lenses carries them, resolved under the call's rbac.
	 *
	 * @return void
	 */
	public function testARowOfASchemaWithLensesCarriesThem(): void {
		$lenses = $this->createMock(LensResolver::class);
		$lenses->expects($this->once())->method('apply')
			->with($this->isInstanceOf(Schema::class), $this->arrayHasKey('objectUrl'), true)
			->willReturnCallback(static fn (?Schema $schema, array $data, bool $_rbac): array => $data + ['objectTitle' => 'Lichtmast 14']);
		$rows = [$this->row()];

		$this->renderer(schema: $this->schema(withLenses: true), lenses: $lenses)->applyLensesToRows(rows: $rows, _rbac: true);

		$this->assertSame('Lichtmast 14', $rows[0]->getObject()['objectTitle']);
	}//end testARowOfASchemaWithLensesCarriesThem()

	/**
	 * A schema without lenses costs no lens lookup.
	 *
	 * @return void
	 */
	public function testARowOfASchemaWithoutLensesIsLeftAlone(): void {
		$lenses = $this->createMock(LensResolver::class);
		$lenses->expects($this->never())->method('apply');
		$rows = [$this->row()];

		$this->renderer(schema: $this->schema(withLenses: false), lenses: $lenses)->applyLensesToRows(rows: $rows, _rbac: false);

		$this->assertArrayNotHasKey('objectTitle', $rows[0]->getObject());
	}//end testARowOfASchemaWithoutLensesIsLeftAlone()
}//end class
