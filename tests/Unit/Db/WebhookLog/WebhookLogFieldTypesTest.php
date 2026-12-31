<?php

/**
 * Unit tests for {@see \OCA\OpenRegister\Db\WebhookLog\WebhookLogFieldTypes}.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\WebhookLog
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\WebhookLog;

use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Db\WebhookLog\WebhookLogFieldTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The webhook log's column types name exactly the entity's columns, with types the
 * entity layer understands, and the entity registers them as given.
 */
#[CoversClass(WebhookLogFieldTypes::class)]
#[UsesClass(WebhookLog::class)]
class WebhookLogFieldTypesTest extends TestCase {

	/**
	 * Every typed field is a column of WebhookLog, and every column but the id has a type.
	 *
	 * @return void
	 */
	public function testTheTypesNameExactlyTheEntityColumns(): void {
		$columns = [];
		foreach ((new ReflectionClass(WebhookLog::class))->getProperties(ReflectionProperty::IS_PROTECTED) as $property) {
			if ($property->getDeclaringClass()->getName() === WebhookLog::class) {
				$columns[] = $property->getName();
			}
		}

		$typed = array_keys(WebhookLogFieldTypes::types());
		sort($columns);
		sort($typed);

		$this->assertSame($columns, $typed);

	}//end testTheTypesNameExactlyTheEntityColumns()

	/**
	 * Each type is one the entity layer converts, and the fields the mapper relies on keep theirs.
	 *
	 * @return void
	 */
	public function testEachTypeIsAKnownEntityType(): void {
		foreach (WebhookLogFieldTypes::types() as $field => $type) {
			$this->assertContains($type, ['integer', 'string', 'boolean', 'datetime'], $field);
		}

		$this->assertSame('integer', WebhookLogFieldTypes::types()['webhook']);
		$this->assertSame('boolean', WebhookLogFieldTypes::types()['success']);
		$this->assertSame('datetime', WebhookLogFieldTypes::types()['nextRetryAt']);
		$this->assertSame('integer', WebhookLogFieldTypes::types()['durationMs']);

	}//end testEachTypeIsAKnownEntityType()

	/**
	 * A new WebhookLog registers every one of these types for its columns.
	 *
	 * @return void
	 */
	public function testTheEntityRegistersTheseTypes(): void {
		$registered = (new WebhookLog())->getFieldTypes();

		foreach (WebhookLogFieldTypes::types() as $field => $type) {
			$this->assertArrayHasKey($field, $registered);
			$this->assertSame($type, $registered[$field], $field);
		}

	}//end testTheEntityRegistersTheseTypes()
}//end class
