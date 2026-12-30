<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: RowRangeFilter::readCell (inclusive
 * bounds), CascadeChild::cascadeTarget, DeclaredRelation::indexEntry,
 * PropertyTranslation (languages, targetSlot), PartyLinkRequest::namesLinker,
 * ConfigLookup (key, cacheKey), LinkedEntityLookup (magicColumn, strict
 * isLinkedFrom) and MergeInstruction (names, resolvedSet).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ConfigLookup;
use OCA\OpenRegister\Service\Import\RecordImport\RowRangeFilter;
use OCA\OpenRegister\Service\LinkedEntityLookup;
use OCA\OpenRegister\Service\Object\CascadeChild;
use OCA\OpenRegister\Service\Object\DeletionGraph\DeclaredRelation;
use OCA\OpenRegister\Service\ObjectTranslationRequest;
use OCA\OpenRegister\Service\Party\PartyLinkRequest;
use OCA\OpenRegister\Service\Party\PartyLinkTarget;
use OCA\OpenRegister\Service\PropertyTranslation;
use OCA\OpenRegister\Service\SchemaImport\MergeInstruction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Import\RecordImport\RowRangeFilter::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\CascadeChild::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\DeletionGraph\DeclaredRelation::class)]
#[CoversClass(\OCA\OpenRegister\Service\PropertyTranslation::class)]
#[CoversClass(\OCA\OpenRegister\Service\Party\PartyLinkRequest::class)]
#[CoversClass(\OCA\OpenRegister\Service\ConfigLookup::class)]
#[CoversClass(\OCA\OpenRegister\Service\LinkedEntityLookup::class)]
#[CoversClass(\OCA\OpenRegister\Service\SchemaImport\MergeInstruction::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\TranslationSlot::class)]
#[UsesClass(\OCA\OpenRegister\Service\ObjectTranslationRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Resolver\Exception\ResolverConfigKey::class)]
#[UsesClass(\OCA\OpenRegister\Service\Translation\LanguagePair::class)]
#[UsesClass(\OCA\OpenRegister\Service\Party\PartyLinkTarget::class)]
final class RangeTargetAndLookupObjectsTest extends TestCase {

	public function testRowRangeFilterIsInclusive(): void {
		$filter        = new RowRangeFilter();
		$filter->first = 3;
		$filter->last  = 5;

		$this->assertFalse($filter->readCell('A', 2));
		$this->assertTrue($filter->readCell('A', 3));
		$this->assertTrue($filter->readCell('B', 5, 'Sheet1'));
		$this->assertFalse($filter->readCell('A', 6));
		$this->assertTrue((new RowRangeFilter())->readCell('A', 1));
	}//end testRowRangeFilterIsInclusive()

	public function testCascadeChildTarget(): void {
		$entity = new ObjectEntity();
		$entity->setUuid('u-1');
		$entity->setRegister('4');
		$entity->setSchema('8');

		$this->assertSame(
			['objectUuid' => 'u-1', 'register' => '4', 'schema' => '8', 'property' => 'items', 'chain' => []],
			(new CascadeChild(entity: $entity, property: 'items'))->cascadeTarget()
		);
	}//end testCascadeChildTarget()

	public function testDeclaredRelationIndexEntry(): void {
		$this->assertSame(
			['sourceSchemaId' => '7', 'property' => 'tags', 'onDelete' => 'CASCADE', 'isArray' => true, 'referenceKey' => 'uuid'],
			(new DeclaredRelation(sourceSchemaId: '7', property: 'tags', definition: ['type' => 'array']))->indexEntry('CASCADE', 'uuid')
		);
		$this->assertSame(
			['sourceSchemaId' => '7', 'property' => 0, 'onDelete' => 'SET_NULL', 'isArray' => false, 'referenceKey' => null],
			(new DeclaredRelation(sourceSchemaId: '7', property: 0, definition: []))->indexEntry('SET_NULL', null)
		);
	}//end testDeclaredRelationIndexEntry()

