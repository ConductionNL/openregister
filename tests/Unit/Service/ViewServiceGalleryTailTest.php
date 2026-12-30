<?php

/**
 * Tail tests for the gallery presentation of a saved view.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/saved-search-views/spec.md#requirement-a-saved-view-can-present-records-as-a-gallery
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Search\Db\View;
use OCA\OpenRegister\Search\Db\ViewMapperInterface;
use OCA\OpenRegister\Search\Service\PresentationCheck;
use OCA\OpenRegister\Search\Service\ViewAudience;
use OCA\OpenRegister\Search\Service\ViewDefinition;
use OCA\OpenRegister\Search\Service\ViewEdit;
use OCA\OpenRegister\Search\Service\ViewService;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use OCA\OpenRegister\Service\View\ViewAlertDeclarations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A cover field whose schema property is not an object definition is refused.
 */
#[CoversClass(ViewService::class)]
#[UsesClass(Schema::class)]
#[UsesClass(View::class)]
#[UsesClass(PresentationCheck::class)]
#[UsesClass(ViewAudience::class)]
#[UsesClass(ViewDefinition::class)]
#[UsesClass(ViewEdit::class)]
#[UsesClass(SchemaRefInRegister::class)]
#[UsesClass(ViewAlertDeclarations::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\ViewEditApplier::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\ViewPresentationRules::class)]
final class ViewServiceGalleryTailTest extends TestCase {

	/**
	 * A property declared as a bare string (not a definition array) cannot be a file or image cover.
	 *
	 * @return void
	 */
	public function testScalarPropertyDefinitionIsNotACover(): void {
		$mapper = $this->createMock(ViewMapperInterface::class);
		$mapper->method('insert')->willReturnArgument(0);
		$mapper->method('findAll')->willReturn([]);
		$schema = new Schema();
		$schema->setProperties(['adres' => ['type' => 'string'], 'raw' => 'file']);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);
		$service = new ViewService(viewMapper: $mapper, logger: $this->createMock(LoggerInterface::class), edits: new \OCA\OpenRegister\Search\Service\ViewEditApplier(viewMapper: $mapper, viewAlerts: new ViewAlertDeclarations(), presentationRules: new \OCA\OpenRegister\Search\Service\ViewPresentationRules(schemaMapper: $schemas, objectAccess: new \OCA\OpenRegister\Tests\Unit\Service\Support\HierarchyOnlyAccess())));

		$presentation = ['viewType' => 'gallery', 'gallery' => ['titleField' => 'adres', 'coverField' => 'raw']];
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Presentation gallery.coverField "raw" is not a file or image property of the view\'s schema');
		$service->create(
			new ViewEdit(definition: new ViewDefinition('Panden', '', ['schemas' => ['panden']], $presentation), audience: new ViewAudience('alice', false, false))
		);
	}//end testScalarPropertyDefinitionIsNotACover()

	/**
	 * Build the service over a schema mapper, and create a gallery view over the given query.
	 *
	 * @param SchemaMapperInterface $schemas The schema mapper.
	 * @param array<string, mixed>  $query   The view's query.
	 *
	 * @return void
	 */
	private function createGallery(SchemaMapperInterface $schemas, array $query): void {
		$mapper = $this->createMock(ViewMapperInterface::class);
		$mapper->method('insert')->willReturnArgument(0);
		$mapper->method('findAll')->willReturn([]);
		$service = new ViewService(viewMapper: $mapper, logger: $this->createMock(LoggerInterface::class), edits: new \OCA\OpenRegister\Search\Service\ViewEditApplier(viewMapper: $mapper, viewAlerts: new ViewAlertDeclarations(), presentationRules: new \OCA\OpenRegister\Search\Service\ViewPresentationRules(schemaMapper: $schemas, objectAccess: new \OCA\OpenRegister\Tests\Unit\Service\Support\HierarchyOnlyAccess())));

		$presentation = ['viewType' => 'gallery', 'gallery' => ['titleField' => 'adres']];
		$service->create(
			new ViewEdit(definition: new ViewDefinition('Panden', '', $query, $presentation), audience: new ViewAudience('alice', false, false))
		);
	}//end createGallery()

	/**
	 * A gallery over a view without a schema cannot be validated, and says which field asked.
	 *
	 * @return void
	 */
	public function testAViewWithoutASchemaIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Cannot validate gallery.titleField: the view has no schema configured to validate against');
		$this->createGallery(schemas: $this->createMock(SchemaMapperInterface::class), query: []);
	}//end testAViewWithoutASchemaIsRefused()

	/**
	 * A schema that cannot be resolved is refused with its reference, and keeps the cause.
	 *
	 * @return void
	 */
	public function testAnUnresolvableSchemaIsRefusedWithItsCause(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willThrowException(new \Exception('gone'));

		try {
			$this->createGallery(schemas: $schemas, query: ['schemas' => ['panden']]);
			self::fail('An unresolvable schema must be refused');
		} catch (InvalidArgumentException $refusal) {
			self::assertSame('Cannot validate gallery.titleField: schema "panden" could not be resolved', $refusal->getMessage());
			self::assertSame(0, $refusal->getCode());
			self::assertInstanceOf(\Exception::class, $refusal->getPrevious());
		}
	}//end testAnUnresolvableSchemaIsRefusedWithItsCause()
}//end class
