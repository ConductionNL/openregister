<?php

/**
 * Unit test for the required properties an update tries to clear.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\Object\SaveObject\PropertyDefaults;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PropertyDefaults::class)]
final class PropertyDefaultsClearedRequiredTest extends TestCase {

	private function defaults(array $required): array {
		$properties = [
			'status' => ['type' => 'string', 'default' => 'pending'],
			'note'   => ['type' => 'string', 'default' => 'none'],
			'title'  => ['type' => 'string'],
		];
		$schema     = $this->createMock(Schema::class);
		$schema->method('getSchemaArray')->willReturn(['type' => 'object', 'properties' => $properties]);
		$schema->method('getRequired')->willReturn($required);

		return [new PropertyDefaults($this->createMock(MetadataHydrationHandler::class), $this->createMock(IURLGenerator::class)), $schema];
	}

	public function testARequiredPropertyWithADefaultSentAsAnEmptyStringIsNamed(): void {
		[$defaults, $schema] = $this->defaults(required: ['status']);

		$this->assertSame(['status'], $defaults->clearedRequired($schema, ['status' => '']));
	}

	public function testARequiredPropertyWithADefaultSentAsNullIsNamed(): void {
		[$defaults, $schema] = $this->defaults(required: ['status']);

		$this->assertSame(['status'], $defaults->clearedRequired($schema, ['status' => null, 'note' => '']));
	}

	public function testAPropertyThatIsRequiredByItsOwnFlagIsNamed(): void {
		$schema = $this->createMock(Schema::class);
		$schema->method('getSchemaArray')->willReturn(
			['type' => 'object', 'properties' => ['status' => ['type' => 'string', 'default' => 'pending', 'required' => true]]]
		);
		$schema->method('getRequired')->willReturn([]);
		$defaults = new PropertyDefaults($this->createMock(MetadataHydrationHandler::class), $this->createMock(IURLGenerator::class));

		$this->assertSame(['status'], $defaults->clearedRequired($schema, ['status' => '']));
	}

	public function testAPropertyLeftOutIsNotNamed(): void {
		[$defaults, $schema] = $this->defaults(required: ['status']);

		$this->assertSame([], $defaults->clearedRequired($schema, ['title' => 'x']));
	}

	public function testAPropertyThatIsNotRequiredOrHasNoDefaultIsNotNamed(): void {
		[$defaults, $schema] = $this->defaults(required: ['title']);

		$this->assertSame([], $defaults->clearedRequired($schema, ['status' => '', 'title' => '']));
	}

	public function testAValueThatIsSetIsNotNamed(): void {
		[$defaults, $schema] = $this->defaults(required: ['status']);

		$this->assertSame([], $defaults->clearedRequired($schema, ['status' => 'done']));
	}
}//end class
