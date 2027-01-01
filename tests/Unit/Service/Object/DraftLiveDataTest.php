<?php

/**
 * DraftLiveData builds a draft that stores only what differs from the live object, and lays it back over it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md#requirement-objects-must-support-a-draftpublished-lifecycle
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\DraftLiveData;
use OCA\OpenRegister\Kernel\Contracts\Value\NewDraft;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DraftLiveData::class)]
#[UsesClass(NewDraft::class)]
#[UsesClass(ObjectEntity::class)]
class DraftLiveDataTest extends TestCase {

	private function live(): DraftLiveData {
		$object = new ObjectEntity();
		$object->setUuid('melding-1');
		$object->setRegister('3');
		$object->setSchema(9);
		$object->setVersion('1.0.3');
		$fields = ['title' => 'Overlast', 'status' => 'nieuw', 'note' => null];
		for ($i = 1; $i <= 22; $i++) {
			$fields['field' . $i] = 'value ' . $i;
		}

		$object->setObject($fields + ['@self' => ['id' => 'melding-1']]);

		return new DraftLiveData($object);
	}

	public function testADraftOfTwoChangedFieldsStoresOnlyThoseTwo(): void {
		$draft = $this->live()->newDraft(
			new NewDraft('status-update', 'Status update', ['title' => 'Geluidsoverlast centrum', 'status' => 'in_behandeling', 'field1' => 'value 1'], 'anna'),
			'status-update'
		);

		$this->assertSame(['title' => 'Geluidsoverlast centrum', 'status' => 'in_behandeling'], $draft->getDelta());
		$this->assertSame('melding-1', $draft->getObjectUuid());
		$this->assertSame('3', $draft->getObjectRegister());
		$this->assertSame('9', $draft->getObjectSchema());
		$this->assertSame('1.0.3', $draft->getBaseVersion());
		$this->assertSame('anna', $draft->getCreatedBy());
		$this->assertSame('status-update', $draft->getDraftKey());
		$this->assertNotEmpty($draft->getUuid());
	}

	public function testABlankNameFallsBackToTheKeyAndAGivenNameIsTrimmed(): void {
		$live = $this->live();

		$this->assertSame('k', $live->newDraft(new NewDraft('k', '   ', [], 'anna'), 'k')->getName());
		$this->assertSame('Mijn concept', $live->newDraft(new NewDraft('k', "  Mijn concept \n", [], 'anna'), 'k')->getName());
	}

	public function testMetadataIdsAndUuidNeverEnterADeltaButANewFieldAndANullChangeDo(): void {
		$delta = $this->live()->delta(['@self' => ['x' => 1], '@type' => 'y', 'id' => 5, 'uuid' => 'u', '' => 'blank', 'brandNew' => 'v', 'note' => 'now set', 'status' => 'nieuw']);

		$this->assertSame(['brandNew' => 'v', 'note' => 'now set'], $delta);
	}

	public function testAChangeBackToNullIsKeptWhenTheLiveValueWasSet(): void {
		$this->assertSame(['title' => null], $this->live()->delta(['title' => null]));
	}

	public function testTheMergedObjectHasEveryLiveFieldWithTheDraftValuesInPlaceAndNoMetadata(): void {
		$merged = $this->live()->merged(['title' => 'Geluidsoverlast centrum', 'extra' => 1]);

		$this->assertSame('Geluidsoverlast centrum', $merged['title']);
		$this->assertSame('nieuw', $merged['status']);
		$this->assertSame('value 22', $merged['field22']);
		$this->assertSame(1, $merged['extra']);
		$this->assertArrayNotHasKey('@self', $merged);
		$this->assertCount(count($this->live()->merged([])) + 1, $merged, 'only the extra field is added to the live data');
		$this->assertGreaterThanOrEqual(25, count($merged));
	}
}
