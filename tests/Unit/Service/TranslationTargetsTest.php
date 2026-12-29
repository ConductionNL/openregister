<?php

/**
 * Unit tests for TranslationTargets, the schema and register lookups of the translation projection.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Service\TranslationTargets;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @spec openspec/specs/register-i18n/spec.md
 */
final class TranslationTargetsTest extends TestCase {

	private static function object(?string $register, ?string $schema): ObjectEntity {
		$object = new ObjectEntity();
		$object->setRegister($register);
		$object->setSchema($schema);

		return $object;
	}

	public function testTheObjectsSchemaIsResolved(): void {
		$schema = new Schema();
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$lookup->expects($this->once())->method('resolveSchema')->with('12')->willReturn($schema);

		$this->assertSame($schema, (new TranslationTargets(lookup: $lookup))->schemaOf(object: self::object(register: '1', schema: '12')));
	}

	public function testNoSchemaReferenceOrAFailedLookupAnswersNull(): void {
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$lookup->method('resolveSchema')->willThrowException(new RuntimeException('not found'));
		$targets = new TranslationTargets(lookup: $lookup);

		$this->assertNull($targets->schemaOf(object: self::object(register: '1', schema: null)));
		$this->assertNull($targets->schemaOf(object: self::object(register: '1', schema: '')));
		$this->assertNull($targets->schemaOf(object: self::object(register: '1', schema: '99')));
	}

	public function testTheRegistersDefaultLanguageIsUsed(): void {
		$register = $this->createMock(Register::class);
		$register->method('getDefaultLanguage')->willReturn('en');
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$lookup->expects($this->once())->method('resolveRegister')->with('7')->willReturn($register);

		$this->assertSame('en', (new TranslationTargets(lookup: $lookup))->defaultLanguageOf(object: self::object(register: '7', schema: '12')));
	}

	public function testWithoutARegisterTheFallbackLanguageIsUsed(): void {
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$lookup->method('resolveRegister')->willThrowException(new RuntimeException('not found'));
		$targets = new TranslationTargets(lookup: $lookup);

		$this->assertSame('nl', $targets->defaultLanguageOf(object: self::object(register: null, schema: '12')));
		$this->assertSame('nl', $targets->defaultLanguageOf(object: self::object(register: '404', schema: '12')));
	}
}
