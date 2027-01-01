<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: DocumentReplacement (each
 * with-er returns a copy and leaves the original untouched),
 * ArchiveExtraction (texts and unread in order, status per state, the
 * report), ProseMention::reversed, AffectedSetQuery (empty type list
 * refused, follows/prunes/isParty), HandoffKindBinding (fields, targets,
 * own properties, bindsOnlyWithin, missingOf), TimelineEntryScope and
 * ReadRuleTenancy (marker, public-read, caller-tenancy bindings).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Files\Service\File\DocumentReplacement;
use OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask;
use OCA\OpenRegister\Files\Service\TextExtraction\ArchiveExtraction;
use OCA\OpenRegister\Notifications\Db\TimelineEntryScope;
use OCA\OpenRegister\Service\Handoff\HandoffKindBinding;
use OCA\OpenRegister\Service\Rbac\ReadRuleTenancy;
use OCA\OpenRegister\Service\Relation\AffectedSetQuery;
use OCA\OpenRegister\Service\Relation\ProseMention;
use OCA\OpenRegister\Service\Relation\RelationEndpoint;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\DocumentReplacement::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\ArchiveExtraction::class)]
#[CoversClass(\OCA\OpenRegister\Service\Relation\ProseMention::class)]
#[CoversClass(\OCA\OpenRegister\Service\Relation\AffectedSetQuery::class)]
#[CoversClass(\OCA\OpenRegister\Service\Handoff\HandoffKindBinding::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Db\TimelineEntryScope::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\ReadRuleTenancy::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask::class)]
#[UsesClass(\OCA\OpenRegister\Service\Relation\RelationEndpoint::class)]
final class RunDescriptionAndBindingObjectsTest extends TestCase {

	public function testAPlainReplacementHasNoOptions(): void {
		$node = $this->createMock(File::class);
		$run = new DocumentReplacement($node, ['Jan' => '[naam]'], 'out.pdf');

		$this->assertSame($node, $run->node);
		$this->assertSame(['Jan' => '[naam]'], $run->replacements);
		$this->assertSame('out.pdf', $run->outputName);
		$this->assertFalse($run->isStrict());
		$this->assertNull($run->preserveStructure());
		$this->assertNull($run->sanitizedSourcePath());
		$this->assertNull($run->metadataMask());
	}

	public function testEachWithReturnsACopyAndKeepsTheRest(): void {
		$run = new DocumentReplacement($this->createMock(File::class), [], 'out.pdf');
		$mask = new MetadataMask(['Jan' => '[naam]']);

		$pdf = $run->withPdfOptions(true, false);
		$this->assertNotSame($run, $pdf);
		$this->assertTrue($pdf->isStrict());
		$this->assertFalse($pdf->preserveStructure());
		$this->assertFalse($run->isStrict());
		$this->assertNull($run->preserveStructure());

		$sanitized = $pdf->withSanitizedSource('/tmp/clean.pdf');
		$this->assertSame('/tmp/clean.pdf', $sanitized->sanitizedSourcePath());
		$this->assertTrue($sanitized->isStrict());
		$this->assertNull($pdf->sanitizedSourcePath());

		$masked = $sanitized->withMetadataMask($mask);
		$this->assertSame($mask, $masked->metadataMask());
		$this->assertSame('/tmp/clean.pdf', $masked->sanitizedSourcePath());
		$this->assertTrue($masked->isStrict());
		$this->assertNull($sanitized->metadataMask());

		$this->assertTrue($run->withPdfOptions(false, true)->preserveStructure());
	}

	public function testACompleteArchive(): void {
		$extraction = new ArchiveExtraction('application/zip');
		$extraction->addText('a.txt', 'alpha');
		$extraction->addText('dir/b.txt', 'beta');

		$this->assertSame([['path' => 'a.txt', 'text' => 'alpha'], ['path' => 'dir/b.txt', 'text' => 'beta']], $extraction->texts());
		$this->assertSame([], $extraction->unread());
		$this->assertSame(ArchiveExtraction::COMPLETE, $extraction->status());
		$this->assertSame(
			['type' => 'application/zip', 'status' => 'complete', 'members' => 2, 'unread' => []],
			$extraction->report()
		);
	}

	public function testAnUnreadMemberMakesItPartial(): void {
		$extraction = new ArchiveExtraction('application/zip');
		$extraction->addText('a.txt', 'alpha');
		$extraction->addUnread('secret.zip', 'encrypted');
		$extraction->addUnread('huge.bin', 'over-bound:maxRatio');

		$unread = [['path' => 'secret.zip', 'reason' => 'encrypted'], ['path' => 'huge.bin', 'reason' => 'over-bound:maxRatio']];
		$this->assertSame($unread, $extraction->unread());
		$this->assertSame('partial', $extraction->status());
		$this->assertSame(['type' => 'application/zip', 'status' => 'partial', 'members' => 1, 'unread' => $unread], $extraction->report());
	}

	public function testAnUnsupportedTypeWinsOverEverything(): void {
		$extraction = new ArchiveExtraction('application/x-7z-compressed', false);
		$extraction->addUnread('x', 'unsupported');

		$this->assertSame('unsupported', $extraction->status());
		$this->assertSame(0, $extraction->report()['members']);
		$this->assertSame('unsupported', (new ArchiveExtraction('application/x-tar', false))->status());
	}

	public function testAMentionReversesItsEnds(): void {
		$from = new RelationEndpoint('u-1', 1, 2);
		$to = new RelationEndpoint('u-2', 3, 4);
		$mention = new ProseMention($from, $to, 'zie besluit', 'refersTo');

		$back = $mention->reversed();
		$this->assertSame($to, $back->source);
		$this->assertSame($from, $back->target);
		$this->assertSame('zie besluit', $back->anchor);
		$this->assertSame('refersTo', $back->relationType);
		$this->assertSame($from, $mention->source);
		$this->assertNull((new ProseMention($from, $to, 'x'))->reversed()->relationType);
	}

