<?php

/**
 * SaveLookups with a register in context that cannot be read: the reference
 * is not scoped to it and resolves as it would without a register.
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

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\SaveObject\SaveLookups;
use OCA\OpenRegister\Formats\UuidFormat;
use OCA\OpenRegister\Service\Object\SaveObject\ReferenceText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(SaveLookups::class)]
#[UsesClass(ReferenceText::class)]
#[UsesClass(UuidFormat::class)]
#[UsesClass(Schema::class)]
final class SaveLookupsUnreadableRegisterTest extends TestCase {

	public function testAnUnreadableRegisterScopesNothing(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$registers->expects($this->once())->method('find')->willThrowException(new RuntimeException('register table locked'));

		$schema = new Schema();
		$schema->setId(12);
		$schema->setSlug('melding');
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAll')->willReturn([]);
		$schemas->method('find')->willReturn($schema);

		$this->assertSame('12', (new SaveLookups($schemas, $registers))->schemaId(reference: 'melding', register: 7));
	}//end testAnUnreadableRegisterScopesNothing()
}//end class
