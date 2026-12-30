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

		$this->assertSame('Close stale cases', $data['name']);
		$this->assertSame('object.created', $data['trigger']);
		$this->assertSame('case', $data['triggerSchema']);
		$this->assertTrue($data['enabled']);
		$this->assertSame([['id' => 'n1']], $data['nodes']);
		$this->assertSame([['from' => 'n1', 'to' => 'n2']], $data['edges']);
		$this->assertSame('carl', $data['sharedWith'][0]['id']);
		$this->assertSame(['maxNodes' => 50], $data['limits']);
		$this->assertSame('close-stale-cases', $data['slug']);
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
			$this->assertArrayNotHasKey($field, $data, $field.' is not part of the object data');
		}
	}

	public function testAnEmptySettingKeepsFollowingTheAdministrator(): void {
		$flow = new Flow();
		$flow->setName('A flow');

		$data = (new FlowObjectFields())->fromFlow(flow: $flow);

		$this->assertArrayNotHasKey('retentionDays', $data);
		$this->assertArrayNotHasKey('auditEnabled', $data);
	}

	public function testTheFlowSchemaDeclaresEveryCopiedField(): void {
		$register   = json_decode((string)file_get_contents(__DIR__.'/../../../../lib/Settings/flow_register.json'), true);
		$properties = $register['components']['schemas']['flow']['properties'];

		foreach (FlowObjectFields::DEFINITION as $field) {
			$this->assertArrayHasKey($field, $properties, 'the flow schema declares '.$field);
			$this->assertNotSame('', (string)($properties[$field]['title'] ?? ''), $field.' has a title');
			$this->assertNotSame('', (string)($properties[$field]['description'] ?? ''), $field.' has a description');
		}
	}
}
