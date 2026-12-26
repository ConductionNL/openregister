<?php

/**
 * ImportedSchemaChangeLog reaches the schema versioning through the Kernel ports.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2
 * @link     https://www.OpenRegister.nl
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangeClassifierInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogInterface;
use OCA\OpenRegister\Service\Configuration\ImportedSchemaChangeLog;
use OCA\OpenRegister\Service\Schema\SchemaChangeRecord;
use OCA\OpenRegister\Service\Schema\SchemaChangeSet;
use OCA\OpenRegister\Service\Schema\SchemaVersioningService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The configuration import names the two Kernel ports, never the Core class.
 */
final class ImportedSchemaChangeLogPortsTest extends TestCase
{

	/**
	 * The Core versioning service is what the import gets wired with, so it implements both ports.
	 *
	 * @return void
	 */
	public function testTheVersioningServiceImplementsBothPorts(): void {
		$implements = class_implements(object_or_class: SchemaVersioningService::class);

		self::assertContains(needle: SchemaChangeClassifierInterface::class, haystack: $implements);
		self::assertContains(needle: SchemaChangelogInterface::class, haystack: $implements);
	}//end testTheVersioningServiceImplementsBothPorts()

	/**
	 * The constructor is typed against the ports, not against SchemaVersioningService.
	 *
	 * @return void
	 */
	public function testTheChangeLogIsTypedAgainstThePorts(): void {
		$param = (new \ReflectionMethod(objectOrMethod: ImportedSchemaChangeLog::class, method: '__construct'))->getParameters()[0];
		$type  = (string)$param->getType();

		self::assertStringContainsString(needle: SchemaChangeClassifierInterface::class, haystack: $type);
		self::assertStringContainsString(needle: SchemaChangelogInterface::class, haystack: $type);
		self::assertStringNotContainsString(needle: SchemaVersioningService::class, haystack: $type);
	}//end testTheChangeLogIsTypedAgainstThePorts()

	/**
	 * Recording a classified change goes through the changelog port.
	 *
	 * @return void
	 */
	public function testRecordGoesThroughTheChangelogPort(): void {
		$versioning = $this->createMockForIntersectionOfInterfaces(interfaces: [SchemaChangeClassifierInterface::class, SchemaChangelogInterface::class]);
		$changeSet  = new SchemaChangeSet(
			changes: [['property' => 'beschrijving', 'kind' => 'added']],
			classification: SchemaChangeSet::CLASS_COMPATIBLE,
			bump: 'minor'
		);
		$schema     = new Schema();
		$schema->setId(7);
		$schema->setVersion('1.2.0');

		$versioning->expects(self::once())
			->method('recordChange')
			->with(7, self::isInstanceOf(className: SchemaChangeRecord::class))
			->willReturn(null);

		(new ImportedSchemaChangeLog(versioning: $versioning, logger: new NullLogger(), appId: 'myapp'))
			->record(schema: $schema, changeSet: $changeSet);
	}//end testRecordGoesThroughTheChangelogPort()
}//end class
