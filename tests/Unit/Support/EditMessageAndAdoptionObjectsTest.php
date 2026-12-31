<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: ReportDateDifference::difference
 * and ::moment (metadata fields under `@self`, blank or unparseable moments
 * give no difference), DatabaseConstraintMessages::forMessage (duplicate
 * key rules only for a "Duplicate entry ... for key" message, the general
 * rules in order, the entity type filled in), LeafAdoption (studly id,
 * namespaces, section defaults and overrides, flags, widgets, MCP
 * provider), LifecycleEdit (old/new value of the declared field, state
 * change, text state, refusal stops the event), PlaceholderLookup,
 * BulkRowCount::unaccounted and PendingExtractionWalk.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\AppHost\LeafAdoption;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Dto\BulkRowCount;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Exception\DatabaseConstraintMessages;
use OCA\OpenRegister\Files\Service\File\PlaceholderIdTranslator;
use OCA\OpenRegister\Files\Service\File\PlaceholderLookup;
use OCA\OpenRegister\Files\Service\File\PlaceholderStoredRows;
use OCA\OpenRegister\Files\Service\PendingExtractionWalk;
use OCA\OpenRegister\Listener\LifecycleDeclaration;
use OCA\OpenRegister\Listener\LifecycleEdit;
use OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference::class)]
#[CoversClass(\OCA\OpenRegister\Exception\DatabaseConstraintMessages::class)]
#[CoversClass(\OCA\OpenRegister\AppHost\LeafAdoption::class)]
#[CoversClass(\OCA\OpenRegister\Listener\LifecycleEdit::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\PlaceholderLookup::class)]
#[CoversClass(\OCA\OpenRegister\Dto\BulkRowCount::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\PendingExtractionWalk::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractPreWriteObjectEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatingEvent::class)]
#[UsesClass(\OCA\OpenRegister\Listener\LifecycleDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRowReader::class)]
#[UsesTrait(\OCA\OpenRegister\Event\WriteVetoState::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderIdTranslator::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRowFields::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportMoment::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\PlaceholderStoredRows::class)]
final class EditMessageAndAdoptionObjectsTest extends TestCase {

	public function testADateDifferenceInSeconds(): void {
		$row = ['decided' => '2026-01-02T10:00:00+00:00', '@self' => ['created' => '2026-01-01T10:00:00+00:00']];

		$this->assertSame(86400.0, ReportDateDifference::difference($row, ['later' => 'decided', 'earlier' => '_created']));
		$this->assertSame(86400.0, ReportDateDifference::difference($row, ['later' => 'decided', 'earlier' => '@self.created']));
		$this->assertSame(-86400.0, ReportDateDifference::difference($row, ['later' => '_created', 'earlier' => 'decided']));
	}

	public function testAMissingOrUnreadableMomentGivesNoDifference(): void {
		$this->assertNull(ReportDateDifference::difference(['a' => '2026-01-01'], ['later' => 'a', 'earlier' => 'b']));
		$this->assertNull(ReportDateDifference::difference(['a' => '2026-01-01', 'b' => '   '], ['later' => 'a', 'earlier' => 'b']));
		$this->assertNull(ReportDateDifference::difference(['a' => 'not a date', 'b' => '2026-01-01'], ['later' => 'a', 'earlier' => 'b']));
		// A metadata name is read from @self only, never from the data.
		$this->assertNull(ReportDateDifference::difference(['a' => '2026-01-01', 'created' => '2026-01-01'], ['later' => 'a', 'earlier' => '_created']));
	}

	public function testAMomentIsADateTimeOrAParseableString(): void {
		$moment = new DateTimeImmutable('2026-05-01');

		$this->assertSame($moment, ReportDateDifference::moment($moment));
		$this->assertSame('2026-05-01', ReportDateDifference::moment('2026-05-01')->format('Y-m-d'));
		$this->assertNull(ReportDateDifference::moment(''));
		$this->assertNull(ReportDateDifference::moment(1700000000));
		$this->assertNull(ReportDateDifference::moment(null));
		$this->assertNull(ReportDateDifference::moment('31 februari kwart'));
	}

	public function testDuplicateKeysGetTheirOwnSentence(): void {
		$this->assertStringStartsWith(
			'A schema with this slug already exists',
			DatabaseConstraintMessages::forMessage("Duplicate entry 'x' for key 'schemas_org_app_slug_unique'", 'schema')
		);
		$this->assertStringStartsWith(
			'A register with this slug already exists',
			DatabaseConstraintMessages::forMessage("Duplicate entry 'x' for key 'registers_organisation_slug_unique'", 'register')
		);
		$this->assertSame(
			'This object already exists. Please check your input and try again.',
			DatabaseConstraintMessages::forMessage("Duplicate entry 'x' for key 'uuid_unique'", 'object')
		);
		$this->assertSame(
			'A object with these details already exists. Please modify your input and try again.',
			DatabaseConstraintMessages::forMessage("Duplicate entry 'x' for key 'PRIMARY'", 'object')
		);
	}

