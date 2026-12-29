<?php

/**
 * The JSON Schema document role SchemaInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\SchemaDocumentInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use stdClass;

/**
 * The split keeps the whole SchemaInterface: the document role is extended, implemented by Schema, and no method is lost.
 */
final class SchemaDocumentRoleTest extends TestCase {

	public function testSchemaInterfaceExtendsTheRoleAndSchemaImplementsIt(): void {
		$this->assertContains(SchemaDocumentInterface::class, class_implements(SchemaInterface::class));
		$this->assertContains(SchemaDocumentInterface::class, class_implements(Schema::class));
	}

	public function testTheRoleDeclaresOnlyTheTwoDocumentMethods(): void {
		$names = array_map(
			static fn (ReflectionMethod $method): string => $method->getName(),
			(new ReflectionClass(SchemaDocumentInterface::class))->getMethods()
		);
		sort($names);

		$this->assertSame(['getSchemaArray', 'getSchemaObject'], $names);
	}

	public function testSchemaInterfaceStillOffersBothDocumentMethodsAndDeclaresEightItself(): void {
		$port  = new ReflectionClass(SchemaInterface::class);
		$own   = array_filter(
			$port->getMethods(),
			static fn (ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === SchemaInterface::class
		);
		$names = array_map(static fn (ReflectionMethod $method): string => $method->getName(), $port->getMethods());

		$this->assertCount(8, $own);
		$this->assertContains('getSchemaObject', $names);
		$this->assertContains('getSchemaArray', $names);
	}

	public function testASchemaTypedAgainstTheRoleRendersItsDocument(): void {
		$schema = new Schema();
		$schema->setTitle('Person');
		$schema->setProperties(['name' => ['type' => 'string']]);

		$document = $this->render(schema: $schema, urlGenerator: $this->createMock(IURLGenerator::class));

		$this->assertInstanceOf(stdClass::class, $document);
		$this->assertSame('Person', $document->title);
		$this->assertObjectHasProperty('name', $document->properties);
	}

	/**
	 * Render through the role only, as a caller that depends on it would.
	 *
	 * @param SchemaDocumentInterface $schema       The schema.
	 * @param IURLGenerator           $urlGenerator The URL generator.
	 *
	 * @return stdClass The document.
	 */
	private function render(SchemaDocumentInterface $schema, IURLGenerator $urlGenerator): stdClass {
		return $schema->getSchemaObject($urlGenerator);
	}
}