	public function testPropertyTranslationLanguagesAndSlot(): void {
		$object = new ObjectEntity();
		$object->setUuid('u-2');
		$translation = new PropertyTranslation(
			request: new ObjectTranslationRequest(object: $object, fromLong: 'nl-NL', toLong: 'en-GB'),
			property: 'title'
		);

		$pair = $translation->languages();
		$slot = $translation->targetSlot();

		$this->assertSame('nl-NL', $pair->fromLong);
		$this->assertSame('en-GB', $pair->toLong);
		$this->assertSame('u-2', $slot->objectUuid);
		$this->assertSame('title', $slot->property);
		$this->assertSame('en-GB', $slot->language);
	}//end testPropertyTranslationLanguagesAndSlot()

	public function testPartyLinkRequestNamesLinker(): void {
		$target = new PartyLinkTarget(objectUuid: 'u-3', registerId: 1, schemaId: null);

		$this->assertTrue((new PartyLinkRequest(target: $target, partyUuid: 'p-1', role: null, linkedBy: 'anna'))->namesLinker());
		$this->assertTrue((new PartyLinkRequest(target: $target, partyUuid: 'p-1', role: null, linkedBy: ''))->namesLinker());
		$this->assertFalse((new PartyLinkRequest(target: $target, partyUuid: 'p-1', role: 'aanvrager'))->namesLinker());
	}//end testPartyLinkRequestNamesLinker()

	public function testConfigLookupKeyAndCacheKey(): void {
		$scoped = new ConfigLookup(appId: 'dossiq', configKey: 'case_register', organisationUuid: 'org-1');
		$global = new ConfigLookup(appId: 'dossiq', configKey: 'case_register', default: 'x');

		$this->assertSame('dossiq:case_register:org-1', $scoped->cacheKey());
		$this->assertSame('dossiq:case_register:', $global->cacheKey());
		$this->assertSame('dossiq', $scoped->key()->appId);
		$this->assertSame('case_register', $scoped->key()->configKey);
	}//end testConfigLookupKeyAndCacheKey()

	public function testLinkedEntityLookup(): void {
		$entity = new class {
			public function getApplications(): ?array {
				return ['7', 'app-2'];
			}

			public function getAgents(): ?array {
				return null;
			}
		};

		$this->assertSame('_applications', (new LinkedEntityLookup(type: 'applications', entityId: '7'))->magicColumn());
		$this->assertTrue((new LinkedEntityLookup(type: 'applications', entityId: 'app-2'))->isLinkedFrom($entity));
		$this->assertTrue((new LinkedEntityLookup(type: 'applications', entityId: '7'))->isLinkedFrom($entity));
		$this->assertFalse((new LinkedEntityLookup(type: 'applications', entityId: 'app-3'))->isLinkedFrom($entity));
		$this->assertFalse((new LinkedEntityLookup(type: 'agents', entityId: '7'))->isLinkedFrom($entity));
	}//end testLinkedEntityLookup()

	public function testLinkedEntityLookupIsStrict(): void {
		$entity = new class {
			public function getApplications(): array {
				return [7];
			}
		};

		$this->assertFalse((new LinkedEntityLookup(type: 'applications', entityId: '7'))->isLinkedFrom($entity));
	}//end testLinkedEntityLookupIsStrict()

	public function testMergeInstructionNamesAndResolvedSet(): void {
		$merge = new MergeInstruction(
			baseline: ['a' => 1, 'b' => 2],
			current: ['b' => 3, 'c' => 4],
			incoming: ['d' => 5, 'a' => 6],
			resolved: ['b', 'd']
		);

		$this->assertSame(['a', 'b', 'c', 'd'], array_values($merge->names()));
		$this->assertSame(['b' => true, 'd' => true], $merge->resolvedSet());
		$this->assertSame([], (new MergeInstruction([], [], []))->resolvedSet());
	}//end testMergeInstructionNamesAndResolvedSet()
}//end class
