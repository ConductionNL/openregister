<?php

/**
 * IdentifierMatchAuditTest.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\IdentifierMatch
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/semantic-schema-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\IdentifierMatch;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PlacedAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\SemanticProvidersInterface;
use OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchAudit;
use OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchOptions;
use OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchReads;
use OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchService;
use OCA\OpenRegister\Service\Rbac\ExplicitReveal;
use OCA\OpenRegister\Service\Rbac\IdentifierMatchReveal;
use OCA\OpenRegister\Service\Rbac\RevealCollector;
use OCA\OpenRegister\Service\Rbac\RevealFlusher;
use OCA\OpenRegister\Service\Rbac\RevealRecording;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A match on a reveal-only identifier (a BSN) is answered only when it is logged as a reveal.
 *
 * Ruben's decision (5 Dec 2026): the seam may match a BSN as trusted server
 * code, never returns it, and writes every such match to the audit trail as a
 * reveal naming who asked, the calling app, the schema, when and whether it
 * matched. These tests run the real collector and flusher over a capturing trail.
 *
 * @spec openspec/specs/semantic-schema-references/spec.md
 */
#[CoversClass(IdentifierMatchAudit::class)]
#[CoversClass(IdentifierMatchReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\IdentifierMatchCaller::class)]
#[CoversClass(IdentifierMatchService::class)]
#[UsesClass(\OCA\OpenRegister\Service\IdentifierMatch\IdentifierQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AuditEntryRecorder::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\ExplicitReveal::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RevealCollector::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RevealFlusher::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\RevealRecording::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditEntry::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\PlacedAuditEntry::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\IdentifierMatch\IdentifierLookup::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchReads::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditActor::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\AuditChange::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Rbac\RevealScope::class)]
class IdentifierMatchAuditTest extends TestCase {

	private const REQUESTER = 'https://openregister.app/ns#Requester';

	private const BSN = '999993653';

	private const UUID = '11111111-2222-3333-4444-555555555555';

	/**
	 * The rows the trail was asked to write.
	 *
	 * @var list<PlacedAuditEntry>
	 */
	private array $written = [];

	/**
	 * Whether the trail refuses the write.
	 *
	 * @var bool
	 */
	private bool $trailFails = false;

	/**
	 * The object read.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface $objects;

	/**
	 * The service under test, over the real collector, flusher and ExplicitReveal.
	 *
	 * @var IdentifierMatchService
	 */
	private IdentifierMatchService $service;

	/**
	 * Wire the seam over a dossiq-like provider whose BSN is reveal-only.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$providers = $this->createMock(SemanticProvidersInterface::class);
		$providers->method('list')->willReturn(
			[
				[
					'uri' => self::REQUESTER,
					'register' => 3,
					'registerSlug' => 'dossiq',
					'schema' => 7,
					'schemaSlug' => 'brp-person',
					'appId' => 'dossiq',
					'available' => true,
				],
			]
		);
		$schema = new Schema();
		$schema->setProperties(
			[
				'citizenServiceNumber' => [
					'type' => 'string',
					'x-openregister-identifier' => 'bsn',
					'authorization' => ['audit' => true, 'reveal' => 'explicit'],
				],
				'name' => ['type' => 'string'],
			]
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($schemas);
		$this->objects = $this->createMock(ObjectOperationsInterface::class);

		$trail = $this->createMock(AuditEntryWriterInterface::class);
		$trail->method('writeAuditEntries')->willReturnCallback(
			function (array $entries): void {
				if ($this->trailFails === true) {
					throw new RuntimeException('audit table unavailable');
				}

				array_push($this->written, ...$entries);
			}
		);
		$collector = new RevealCollector();
		$flusher   = new RevealFlusher(recording: new RevealRecording(logger: new NullLogger(), reveals: $collector), trail: $trail);
		$user      = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('kcc-agent');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->service = new IdentifierMatchService(
			reads: new IdentifierMatchReads(providers: $providers, catalog: $catalog, objectService: $this->objects),
			logger: new NullLogger(),
			options: new IdentifierMatchOptions(explicitReveal: new ExplicitReveal(), audit: new IdentifierMatchAudit(collector: $collector, flusher: $flusher, userSession: $session, logger: new NullLogger()))
		);
	}//end setUp()

	/**
	 * A row carrying the BSN.
	 *
	 * @return ObjectEntity
	 */
	private static function row(): ObjectEntity {
		$row = new ObjectEntity();
		$row->setUuid(self::UUID);
		$row->setName('Anna de Vries');
		$row->setObject(['citizenServiceNumber' => self::BSN, 'name' => 'Anna de Vries']);
		return $row;
	}//end row()

