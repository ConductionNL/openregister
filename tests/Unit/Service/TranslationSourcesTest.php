<?php

/**
 * TranslationSources: the schema and register resolved quietly, and each
 * property's source language with the register's default and the 'nl' fallback.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/register-i18n/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Service\TranslationSources;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\TranslationSources
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Db\Register
 * @uses \OCA\OpenRegister\Db\RegisterLanguages
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Service\SourceLanguageLookup
 * @uses \OCA\OpenRegister\Service\Object\PropertySourceLanguage
 */
final class TranslationSourcesTest extends TestCase {

	/**
	 * A schema that resolves is returned; a missing reference or a failing lookup gives null.
	 *
	 * @return void
	 */
	public function testTheSchemaIsResolvedQuietly(): void {
		$schema = new Schema();
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$lookup->method('resolveSchema')->willReturnCallback(
			static fn ($ref): Schema => (string)$ref === '7' ? $schema : throw new RuntimeException('no such schema')
		);
		$sources = new TranslationSources(lookup: $lookup);

		$this->assertSame($schema, $sources->schemaOf(object: $this->object(schema: 7)));
		$this->assertNull($sources->schemaOf(object: $this->object(schema: 8)));
		$this->assertNull($sources->schemaOf(object: $this->object(schema: null)));
	}//end testTheSchemaIsResolvedQuietly()

	/**
	 * Each property gets the register's default language, and 'nl' when the register cannot be read.
	 *
	 * @return void
	 */
	public function testSourceLanguagesFallBackToTheRegisterThenNl(): void {
		$register = new Register();
		$register->setLanguages(['fr', 'en']);
		$lookup = $this->createMock(SchemaLookupInterface::class);
		$lookup->method('resolveRegister')->willReturnCallback(
			static fn (string $ref): Register => $ref === '1' ? $register : throw new RuntimeException('no such register')
		);
		$sources = new TranslationSources(lookup: $lookup);
		$target  = ['schema' => new Schema(), 'properties' => ['title', 'body']];

		$this->assertSame(['title' => 'fr', 'body' => 'fr'], $sources->sourceLanguages(object: $this->object(register: '1'), target: $target));
		$this->assertSame(['title' => 'nl', 'body' => 'nl'], $sources->sourceLanguages(object: $this->object(register: '2'), target: $target));
	}//end testSourceLanguagesFallBackToTheRegisterThenNl()

	private function object(int|null $schema = null, ?string $register = null): ObjectEntity {
		$object = new ObjectEntity();
		$object->setSchema($schema === null ? null : (string)$schema);
		$object->setRegister($register);
		$object->setObject([]);
		return $object;
	}//end object()
}//end class
