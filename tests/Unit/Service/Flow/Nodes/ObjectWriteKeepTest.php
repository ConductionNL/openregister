<?php

/**
 * Tests for the object-write keep rule, on the fixtures of integriq's KeptFields.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteCompare;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteKeep;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteSchemaFields;
use PHPUnit\Framework\TestCase;

/**
 * A publication state written on create and owned by publishing after that; a frozen identifier.
 */
class ObjectWriteKeepTest extends TestCase {
	/**
	 * The keep rule of a synced case.
	 *
	 * @var array<string, mixed>
	 */
	private const CASE_RULE = [
		'fields' => ['identifier'],
		'propertiesByName' => ['path' => 'properties', 'names' => ['publicatieStatus', 'publishTarget']],
		'tagPrefixes' => ['publicatie:'],
	];

	/**
	 * The mapped fields of a case.
	 *
	 * @return array<string, mixed>
	 */
	private static function mapped(): array {
		return [
			'title' => 'Zoeken',
			'tags' => ['publicatie:nog-niet', 'klant', 'status:Done'],
			'properties' => [
				['name' => 'type', 'value' => 'bug'],
				['name' => 'publicatieStatus', 'value' => 'nog-niet'],
			],
		];
	}//end mapped()

	public function testAKeptFieldIsTheTargetsAndStaysAbsentWhenTheTargetHasNone(): void {
		$keep = new ObjectWriteKeep(rule: ['fields' => ['agreement']]);
		$fields = ['title' => 'Storing', 'agreement' => ['kind' => 'resolution', 'state' => 'met']];

		self::assertSame(['title' => 'Storing'], $keep->apply(stored: ['title' => 'Storing'], fields: $fields));
		self::assertSame(
			['title' => 'Storing', 'agreement' => ['state' => 'breached']],
			$keep->apply(stored: ['agreement' => ['state' => 'breached']], fields: $fields)
		);
		self::assertSame($fields, $keep->apply(stored: null, fields: $fields));
	}//end testAKeptFieldIsTheTargetsAndStaysAbsentWhenTheTargetHasNone()

	public function testAFrozenIdentifierIsNeverOverwrittenOnUpdate(): void {
		$keep = new ObjectWriteKeep(rule: self::CASE_RULE);

		$fields = $keep->apply(stored: ['identifier' => 'ZAAK-2026-0001'], fields: ['identifier' => 'AQ-12', 'title' => 'x']);

		self::assertSame('ZAAK-2026-0001', $fields['identifier']);
		self::assertSame('AQ-12', $keep->apply(stored: null, fields: ['identifier' => 'AQ-12'])['identifier']);
	}//end testAFrozenIdentifierIsNeverOverwrittenOnUpdate()

	public function testACreateKeepsTheMappedFields(): void {
		self::assertSame(self::mapped(), (new ObjectWriteKeep(rule: self::CASE_RULE))->apply(stored: null, fields: self::mapped()));
	}//end testACreateKeepsTheMappedFields()

	public function testAnUpdateKeepsThePublishedStateAndTheSecondReadChangesNothing(): void {
		$stored = [
			'title' => 'Zoeken',
			'tags' => ['klant', 'status:In Progress', 'publicatie:gepubliceerd'],
			'properties' => [
				['name' => 'type', 'value' => 'bug'],
				['propertyDefinition' => 'def', 'name' => 'publicatieStatus', 'value' => 'gepubliceerd'],
				['name' => 'publishTarget', 'value' => 'example/catalogue'],
			],
		];
		$keep = new ObjectWriteKeep(rule: self::CASE_RULE);

		$fields = $keep->apply(stored: $stored, fields: self::mapped());

		self::assertSame(['klant', 'status:Done', 'publicatie:gepubliceerd'], $fields['tags']);
		self::assertSame(
			[
				['name' => 'type', 'value' => 'bug'],
				['propertyDefinition' => 'def', 'name' => 'publicatieStatus', 'value' => 'gepubliceerd'],
				['name' => 'publishTarget', 'value' => 'example/catalogue'],
			],
			$fields['properties']
		);

		$written = array_replace($stored, $fields);
		$again = $keep->apply(stored: $written, fields: self::mapped());
		self::assertSame(ObjectWriteCompare::UNCHANGED, (new ObjectWriteCompare())->change(stored: $written, fields: $again));
	}//end testAnUpdateKeepsThePublishedStateAndTheSecondReadChangesNothing()

