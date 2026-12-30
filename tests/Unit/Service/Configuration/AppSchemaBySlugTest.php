<?php

/**
 * Unit tests for AppSchemaBySlug: the importing app's own schema by slug, and the cross-app warning.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Configuration\AppSchemaBySlug;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Locks which schema AppSchemaBySlug reuses and when it warns about another app's slug.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
#[CoversClass(AppSchemaBySlug::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class AppSchemaBySlugTest extends TestCase
{

	/** @var SchemaMapperInterface&MockObject The schema mapper double. */
	private SchemaMapperInterface&MockObject $schemas;

	/** @var LoggerInterface&MockObject The logger double. */
	private LoggerInterface&MockObject $logger;

	/** @var AppSchemaBySlug The class under test. */
	private AppSchemaBySlug $lookup;

	protected function setUp(): void {
		parent::setUp();
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->lookup = new AppSchemaBySlug(schemaMapper: $this->schemas, logger: $this->logger);
	}//end setUp()

	private static function schema(string $app): Schema {
		$schema = new Schema();
		$schema->setSlug('page');
		$schema->setApplication($app);
		return $schema;
	}//end schema()

	public function testTheAppsOwnSchemaIsReusedWithoutAskingWhoOwnsTheSlug(): void {
		$own = self::schema('zaakapp');
		$this->schemas->method('findByApplicationAndSlug')->willReturn($own);
		$this->schemas->expects($this->never())->method('find');

		$this->assertSame($own, $this->lookup->resolveSchemaByApplication(data: ['slug' => 'page'], appId: 'zaakapp'));
	}//end testTheAppsOwnSchemaIsReusedWithoutAskingWhoOwnsTheSlug()

	public function testASlugAnotherAppOwnsIsWarnedAboutAndNotReused(): void {
		$this->schemas->method('findByApplicationAndSlug')->willReturn(null);
		$this->schemas->method('find')->willReturn(self::schema('pipelinq'));
		$this->logger->expects($this->once())->method('warning')->with($this->stringContains("already owned by app 'pipelinq'"));

		$this->assertNull($this->lookup->resolveSchemaByApplication(data: ['slug' => 'page'], appId: 'zaakapp'));
	}//end testASlugAnotherAppOwnsIsWarnedAboutAndNotReused()

	public function testNoWarningWhenNobodyElseOwnsTheSlug(): void {
		$this->schemas->method('findByApplicationAndSlug')->willReturn(null);
		$this->schemas->method('find')->willReturnOnConsecutiveCalls(self::schema('zaakapp'), self::schema(''), $this->throwException(new DoesNotExistException('none')));
		$this->logger->expects($this->never())->method('warning');
		$this->logger->expects($this->once())->method('debug');

		$this->assertNull($this->lookup->resolveSchemaByApplication(data: ['slug' => 'page'], appId: 'zaakapp'));
		$this->assertNull($this->lookup->resolveSchemaByApplication(data: ['slug' => 'page'], appId: 'zaakapp'));
		$this->assertNull($this->lookup->resolveSchemaByApplication(data: ['slug' => 'page'], appId: 'zaakapp'));
	}//end testNoWarningWhenNobodyElseOwnsTheSlug()
}//end class
