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
#[UsesClass(\OCA\OpenRegister\Search\Service\ViewPresentationRules::class)]
#[UsesClass(Schema::class)]
#[UsesClass(View::class)]
#[UsesClass(PresentationCheck::class)]
#[UsesClass(ViewAudience::class)]
#[UsesClass(ViewDefinition::class)]
#[UsesClass(ViewEdit::class)]
#[UsesClass(SchemaRefInRegister::class)]
#[UsesClass(ViewAlertDeclarations::class)]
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
		$service = new ViewService($mapper, $this->createMock(LoggerInterface::class), presentations: new \OCA\OpenRegister\Search\Service\ViewPresentationRules(new \OCA\OpenRegister\Service\Schemas\SchemaRefInRegister($schemas), new \OCA\OpenRegister\Tests\Unit\Service\Support\HierarchyOnlyAccess()), viewAlerts: new ViewAlertDeclarations());

		$presentation = ['viewType' => 'gallery', 'gallery' => ['titleField' => 'adres', 'coverField' => 'raw']];
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Presentation gallery.coverField "raw" is not a file or image property of the view\'s schema');
		$service->create(
			new ViewEdit(definition: new ViewDefinition('Panden', '', ['schemas' => ['panden']], $presentation), audience: new ViewAudience('alice', false, false))
		);
	}//end testScalarPropertyDefinitionIsNotACover()
}//end class