	public function testPropertiesByNameReadsTheConfiguredList(): void {
		$keep = new ObjectWriteKeep(rule: ['propertiesByName' => ['path' => 'attributes', 'names' => ['owner']]]);

		$fields = $keep->apply(
			stored: ['attributes' => [['name' => 'owner', 'value' => 'team-a']]],
			fields: ['attributes' => [['name' => 'owner', 'value' => 'team-b'], ['name' => 'size', 'value' => 3]]]
		);

		self::assertSame([['name' => 'size', 'value' => 3], ['name' => 'owner', 'value' => 'team-a']], $fields['attributes']);
	}//end testPropertiesByNameReadsTheConfiguredList()

	public function testNoRuleChangesNothing(): void {
		$keep = new ObjectWriteKeep(rule: []);

		self::assertTrue($keep->isEmpty());
		self::assertSame(self::mapped(), $keep->apply(stored: ['tags' => ['x']], fields: self::mapped()));
	}//end testNoRuleChangesNothing()

	/**
	 * A readOnly, generated identifier that keep names is written back as stored, so a replace write keeps it.
	 *
	 * @return void
	 */
	public function testANamedReadOnlyIdentifierIsWrittenBackAsStored(): void {
		$schema = new ObjectWriteSchemaFields(properties: ['identifier' => ['type' => 'string', 'readOnly' => true], 'title' => ['type' => 'string']]);
		$keep = (new ObjectWriteKeep(rule: ['fields' => ['identifier']]))->forSchema(schema: $schema);

		$fields = $keep->apply(stored: ['identifier' => 'BUDGET-79', 'title' => 'old'], fields: ['identifier' => 'AQ-12', 'title' => 'new']);

		self::assertSame(['title' => 'new', 'identifier' => 'BUDGET-79'], $fields);
		self::assertSame(['title' => 'new'], $keep->apply(stored: ['title' => 'old'], fields: ['title' => 'new']));
	}//end testANamedReadOnlyIdentifierIsWrittenBackAsStored()

	/**
	 * Under unmapped: true a readOnly derived field stays out of the write, so a stale derived value is never re-sent.
	 *
	 * @return void
	 */
	public function testUnmappedLeavesAReadOnlyDerivedFieldOut(): void {
		$schema = new ObjectWriteSchemaFields(properties: ['isFinalStatus' => ['type' => 'boolean', 'readOnly' => true], 'owner' => ['type' => 'string'], 'title' => []]);
		$keep = (new ObjectWriteKeep(rule: ['unmapped' => true]))->forSchema(schema: $schema);

		$fields = $keep->apply(stored: ['isFinalStatus' => true, 'owner' => 'a', 'title' => 'old'], fields: ['title' => 't']);

		self::assertSame(['title' => 't', 'owner' => 'a'], $fields);
	}//end testUnmappedLeavesAReadOnlyDerivedFieldOut()

	/**
	 * Under unmapped: true every declared, writable field the mapping does not write is written back as stored.
	 *
	 * @return void
	 */
	public function testUnmappedKeepsEveryFieldTheMappingDoesNotOwn(): void {
		$schema = new ObjectWriteSchemaFields(properties: ['title' => [], 'notes' => [], 'owner' => [], 'isFinal' => ['readOnly' => true]]);
		$keep = (new ObjectWriteKeep(rule: ['unmapped' => true]))->forSchema(schema: $schema);

		$fields = $keep->apply(
			stored: ['title' => 'old', 'notes' => 'n', 'owner' => 'a', 'isFinal' => true, 'uuid' => 'u-1', 'stray' => 1],
			fields: ['title' => 'new']
		);

		self::assertFalse($keep->isEmpty());
		self::assertSame(['title' => 'new', 'notes' => 'n', 'owner' => 'a'], $fields);
	}//end testUnmappedKeepsEveryFieldTheMappingDoesNotOwn()
}//end class