	public function testAnEmptyTypeListIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		new AffectedSetQuery([]);
	}

	public function testAnAffectedSetQueryFollowsPrunesAndKnowsParties(): void {
		$every = new AffectedSetQuery();
		$this->assertTrue($every->follows('anything'));
		$this->assertFalse($every->prunes('anything'));
		$this->assertFalse($every->isParty('5'));

		$query = (new AffectedSetQuery(['partOf', 'uses'], ['uses']))->withPartySchemas([5, '7']);
		$this->assertTrue($query->follows('partOf'));
		$this->assertFalse($query->follows('mentions'));
		$this->assertTrue($query->prunes('uses'));
		$this->assertFalse($query->prunes('partOf'));
		$this->assertTrue($query->isParty('5'));
		$this->assertTrue($query->isParty('7'));
		$this->assertFalse($query->isParty('6'));
	}

	public function testABindingWithoutFields(): void {
		$binding = new HandoffKindBinding('urn:kind', null, ['title' => []]);

		$this->assertFalse($binding->hasFields());
		$this->assertSame([], $binding->contractFields());
		$this->assertNull($binding->target('subject'));
		$this->assertTrue($binding->bindsOnlyWithin([]));
		$this->assertSame(['subject'], $binding->missingOf(['subject']));
		$this->assertFalse((new HandoffKindBinding('urn:kind', [], []))->hasFields());
	}

	public function testABindingNamesItsOwnProperties(): void {
		$binding = new HandoffKindBinding('urn:kind', ['subject' => 'title', 'body' => 'text'], ['title' => [], 'text' => []]);

		$this->assertTrue($binding->hasFields());
		$this->assertSame(['subject', 'body'], $binding->contractFields());
		$this->assertSame('title', $binding->target('subject'));
		$this->assertNull($binding->target('missing'));
		$this->assertTrue($binding->namesOwnProperty('title'));
		$this->assertFalse($binding->namesOwnProperty('other'));
		$this->assertFalse($binding->namesOwnProperty(['title']));
		$this->assertTrue($binding->bindsAllOf(['subject', 'body']));
		$this->assertTrue($binding->bindsOnlyWithin(['subject', 'body', 'extra']));
		$this->assertFalse($binding->bindsOnlyWithin(['subject']));
		$this->assertSame(['due'], $binding->missingOf(['subject', 'due']));
	}

	public function testABindingToAPropertyItLacksDoesNotBind(): void {
		$binding = new HandoffKindBinding('urn:kind', ['subject' => 'nope'], ['title' => []]);

		$this->assertFalse($binding->bindsAllOf(['subject']));
		$this->assertFalse($binding->bindsOnlyWithin(['subject']));
	}

	public function testOnlyAnEmptyUuidListNarrowsToNothing(): void {
		$this->assertFalse((new TimelineEntryScope())->narrowsToNothing());
		$this->assertFalse((new TimelineEntryScope(['u-1']))->narrowsToNothing());
		$this->assertTrue((new TimelineEntryScope([]))->narrowsToNothing());
		$this->assertSame(50, (new TimelineEntryScope())->limit);
	}

	public function testTheCrossOrganisationMarker(): void {
		$tenancy = new ReadRuleTenancy();

		$this->assertSame(['crossOrganisation' => true], $tenancy->markerOf(['crossOrganisation' => true]));
		$this->assertSame([], $tenancy->markerOf(['crossOrganisation' => 'yes']));
		$this->assertSame([], $tenancy->markerOf('public'));
		$this->assertSame([], $tenancy->markerOf([]));
	}

	public function testPublicReadIsUnconditionalOnlyWithoutAMatch(): void {
		$tenancy = new ReadRuleTenancy();

		$this->assertTrue($tenancy->readsPublicUnconditionally(['public']));
		$this->assertTrue($tenancy->readsPublicUnconditionally([['group' => 'public']]));
		$this->assertTrue($tenancy->readsPublicUnconditionally([['group' => 'public', 'match' => []]]));
		$this->assertFalse($tenancy->readsPublicUnconditionally([['group' => 'public', 'match' => ['status' => 'open']]]));
		$this->assertFalse($tenancy->readsPublicUnconditionally([['group' => 'staff']]));
		$this->assertFalse($tenancy->readsPublicUnconditionally('public'));
	}

	public function testCallerTenancyBindings(): void {
		$tenancy = new ReadRuleTenancy();

		$this->assertTrue($tenancy->pinsCallerOrganisation('$organisation'));
		$this->assertTrue($tenancy->pinsCallerOrganisation(['$eq' => '$activeOrganisation.uuid']));
		$this->assertFalse($tenancy->pinsCallerOrganisation(['$eq' => '$organisation', '$ne' => 'x']));
		$this->assertFalse($tenancy->pinsCallerOrganisation('acme'));
		$this->assertTrue($tenancy->bindsCallerTenancy(['$memberOf' => 'members']));
		$this->assertTrue($tenancy->bindsCallerTenancy('$organisation.uuid'));
		$this->assertFalse($tenancy->bindsCallerTenancy(['$in' => ['$organisation']]));

		$this->assertTrue($tenancy->bindsFieldToCallerTenancy(['match' => ['owner' => '$organisation']]));
		$this->assertFalse($tenancy->bindsFieldToCallerTenancy(['match' => ['_organisation' => '$organisation']]));
		$this->assertFalse($tenancy->bindsFieldToCallerTenancy(['match' => 'x']));
		$this->assertFalse($tenancy->bindsFieldToCallerTenancy([]));
	}
}
