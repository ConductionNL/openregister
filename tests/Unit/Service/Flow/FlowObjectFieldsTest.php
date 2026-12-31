<?php

/**
 * Unit tests for FlowObjectFields.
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

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\FlowObjectFields;
use PHPUnit\Framework\TestCase;

/**
 * The object data carries the definition and nothing the object keeps elsewhere; the schema can hold it.
 */
class FlowObjectFieldsTest extends TestCase {
	public function testTheDefinitionIsCopied(): void {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setName('Close stale cases');
		$flow->setTrigger('object.created');
		$flow->setTriggerSchema('case');
		$flow->setEnabled(true);
		$flow->setNodes([['id' => 'n1']]);
		$flow->setEdges([['from' => 'n1', 'to' => 'n2']]);
		$flow->setSharedWith([['type' => 'user', 'id' => 'carl', 'access' => 'read']]);
		$flow->setLimits(['maxNodes' => 50]);
		$flow->setApp('openregister');
		$flow->setSlug('close-stale-cases');

		$data = (new FlowObjectFields())->fromFlow(flow: $flow);

		$this->assertSame(expected: 'Close stale cases', actual: $data['name']);
		$this->assertSame(expected: 'object.created', actual: $data['trigger']);
		$this->assertSame(expected: 'case', actual: $data['triggerSchema']);
		$this->assertTrue(condition: $data['enabled']);
		$this->assertSame(expected: [['id' => 'n1']], actual: $data['nodes']);
		$this->assertSame(expected: [['from' => 'n1', 'to' => 'n2']], actual: $data['edges']);
		$this->assertSame(expected: 'carl', actual: $data['sharedWith'][0]['id']);
		$this->assertSame(expected: ['maxNodes' => 50], actual: $data['limits']);
		$this->assertSame(expected: 'close-stale-cases', actual: $data['slug']);
	}

	public function testObjectMetadataAndRunStateStayOut(): void {
		$flow = new Flow();
		$flow->setUuid('flow-1');
		$flow->setName('A flow');
		$flow->setOwner('anna');
		$flow->setOrganisation('org-1');
		$flow->setStatus('failed');
		$flow->setLastRunUuid('run-9');

		$data = (new FlowObjectFields())->fromFlow(flow: $flow);

		foreach (['uuid', 'owner', 'organisation', 'created', 'updated', 'status', 'lastRunUuid', 'sharedUsers', 'sharedGroups'] as $field) {
			$this->assertArrayNotHasKey(key: $field, array: $data, message: $field.' is not part of the object data');
		}
	}

	public function testAnEmptySettingKeepsFollowingTheAdministrator(): void {
		$flow = new Flow();
		$flow->setName('A flow');

		$data = (new FlowObjectFields())->fromFlow(flow: $flow);

		$this->assertArrayNotHasKey(key: 'retentionDays', array: $data);
		$this->assertArrayNotHasKey(key: 'auditEnabled', array: $data);
	}

	public function testTheFlowSchemaDeclaresEveryCopiedField(): void {
		$register   = json_decode((string)file_get_contents(__DIR__.'/../../../../lib/Settings/flow_register.json'), true);
		$properties = $register['components']['schemas']['flow']['properties'];

		foreach (FlowObjectFields::DEFINITION as $field) {
			$this->assertArrayHasKey(key: $field, array: $properties, message: 'the flow schema declares '.$field);
			$this->assertNotSame(expected: '', actual: (string)($properties[$field]['title'] ?? ''), message: $field.' has a title');
			$this->assertNotSame(expected: '', actual: (string)($properties[$field]['description'] ?? ''), message: $field.' has a description');
		}
	}
}