	/**
	 * A BSN match writes one reveal row: who asked, the calling app, the schema, the row, matched; never the BSN.
	 *
	 * @return void
	 */
	public function testABsnMatchIsLoggedAsARevealWithoutTheNumber(): void {
		$this->objects->method('findAll')->willReturn([self::row()]);

		$matches = $this->service->findByIdentifier(identifier: 'bsn', value: self::BSN, kindUris: [self::REQUESTER], callingApp: 'pipelinq');

		$this->assertCount(1, $matches);
		$this->assertSame(self::UUID, $matches[0]['id']);
		$this->assertCount(1, $this->written);
		$row = $this->written[0];
		$this->assertSame(RevealCollector::ACTION, $row->entry->change->action);
		$this->assertSame('kcc-agent', $row->entry->actor->user);
		$this->assertSame(self::UUID, $row->entry->change->objectUuid);
		$this->assertSame(7, $row->schema);
		$this->assertSame(3, $row->register);
		$this->assertSame(
			['property' => 'citizenServiceNumber', 'identifierMatch' => 'bsn', 'callingApp' => 'pipelinq', 'matched' => 1],
			$row->entry->change->changed
		);
		$this->assertStringNotContainsString(self::BSN, (string) json_encode([$matches, $row->entry->change->changed, $row->entry->change->objectUuid]));
	}//end testABsnMatchIsLoggedAsARevealWithoutTheNumber()

	/**
	 * A BSN that matches nobody is logged too, as matched 0: the question itself was asked.
	 *
	 * @return void
	 */
	public function testABsnWithoutAMatchIsLoggedAsMatchedNone(): void {
		$this->objects->method('findAll')->willReturn([]);

		$matches = $this->service->findByIdentifier(identifier: 'bsn', value: self::BSN, kindUris: [self::REQUESTER], callingApp: 'pipelinq');

		$this->assertSame([], $matches);
		$this->assertCount(1, $this->written);
		$this->assertNull($this->written[0]->entry->change->objectUuid);
		$this->assertSame(0, $this->written[0]->entry->change->changed['matched']);
	}//end testABsnWithoutAMatchIsLoggedAsMatchedNone()

	/**
	 * Two matches in one request are two rows: each tells the calling app something again.
	 *
	 * @return void
	 */
	public function testEveryMatchIsItsOwnRow(): void {
		$this->objects->method('findAll')->willReturn([self::row()]);

		$this->service->findByIdentifier(identifier: 'bsn', value: self::BSN, kindUris: [self::REQUESTER], callingApp: 'pipelinq');
		$this->service->findByIdentifier(identifier: 'bsn', value: self::BSN, kindUris: [self::REQUESTER], callingApp: 'pipelinq');

		$this->assertCount(2, $this->written);
	}//end testEveryMatchIsItsOwnRow()

	/**
	 * When the row cannot be written, the match is not answered (fail closed).
	 *
	 * @return void
	 */
	public function testAMatchThatCannotBeLoggedAnswersNoMatch(): void {
		$this->trailFails = true;
		$this->objects->method('findAll')->willReturn([self::row()]);

		$matches = $this->service->findByIdentifier(identifier: 'bsn', value: self::BSN, kindUris: [self::REQUESTER], callingApp: 'pipelinq');

		$this->assertSame([], $matches);
	}//end testAMatchThatCannotBeLoggedAnswersNoMatch()

	/**
	 * Without the audit, a reveal-only identifier is not searched at all.
	 *
	 * @return void
	 */
	public function testWithoutTheAuditARevealOnlyIdentifierIsNotRead(): void {
		$providers = $this->createMock(SemanticProvidersInterface::class);
		$providers->method('list')->willReturn(
			[['uri' => self::REQUESTER, 'register' => 3, 'schema' => 7, 'appId' => 'dossiq', 'available' => true]]
		);
		$schema = new Schema();
		$schema->setProperties(
			['citizenServiceNumber' => ['type' => 'string', 'x-openregister-identifier' => 'bsn', 'authorization' => ['reveal' => 'explicit']]]
		);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($schemas);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('findAll');
		$service = new IdentifierMatchService(
			reads: new IdentifierMatchReads(providers: $providers, catalog: $catalog, objectService: $objects),
			logger: new NullLogger(),
			options: new IdentifierMatchOptions(explicitReveal: new ExplicitReveal())
		);

		$this->assertSame([], $service->findByIdentifier(identifier: 'bsn', value: self::BSN, kindUris: [self::REQUESTER]));
	}//end testWithoutTheAuditARevealOnlyIdentifierIsNotRead()
}//end class
