<?php

/**
 * Tail tests for BulkTranslationService: an object that names no schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/register-i18n/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\TranslationMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Service\BulkTranslationService;
use OCA\OpenRegister\Service\ObjectTranslationRequest;
use OCA\OpenRegister\Service\Translation\TranslationProviderInterface;
use OCA\OpenRegister\Service\TranslationStores;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Without a schema reference the object is not looked up and nothing is translated.
 */
#[CoversClass(BulkTranslationService::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(ObjectTranslationRequest::class)]
#[UsesClass(TranslationStores::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\PropertyTranslator::class)]
final class BulkTranslationServiceTailTest extends TestCase {

	/**
	 * An object with no schema is skipped as not resolvable, and the mapper is never asked.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutASchemaIsNotResolvable(): void {
		$schemaMapper = $this->createMock(SchemaMapper::class);
		$asked = 0;
		$schemaMapper->method('find')->willReturnCallback(
			static function () use (&$asked): never {
				$asked++;
				throw new \RuntimeException('not looked up');
			}
		);
		$provider = $this->createMock(TranslationProviderInterface::class);
		$provider->expects($this->never())->method('translate');
		$object = new ObjectEntity();
		$object->setUuid('obj-1');

		$service = new BulkTranslationService(
			$provider,
			new TranslationStores($this->createMock(TranslationMapper::class), $this->createMock(ObjectReaderInterface::class)),
			$schemaMapper,
			$this->createMock(LoggerInterface::class)
		);

		$this->assertSame(
			['translated' => [], 'skipped' => ['_global' => 'schema-not-resolvable']],
			$service->translate(new ObjectTranslationRequest($object, 'nl', 'en'), null)
		);
		$this->assertSame(0, $asked);
	}//end testAnObjectWithoutASchemaIsNotResolvable()
}//end class
