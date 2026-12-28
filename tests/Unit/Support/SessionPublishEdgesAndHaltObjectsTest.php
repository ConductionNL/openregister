<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: OfficeSession::frameAction (the
 * WOPISrc separator for every urlsrc shape), RepoFilesPublish (new-repository
 * copy, destination), VocabularyConceptEdges (inverse edges, unknown uris
 * dropped, duplicates collapsed), FlowStreamHalt (because, releaseFor) and
 * GetObjectSources::refusesRead.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Files\Service\File\OfficeSession;
use OCA\OpenRegister\Files\Service\File\OfficeSessionToken;
use OCA\OpenRegister\Service\Config\BrokeredPublishTarget;
use OCA\OpenRegister\Service\Config\ConfigPublishTarget;
use OCA\OpenRegister\Service\Config\RepoCommitFiles;
use OCA\OpenRegister\Service\Config\RepoFilesPublish;
use OCA\OpenRegister\Service\Flow\FlowStreamHalt;
use OCA\OpenRegister\Service\Object\GetObjectSources;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use OCA\OpenRegister\Service\VocabularyConceptEdges;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Files\Service\File\OfficeSession
 * @covers \OCA\OpenRegister\Service\Config\RepoFilesPublish
 * @covers \OCA\OpenRegister\Service\VocabularyConceptEdges
 * @covers \OCA\OpenRegister\Service\Flow\FlowStreamHalt
 * @covers \OCA\OpenRegister\Service\Object\GetObjectSources
 * @uses \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Files\Service\File\OfficeSessionToken
 * @uses \OCA\OpenRegister\Service\Flow\FlowStreamRelease
 * @uses \OCA\OpenRegister\Service\Config\BrokerIdentity
 * @uses \OCA\OpenRegister\Service\Config\BrokeredPublishTarget
 * @uses \OCA\OpenRegister\Service\Config\ConfigPublishTarget
 * @uses \OCA\OpenRegister\Service\Object\PermissionAsk
 */
final class SessionPublishEdgesAndHaltObjectsTest extends TestCase {

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function urlSources(): array {
		return [
			'no query'            => ['https://office.example.org/edit', 'https://office.example.org/edit?WOPISrc='],
			'open query'          => ['https://office.example.org/edit?', 'https://office.example.org/edit?WOPISrc='],
			'query with a param'  => ['https://office.example.org/edit?lang=nl', 'https://office.example.org/edit?lang=nl&WOPISrc='],
			'query ending in amp' => ['https://office.example.org/edit?lang=nl&', 'https://office.example.org/edit?lang=nl&WOPISrc='],
		];
	}//end urlSources()

	#[DataProvider('urlSources')]
	public function testFrameActionSeparator(string $urlSrc, string $prefix): void {
		$session = new OfficeSession($urlSrc, 'https://cloud.example.org/wopi/files/12', new OfficeSessionToken('tok', 600, true));

		$this->assertSame($prefix . 'https%3A%2F%2Fcloud.example.org%2Fwopi%2Ffiles%2F12', $session->frameAction());
	}//end testFrameActionSeparator()

	public function testOfficeSessionToArray(): void {
		$session = new OfficeSession('https://o.example.org/e', 'w', new OfficeSessionToken('tok', 600, false));

		$this->assertSame(
			[
				'urlSrc' => 'https://o.example.org/e',
				'wopiSrc' => 'w',
				'frameAction' => 'https://o.example.org/e?WOPISrc=w',
				'token' => 'tok',
				'tokenTtl' => 600,
				'readOnly' => false,
			],
			$session->toArray()
		);
	}//end testOfficeSessionToArray()