	public function testGeneralRulesApplyInOrder(): void {
		$this->assertStringStartsWith(
			'This schema cannot be saved because it references data',
			DatabaseConstraintMessages::forMessage('SQLSTATE[23000]: a foreign key constraint fails', 'schema')
		);
		$this->assertStringStartsWith('Required information is missing.', DatabaseConstraintMessages::forMessage("Column 'x' cannot be null", 'schema'));
		$this->assertStringStartsWith('Required information is missing.', DatabaseConstraintMessages::forMessage('violates NOT NULL CHECK', 'schema'));
		$this->assertStringStartsWith("The provided data doesn't meet", DatabaseConstraintMessages::forMessage('CHECK failed', 'schema'));
		$this->assertStringStartsWith('Some of the provided information is too long.', DatabaseConstraintMessages::forMessage('value too long', 'schema'));
		$this->assertSame(
			'There was a problem saving your register. Please check your input and try again.',
			DatabaseConstraintMessages::forMessage('SQLSTATE[HY000]: general error', 'register')
		);
		$this->assertSame(
			'There was a database error while saving your register. Please try again or contact support if the problem persists.',
			DatabaseConstraintMessages::forMessage('connection reset', 'register')
		);
		// "Duplicate entry" without "for key" is not a duplicate-key message.
		$this->assertStringStartsWith('There was a database error', DatabaseConstraintMessages::forMessage('Duplicate entry unique', 'x'));
	}

