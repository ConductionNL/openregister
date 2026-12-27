<?php

/**
 * Tests for matching a configured property identifier against a schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/register-resolver-service/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Resolver;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Resolver\Exception\PropertyNotFoundException;
use OCA\OpenRegister\Service\Resolver\Exception\ResolverConfigKey;
use OCA\OpenRegister\Service\Resolver\SchemaPropertyMatcher;
use PHPUnit\Framework\TestCase;

/**
 * The array key wins; then slug, name or id; a non-array entry never matches.
 */
final class SchemaPropertyMatcherTest extends TestCase {

	/**
	 * Name and id match when no key does; the key wins over another entry's slug.
	 *
	 * @return void
	 */
	public function testKeyFirstThenNameOrId(): void {
		$schema = new Schema();
		$schema->setProperties(
			[
				'a' => ['slug' => 'b', 'name' => 'Alpha'],
				'b' => ['id' => 'prop-7'],
			]
		);
		$config  = new ResolverConfigKey(appId: 'app', configKey: 'x_property');
		$matcher = new SchemaPropertyMatcher();

		$this->assertSame('b', $matcher->find(schema: $schema, propertyId: 'b', config: $config)[0]);
		$this->assertSame('a', $matcher->find(schema: $schema, propertyId: 'Alpha', config: $config)[0]);
		$this->assertSame('b', $matcher->find(schema: $schema, propertyId: 'prop-7', config: $config)[0]);
	}//end testKeyFirstThenNameOrId()

	/**
	 * A schema without a slug is named by its uuid in the failure.
	 *
	 * @return void
	 */
	public function testMissNamesTheSchemaByUuidWithoutSlug(): void {
		$schema = new Schema();
		$schema->setUuid('5f0c-uuid');
		$schema->setProperties(['scalar' => 'text']);

		try {
			(new SchemaPropertyMatcher())->find(schema: $schema, propertyId: 'scalar', config: new ResolverConfigKey(appId: 'app', configKey: 'x_property'));
			$this->fail('Expected PropertyNotFoundException');
		} catch (PropertyNotFoundException $e) {
			$this->assertSame('5f0c-uuid', $e->getSchemaIdentifier());
		}
	}//end testMissNamesTheSchemaByUuidWithoutSlug()
}//end class