	public function testRepoFilesPublishNewRepositoryCopyAndDestination(): void {
		$target  = new ConfigPublishTarget(repo: 'acme/config', path: 'register.json');
		$publish = new RepoFilesPublish(
			destination: new BrokeredPublishTarget(target: $target, credentialId: 'cred-1'),
			commit: new RepoCommitFiles(files: ['a.json' => '{}'], message: 'Publish')
		);

		$only   = $publish->onlyIntoANewRepository();
		$topics = $only->withTopics(topics: ['hermiq-skill-bundle']);

		$this->assertFalse($publish->requiresNewRepository());
		$this->assertTrue($only->requiresNewRepository());
		$this->assertTrue($topics->requiresNewRepository());
		$this->assertSame(['a.json' => '{}'], $only->commit->files);
		$this->assertSame('Publish', $only->commit->message);
		$this->assertSame([], $only->topics());
		$this->assertSame(['hermiq-skill-bundle'], $topics->topics());

		$destination = $only->destination();
		$this->assertSame($target, $destination->target);
		$this->assertSame('cred-1', $destination->credentialId);
	}//end testRepoFilesPublishNewRepositoryCopyAndDestination()

	public function testVocabularyConceptEdgesAddsInverses(): void {
		$edges = new VocabularyConceptEdges(['urn:a' => 'A', 'urn:b' => 'B', 'urn:c' => 'C']);

		$edges->add('A', ['broader' => ['urn:b', 'urn:unknown'], 'narrower' => [], 'related' => ['urn:c']]);
		$edges->add('C', ['broader' => [], 'narrower' => [], 'related' => ['urn:a']]);

		$this->assertSame(['broader' => ['B'], 'narrower' => [], 'related' => ['C']], $edges->relationsOf('A'));
		$this->assertSame(['broader' => [], 'narrower' => ['A'], 'related' => []], $edges->relationsOf('B'));
		$this->assertSame(['broader' => [], 'narrower' => [], 'related' => ['A']], $edges->relationsOf('C'));
		$this->assertSame(['broader' => [], 'narrower' => [], 'related' => []], $edges->relationsOf('Z'));
	}//end testVocabularyConceptEdgesAddsInverses()

	public function testFlowStreamHaltReasonAndRelease(): void {
		$halt   = new FlowStreamHalt(streamId: 's-1', claimed: ['p1' => 2], enabled: false);
		$reason = $halt->because('paused by admin');

		$this->assertNull($halt->reason());
		$this->assertSame('paused by admin', $reason->reason());

		$release = $reason->releaseFor('anna');
		$this->assertSame(['p1' => 2], $release->claimedPlaces);
		$this->assertSame('anna', $release->owner);
		$this->assertFalse($release->enabled);
	}//end testFlowStreamHaltReasonAndRelease()

	public function testRefusesReadAsksForReadAsTheObjectOwner(): void {
		$schema = new Schema();
		$object = new ObjectEntity();
		$object->setOwner('anna');
		$object->setRegister('5');

		$permissions = $this->createMock(PermissionCheckInterface::class);
		$permissions->expects($this->exactly(2))->method('hasPermission')
			->with(
				$this->callback(
					static fn (PermissionAsk $ask): bool => $ask->schema === $schema
						&& $ask->action === 'read'
						&& $ask->userId === null
						&& $ask->objectOwner === 'anna'
						&& $ask->object === $object
						&& $ask->register === '5'
				),
				true
			)
			->willReturnOnConsecutiveCalls(false, true);

		$sources = new GetObjectSources(
			$this->createStub(ObjectSourceRegistry::class),
			$this->createStub(LoggerInterface::class),
			$permissions
		);

		$this->assertTrue($sources->refusesRead($schema, $object));
		$this->assertFalse($sources->refusesRead($schema, $object));
	}//end testRefusesReadAsksForReadAsTheObjectOwner()

	public function testRefusesReadWithoutAPermissionCheckIsOpen(): void {
		$sources = new GetObjectSources($this->createStub(ObjectSourceRegistry::class), $this->createStub(LoggerInterface::class));

		$this->assertFalse($sources->refusesRead(new Schema(), new ObjectEntity()));
	}//end testRefusesReadWithoutAPermissionCheckIsOpen()
}//end class
