<?php

/**
 * SystemEntityObjectAdapter Unit Test
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/openregister-system-notifications/tasks.md#task-5
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Notifications\Service\Notification\SystemEntityObjectAdapter;
use OCA\OpenRegister\Notifications\Service\Notification\SystemSchemaRules;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for SystemEntityObjectAdapter.
 */
class SystemEntityObjectAdapterTest extends TestCase {

	/**
	 * Adapter exposes the system slug as its schema reference.
	 */
	public function testAdapterSetsSchemaToSystemSlug(): void {
		$source = new Source();
		$source->setUuid('test-uuid-123');
		$source->setTitle('Test Source');

		$adapter = (new SystemEntityObjectAdapter())->wrap(entity: $source, systemSlug: SystemSchemaRules::SLUG_SOURCE);

		$this->assertSame(SystemSchemaRules::SLUG_SOURCE, $adapter->getSchema());
	}//end testAdapterSetsSchemaToSystemSlug()

	/**
	 * Adapter exposes the entity's UUID.
	 */
	public function testAdapterExposesEntityUuid(): void {
		$source = new Source();
		$source->setUuid('abc-def-456');
		$source->setTitle('My Source');

		$adapter = (new SystemEntityObjectAdapter())->wrap(entity: $source, systemSlug: SystemSchemaRules::SLUG_SOURCE);

		$this->assertSame('abc-def-456', $adapter->getUuid());
	}//end testAdapterExposesEntityUuid()

	/**
	 * Adapter exposes the entity's title as name.
	 */
	public function testAdapterExposesEntityTitleAsName(): void {
		$source = new Source();
		$source->setUuid('uuid-1');
		$source->setTitle('My Source Title');

		$adapter = (new SystemEntityObjectAdapter())->wrap(entity: $source, systemSlug: SystemSchemaRules::SLUG_SOURCE);

		$this->assertSame('My Source Title', $adapter->getName());
	}//end testAdapterExposesEntityTitleAsName()

	/**
	 * Adapter populates the object payload from the entity's jsonSerialize data.
	 */
	public function testAdapterPopulatesObjectFromJsonSerialize(): void {
		$source = new Source();
		$source->setUuid('uuid-payload');
		$source->setTitle('Payload Source');

		$adapter = (new SystemEntityObjectAdapter())->wrap(entity: $source, systemSlug: SystemSchemaRules::SLUG_SOURCE);

		$objectData = $adapter->getObject();
		$this->assertIsArray($objectData);
		$this->assertSame('uuid-payload', $objectData['uuid']);
		$this->assertSame('Payload Source', $objectData['title']);
	}//end testAdapterPopulatesObjectFromJsonSerialize()

	/**
	 * Adapter register is null — system entities have no register reference.
	 */
	public function testAdapterRegisterIsNull(): void {
		$source = new Source();
		$source->setUuid('uuid-no-reg');

		$adapter = (new SystemEntityObjectAdapter())->wrap(entity: $source, systemSlug: SystemSchemaRules::SLUG_SOURCE);

		$this->assertNull($adapter->getRegister());
	}//end testAdapterRegisterIsNull()

	/**
	 * wrap() fills and returns the same adapter.
	 */
	public function testWrapReturnsTheAdapterItFilled(): void {
		$source = new Source();
		$source->setUuid('same-uuid');
		$adapter = new SystemEntityObjectAdapter();

		$this->assertSame($adapter, $adapter->wrap(entity: $source, systemSlug: SystemSchemaRules::SLUG_SOURCE));
		$this->assertSame('same-uuid', $adapter->getUuid());
	}//end testWrapReturnsTheAdapterItFilled()

	/**
	 * The entity framework can build the adapter the way it builds every entity, with new static().
	 */
	public function testTheEntityFrameworkCanBuildTheAdapterFromARow(): void {
		$adapter = SystemEntityObjectAdapter::fromRow(['uuid' => 'row-uuid']);

		$this->assertInstanceOf(SystemEntityObjectAdapter::class, $adapter);
		$this->assertSame('row-uuid', $adapter->getUuid());
	}//end testTheEntityFrameworkCanBuildTheAdapterFromARow()

}//end class
