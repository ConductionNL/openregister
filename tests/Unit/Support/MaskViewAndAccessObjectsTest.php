<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: MetadataMask (substitutions,
 * empty needles skipped, unmaskable fields reported only by an active
 * mask), ChunkAsVectorSource, ViewFormatting (presentation default,
 * managedBy, the first configuration listing a view), ObjectMetadataFields
 * (the leading fields, the owner hidden from an anonymous caller) and
 * CallerFileAccess (read scope first, else the caller's own folder;
 * change needs a signed-in caller and an updateable file).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Files\BackgroundJob\ChunkAsVectorSource;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Service\File\CallerFileAccess;
use OCA\OpenRegister\Files\Service\File\FileReadScope;
use OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask;
use OCA\OpenRegister\Search\Db\ViewFormatting;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\ObjectMetadataFields;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\Sanitizer\MetadataMask::class)]
#[CoversClass(\OCA\OpenRegister\Files\BackgroundJob\ChunkAsVectorSource::class)]
#[CoversClass(\OCA\OpenRegister\Search\Db\ViewFormatting::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\ObjectMetadataFields::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\CallerFileAccess::class)]
#[UsesClass(\OCA\OpenRegister\Db\Configuration::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\Chunk::class)]
final class MaskViewAndAccessObjectsTest extends TestCase {

	public function testAMaskSubstitutesLongestFirstAndSkipsEmptyNeedles(): void {
		$mask = new MetadataMask(['Jan' => '[A]', 'Jan Jansen' => '[B]', '' => 'X', 7 => '[N]']);

		$this->assertTrue($mask->isActive());
		$this->assertSame('Auteur: [B], [A], nr [N]', $mask->apply('Auteur: Jan Jansen, Jan, nr 7'));
		$this->assertSame('ongewijzigd', (new MetadataMask())->apply('ongewijzigd'));
		$this->assertSame('ongewijzigd', (new MetadataMask(['' => 'X']))->apply('ongewijzigd'));
	}

	public function testUnmaskableFieldsAreReportedByAnActiveMaskOnly(): void {
		$mask = new MetadataMask(['Jan' => '[A]']);
		$this->assertSame([], $mask->reported());

		$mask->noteUnmaskable('xmp:CreatorTool', 'binary');
		$mask->noteUnmaskable('custom:1', 'encrypted');
		$expected = [['field' => 'xmp:CreatorTool', 'reason' => 'binary'], ['field' => 'custom:1', 'reason' => 'encrypted']];
		$this->assertSame($expected, $mask->unmaskable());
		$this->assertSame($expected, $mask->reported());

		$none = MetadataMask::none();
		$none->noteUnmaskable('x', 'y');
		$this->assertFalse($none->isActive());
		$this->assertNull($none->reported());
		$this->assertSame([['field' => 'x', 'reason' => 'y']], $none->unmaskable());
		$this->assertSame('Jan', $none->apply('Jan'));
	}

	public function testAChunkReadsAsAVectorSource(): void {
		$chunk = new Chunk();
		$chunk->setSourceType('file');
		$chunk->setSourceId(12);
		$chunk->setChunkIndex(3);
		$chunk->setTextContent('tekst');
		$chunk->setStartOffset(100);
		$chunk->setEndOffset(150);
		$source = new ChunkAsVectorSource($chunk, 9);

		$this->assertSame(
			['file', 12, 3, 'tekst', 100, 150, 9],
			[$source->sourceType(), $source->sourceId(), $source->chunkIndex(), $source->text(), $source->startOffset(), $source->endOffset(), $source->totalChunks()]
		);
	}

	public function testAViewPresentationDefaultsToATable(): void {
		$this->assertSame(['viewType' => 'table'], ViewFormatting::presentation(null));
		$this->assertSame(['viewType' => 'table'], ViewFormatting::presentation('cards'));
		$this->assertSame(['columns' => ['a'], 'viewType' => 'table'], ViewFormatting::presentation(['columns' => ['a'], 'viewType' => '']));
		$this->assertSame(['viewType' => 'cards'], ViewFormatting::presentation(['viewType' => 'cards']));
	}

