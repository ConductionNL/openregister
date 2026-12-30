<?php

/**
 * Unit tests for FlowFromObject.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Flow\FlowFromObject;
use OCA\OpenRegister\Service\Flow\FlowObjectFields;
use PHPUnit\Framework\TestCase;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

/**
 * A `flow` object reads back as the flow it was copied from.
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
 */
class FlowFromObjectTest extends TestCase {

	private static function object(array $data, string $uuid = 'flow-1', ?string $owner = 'anna', ?string $organisation = 'org-1'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setOwner($owner);
		$object->setOrganisation($organisation);
		$object->setObject($data);

		return $object;
	}//end object()

	public function testACopiedFlowReadsBackWithTheSameDefinition(): void {
		$flow = new Flow();
		$flow->setName('Close stale cases');
		$flow->setTrigger('object.created');
		$flow->setTriggerSchema('case');
		$flow->setEnabled(true);
		$flow->setNodes([['id' => 'n1'], ['id' => 'n2']]);
		$flow->setEdges([['from' => 'n1', 'to' => 'n2']]);
		$flow->setVersion(3);
		$flow->setRetentionDays(30);
		$flow->setAuditEnabled(false);
		$flow->setSlug('close-stale-cases');

		$read = (new FlowFromObject())->toFlow(self::object((new FlowObjectFields())->fromFlow(flow: $flow)));

		$this->assertSame('Close stale cases', $read->getName());
		$this->assertSame('object.created', $read->getTrigger());
		$this->assertSame('case', $read->getTriggerSchema());
		$this->assertTrue($read->getEnabled());
		$this->assertSame([['id' => 'n1'], ['id' => 'n2']], $read->getNodes());
		$this->assertSame([['from' => 'n1', 'to' => 'n2']], $read->getEdges());
		$this->assertSame(3, $read->getVersion());
		$this->assertSame(30, $read->getRetentionDays());
		$this->assertFalse($read->getAuditEnabled());
		$this->assertSame('close-stale-cases', $read->getSlug());
	}//end testACopiedFlowReadsBackWithTheSameDefinition()

	public function testUuidOwnerAndOrganisationComeFromTheObjectMetadata(): void {
		$data = ['name' => 'A flow', 'owner' => 'mallory', 'organisation' => 'org-x'];
		$read = (new FlowFromObject())->toFlow(self::object($data, 'flow-7', 'anna', 'org-1'));

		$this->assertSame('flow-7', $read->getUuid());
		$this->assertSame('anna', $read->getOwner());
		$this->assertSame('org-1', $read->getOrganisation());
	}//end testUuidOwnerAndOrganisationComeFromTheObjectMetadata()

	public function testRunStateIsNotReadFromTheObject(): void {
		$read = (new FlowFromObject())->toFlow(self::object(['name' => 'A flow', 'status' => 'failed', 'lastRunUuid' => 'run-1']));

		$this->assertNull($read->getStatus());
		$this->assertNull($read->getLastRunUuid());
	}//end testRunStateIsNotReadFromTheObject()

	public function testNumbersAndFlagsAreStoredInTheFlowsOwnTypes(): void {
		$read = (new FlowFromObject())->toFlow(self::object(['version' => '4', 'retentionDays' => '7', 'enabled' => 1, 'auditEnabled' => 0]));

		$this->assertSame(4, $read->getVersion());
		$this->assertSame(7, $read->getRetentionDays());
		$this->assertTrue($read->getEnabled());
		$this->assertFalse($read->getAuditEnabled());
	}//end testNumbersAndFlagsAreStoredInTheFlowsOwnTypes()

	public function testAStructuredConfigurationIsStoredAsJsonText(): void {
		$read = (new FlowFromObject())->toFlow(self::object(['configuration' => ['timeout' => 30]]));

		$this->assertSame('{"timeout":30}', $read->getConfiguration());
	}//end testAStructuredConfigurationIsStoredAsJsonText()

	public function testSharesFillTheDerivedQueryColumns(): void {
		$read = (new FlowFromObject())->toFlow(self::object([
			'sharedWith' => [
				['type' => 'user', 'id' => 'carl', 'permission' => 'read'],
				['type' => 'group', 'id' => 'finance', 'permission' => 'run'],
			],
		]));

		$this->assertCount(2, $read->getSharedWith());
		$this->assertSame(',carl,', $read->getSharedUsers());
		$this->assertSame(',finance,', $read->getSharedGroups());
	}//end testSharesFillTheDerivedQueryColumns()

	public function testAnObjectWithoutSharesIsSharedWithNoOne(): void {
		$read = (new FlowFromObject())->toFlow(self::object(['name' => 'A flow']));

		$this->assertSame([], $read->getSharedWith());
		$this->assertNull($read->getSharedUsers());
		$this->assertNull($read->getSharedGroups());
	}//end testAnObjectWithoutSharesIsSharedWithNoOne()

	public function testMalformedSharesAreRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		(new FlowFromObject())->toFlow(self::object(['sharedWith' => ['not' => 'a list']]));
	}//end testMalformedSharesAreRefused()
}//end class