	public function testALeafAdoptionWithDefaults(): void {
		$adoption = new LeafAdoption('open-catalogi_app');

		$this->assertSame('OpenCatalogiApp', $adoption->studly());
		$this->assertSame('OCA\\OpenCatalogiApp\\Settings', $adoption->namespace('settingsNamespace', 'Settings'));
		$this->assertSame(
			['id' => 'open-catalogi_app', 'name' => 'OpenCatalogiApp', 'icon' => 'app-dark.svg', 'priority' => 75, 'adminPriority' => 10],
			$adoption->section()
		);
		$this->assertTrue($adoption->enabled('dashboard'));
		$this->assertSame([], $adoption->dashboardWidgets());
		$this->assertNull($adoption->mcpProvider());
		$this->assertSame('Pipelinq', (new LeafAdoption('pipelinq'))->studly());
	}

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}

	public function testAnAppIdThatCannotBeSplitIsStudlyCasedWhole(): void {
		FunctionShadow::override('preg_split', static fn (array $args, callable $real): false => false);
		$this->assertSame('Open-catalogi_app', (new LeafAdoption('open-catalogi_app'))->studly());

		FunctionShadow::override('preg_split', static fn (array $args, callable $real): array => []);
		$this->assertSame('Pet_store', (new LeafAdoption('pet_store'))->studly());
	}

	public function testALeafAdoptionWithOptions(): void {
		$adoption = new LeafAdoption(
			'dossiq',
			[
				'namespace'       => 'OCA\\Dossiq\\',
				'mcpNamespace'    => 'Vendor\\Mcp',
				'sectionId'       => 'cases',
				'sectionName'     => 'Zaken',
				'sectionIcon'     => 'case.svg',
				'sectionPriority' => '20',
				'adminPriority'   => 5,
				'dashboard'       => false,
				'search'          => 0,
				'dashboardWidgets' => 'dossiq-open',
				'mcpProvider'     => 'OCA\\Dossiq\\Mcp',
			]
		);

		$this->assertSame('OCA\\Dossiq\\Settings', $adoption->namespace('settingsNamespace', 'Settings'));
		$this->assertSame('Vendor\\Mcp', $adoption->namespace('mcpNamespace', 'Mcp'));
		$this->assertSame(['id' => 'cases', 'name' => 'Zaken', 'icon' => 'case.svg', 'priority' => 20, 'adminPriority' => 5], $adoption->section());
		$this->assertFalse($adoption->enabled('dashboard'));
		$this->assertTrue($adoption->enabled('search'));
		$this->assertSame(['dossiq-open'], $adoption->dashboardWidgets());
		$this->assertSame('OCA\\Dossiq\\Mcp', $adoption->mcpProvider());
	}

	private function edit(?array $old, ?array $new, array $annotation=['field' => 'status']): LifecycleEdit {
		$stored = new ObjectEntity();
		$stored->setObject($old);
		$incoming = new ObjectEntity();
		$incoming->setObject($new);
		$incoming->setUuid('u-1');

		return new LifecycleEdit(new ObjectUpdatingEvent($incoming, $stored), $stored, new LifecycleDeclaration(new Schema(), $annotation));
	}

	public function testALifecycleEditReadsTheDeclaredField(): void {
		$edit = $this->edit(['status' => 'open', 'title' => 'a'], ['status' => 'closed', 'title' => 'b']);

		$this->assertSame('u-1', $edit->uuid());
		$this->assertSame('open', $edit->getOldValue());
		$this->assertSame('closed', $edit->getNewValue());
		$this->assertSame('open', $edit->getFromState());
		$this->assertSame('closed', $edit->getToState());
		$this->assertTrue($edit->changesState());
		$this->assertTrue($edit->changesStateToText());
		$this->assertTrue($edit->hasTextState());

		$byProperty = $this->edit(['phase' => 1], ['phase' => 2], ['property' => 'phase']);
		$this->assertSame(1, $byProperty->getOldValue());
		$this->assertTrue($byProperty->changesState());
		$this->assertFalse($byProperty->changesStateToText());
		$this->assertFalse($byProperty->hasTextState());

		// A type change is a state change: 1 and '1' are not the same state.
		$retyped = $this->edit(['phase' => 1], ['phase' => '1'], ['property' => 'phase']);
		$this->assertTrue($retyped->changesState());
		$this->assertTrue($retyped->changesStateToText());
	}

	public function testUnchangedOrEmptyStates(): void {
		$same = $this->edit(['status' => 'open'], ['status' => 'open']);
		$this->assertFalse($same->changesState());
		$this->assertFalse($same->changesStateToText());
		$this->assertTrue($same->hasTextState());

		$cleared = $this->edit(['status' => 'open'], ['status' => '']);
		$this->assertTrue($cleared->changesState());
		$this->assertTrue($cleared->changesStateToText());
		$this->assertFalse($cleared->hasTextState());

		$none = $this->edit(null, null);
		$this->assertArrayNotHasKey('status', $none->getOldData());
		$this->assertArrayNotHasKey('status', $none->getNewData());
		$this->assertNull($none->getNewValue());
		$this->assertSame('', $none->getToState());
		$this->assertFalse($none->changesState());
	}

	public function testARefusalStopsTheEvent(): void {
		$stored = new ObjectEntity();
		$event = new ObjectUpdatingEvent(new ObjectEntity(), $stored);
		$edit = new LifecycleEdit($event, $stored, new LifecycleDeclaration(new Schema(), ['field' => 'status']));

		$edit->refuse(['status' => 'not allowed']);
		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame(['status' => 'not allowed'], $event->getErrors());
	}

	public function testPlaceholderLookups(): void {
		$lookup = new PlaceholderLookup(
			['', 'n.v.t.'],
			new PlaceholderStoredRows(['Jan Jansen' => ['entityId' => 'e-1']], ['Jan Jansen' => ['5.1.2e']]),
			PlaceholderIdTranslator::perDocument(),
			['person' => ['form' => 'initials']]
		);

		$this->assertTrue($lookup->isSkipped('n.v.t.'));
		$this->assertFalse($lookup->isSkipped(null));
		$this->assertFalse($lookup->isSkipped('Jan'));
		$this->assertSame(['entityId' => 'e-1'], $lookup->rowFor('Jan Jansen'));
		$this->assertNull($lookup->rowFor('Piet'));
		$this->assertSame(['5.1.2e'], $lookup->groundsFor('  Jan Jansen '));
		$this->assertSame([], $lookup->groundsFor('Piet'));
		$this->assertSame(['form' => 'initials'], $lookup->maskFormFor('person'));
		$this->assertNull($lookup->maskFormFor('address'));
	}

	public function testUnaccountedRowsNeverGoNegative(): void {
		$count = new BulkRowCount(10, 6);

		$this->assertSame(4, $count->unaccounted(0));
		$this->assertSame(1, $count->unaccounted(3));
		$this->assertSame(0, $count->unaccounted(4));
		$this->assertSame(0, $count->unaccounted(9));
	}

	public function testAPendingExtractionWalkTruncatesOnlyWithBudgetLeft(): void {
		$walk = new PendingExtractionWalk(5);
		$this->assertTrue($walk->hasBudget());

		$walk->processed = 3;
		$walk->failed = 1;
		$walk->seen = 9;
		$walk->windows = 2;
		$this->assertSame(['processed' => 3, 'failed' => 1, 'total' => 9, 'truncated' => true], $walk->result(2));
		$this->assertFalse($walk->result(3)['truncated']);

		$walk->processed = 5;
		$this->assertFalse($walk->hasBudget());
		$this->assertFalse($walk->result(2)['truncated']);
	}
}