	public function testManagedByAndTheFirstListingConfiguration(): void {
		$this->assertNull(ViewFormatting::managedBy(null));

		$first = new Configuration();
		$first->setId(3);
		$first->setUuid('c-3');
		$first->setTitle('Basis');
		$first->setViews([10]);
		$second = new Configuration();
		$second->setViews([10, 11]);

		$this->assertSame(['id' => 3, 'uuid' => 'c-3', 'title' => 'Basis'], ViewFormatting::managedBy($first));
		$this->assertSame($first, ViewFormatting::managing(10, [$first, $second]));
		$this->assertSame($second, ViewFormatting::managing(11, [$first, $second]));
		$this->assertNull(ViewFormatting::managing(12, [$first, $second]));
		$this->assertNull(ViewFormatting::managing(10, []));
		$this->assertNull(ViewFormatting::managing(null, [$first]));
	}

	private function metadataFields(?IUser $user): ObjectMetadataFields {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		return new ObjectMetadataFields(['UUID' => Type::id(), 'DateTime' => Type::string(), 'JSON' => Type::string()], $session);
	}

	public function testTheLeadingMetadataFields(): void {
		$audit = new ObjectType(['name' => 'AuditTrail', 'fields' => ['id' => Type::int()]]);
		$fields = $this->metadataFields(null)->leading($audit);

		$this->assertSame(['_uuid', '_register', '_schema', '_created', '_updated', '_owner', '_auditTrail'], array_keys($fields));
		$this->assertSame(Type::id(), $fields['_uuid']['type']);
		$this->assertSame(10, $fields['_auditTrail']['args']['last']['defaultValue']);
		$this->assertNull(($fields['_auditTrail']['resolve'])());
		$this->assertSame(Type::string(), $this->metadataFields(null)->usedBy()['type']);
	}

	public function testTheOwnerIsHiddenFromAnAnonymousCaller(): void {
		$audit = new ObjectType(['name' => 'AuditTrail', 'fields' => ['id' => Type::int()]]);

		$anonymous = $this->metadataFields(null)->leading($audit)['_owner']['resolve'];
		$this->assertNull($anonymous(['_owner' => 'jan']));

		$signedIn = $this->metadataFields($this->createMock(IUser::class))->leading($audit)['_owner']['resolve'];
		$this->assertSame('jan', $signedIn(['_owner' => 'jan']));
		$this->assertNull($signedIn([]));
	}

	private function access(?FileReadScope $scope, ?IUser $user, array $nodes): CallerFileAccess {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->willReturn($nodes);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($folder);
		return new CallerFileAccess($scope, $session, $root);
	}

	private function user(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('jan');
		return $user;
	}

	public function testTheReadScopeDecidesFirst(): void {
		$scope = $this->createMock(FileReadScope::class);
		$scope->method('mayReadFile')->willReturnCallback(static fn (int $id): bool => $id === 5);

		$this->assertTrue($this->access($scope, null, [])->mayOpen(5));
		$this->assertFalse($this->access($scope, $this->user(), [$this->createMock(File::class)])->mayOpen(6));
	}

	public function testWithoutAReadScopeTheCallerFolderDecides(): void {
		$this->assertFalse($this->access(null, null, [$this->createMock(File::class)])->mayOpen(5));
		$this->assertFalse($this->access(null, $this->user(), [])->mayOpen(5));
		$this->assertTrue($this->access(null, $this->user(), [$this->createMock(File::class)])->mayOpen(5));
	}

	public function testChangingNeedsASignedInCallerAndAnUpdateableFile(): void {
		$updateable = $this->createMock(File::class);
		$updateable->method('isUpdateable')->willReturn(true);
		$readOnly = $this->createMock(File::class);
		$readOnly->method('isUpdateable')->willReturn(false);
		$folder = $this->createMock(Folder::class);
		$folder->method('isUpdateable')->willReturn(true);

		$this->assertFalse($this->access(null, null, [$updateable])->mayChange(5));
		$this->assertTrue($this->access(null, $this->user(), [$updateable])->mayChange(5));
		$this->assertFalse($this->access(null, $this->user(), [$readOnly])->mayChange(5));
		$this->assertFalse($this->access(null, $this->user(), [$folder])->mayChange(5));
		$this->assertFalse($this->access(null, $this->user(), [])->mayChange(5));
	}

	public function testAddingBesideWithoutAnObjectScope(): void {
		$this->assertFalse($this->access(null, null, [])->objectAllowsAddingBeside(5));
		$this->assertTrue($this->access(null, $this->user(), [])->objectAllowsAddingBeside(5));
	}
}
