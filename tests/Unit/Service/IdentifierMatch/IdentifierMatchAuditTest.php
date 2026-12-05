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
 * @spec openspec/changes/identifier-match-seam/specs/semantic-schema-references/spec.md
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
use OCA\OpenRegister\Service\IdentifierMatch\IdentifierMatchService;
use OCA\OpenRegister\Service\Rbac\ExplicitReveal;
use OCA\OpenRegister\Service\Rbac\IdentifierMatchReveal;
use OCA\OpenRegister\Service\Rbac\RevealCollector;
use OCA\OpenRegister\Service\Rbac\RevealFlusher;
use OCA\OpenRegister\Service\Rbac\RevealRecording;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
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
 * @spec openspec/changes/identifier-match-seam/specs/semantic-schema-references/spec.md
 */
#[CoversClass(IdentifierMatchAudit::class)]
#[CoversClass(IdentifierMatchReveal::class)]
#[CoversClass(IdentifierMatchService::class)]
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
		$providers = $this->createMock(originalClassName: SemanticProvidersInterface::class);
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
		$schemas = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);
		$catalog = $this->createMock(originalClassName: SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($schemas);
		$this->objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);

		$trail = $this->createMock(originalClassName: AuditEntryWriterInterface::class);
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
		$user      = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('kcc-agent');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->service = new IdentifierMatchService(
			providers: $providers,
			catalog: $catalog,
			objectService: $this->objects,
			logger: new NullLogger(),
			explicitReveal: new ExplicitReveal(),
			audit: new IdentifierMatchAudit(collector: $collector, flusher: $flusher, userSession: $session, logger: new NullLogger())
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

		$this->assertCount(expectedCount: 1, haystack: $matches);
		$this->assertSame(expected: self::UUID, actual: $matches[0]['id']);
		$this->assertCount(expectedCount: 1, haystack: $this->written);
		$row = $this->written[0];
		$this->assertSame(expected: RevealCollector::ACTION, actual: $row->entry->action);
		$this->assertSame(expected: 'kcc-agent', actual: $row->entry->user);
		$this->assertSame(expected: self::UUID, actual: $row->entry->objectUuid);
		$this->assertSame(expected: 7, actual: $row->schema);
		$this->assertSame(expected: 3, actual: $row->register);
		$this->assertSame(
			expected: ['property' => 'citizenServiceNumber', 'identifierMatch' => 'bsn', 'callingApp' => 'pipelinq', 'matched' => 1],
			actual: $row->entry->changed
		);
		$this->assertStringNotContainsString(needle: self::BSN, haystack: (string) json_encode([$matches, $row->entry->changed, $row->entry->objectUuid]));
	}//end testABsnMatchIsLoggedAsARevealWithoutTheNumber()

	/**
	 * A BSN that matches nobody is logged too, as matched 0: the question itself was asked.
	 *
	 * @return void
	 */
	public function testABsnWithoutAMatchIsLoggedAsMatchedNone(): void {
		$this->objects->method('findAll')->willReturn([]);

		$matches = $this->service->findByIdentifier(identifier: 'bsn', value: self::BSN, kindUris: [self::REQUESTER], callingApp: 'pipelinq');

		$this->assertSame(expected: [], actual: $matches);
		$this->assertCount(expectedCount: 1, haystack: $this->written);
		$this->assertNull(actual: $this->written[0]->entry->objectUuid);
		$this->assertSame(expected: 0, actual: $this->written[0]->entry->changed['matched']);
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

		$this->assertCount(expectedCount: 2, haystack: $this->written);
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

		$this->assertSame(expected: [], actual: $matches);
	}//end testAMatchThatCannotBeLoggedAnswersNoMatch()

	/**
	 * Without the audit, a reveal-only identifier is not searched at all.
	 *
	 * @return void
	 */
	public function testWithoutTheAuditARevealOnlyIdentifierIsNotRead(): void {
		$providers = $this->createMock(originalClassName: SemanticProvidersInterface::class);
		$providers->method('list')->willReturn(
			[['uri' => self::REQUESTER, 'register' => 3, 'schema' => 7, 'appId' => 'dossiq', 'available' => true]]
		);
		$schema = new Schema();
		$schema->setProperties(
			['citizenServiceNumber' => ['type' => 'string', 'x-openregister-identifier' => 'bsn', 'authorization' => ['reveal' => 'explicit']]]
		);
		$schemas = $this->createMock(originalClassName: SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);
		$catalog = $this->createMock(originalClassName: SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($schemas);
		$objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$objects->expects($this->never())->method('findAll');
		$service = new IdentifierMatchService(
			providers: $providers,
			catalog: $catalog,
			objectService: $objects,
			logger: new NullLogger(),
			explicitReveal: new ExplicitReveal()
		);

		$this->assertSame(expected: [], actual: $service->findByIdentifier(identifier: 'bsn', value: self::BSN, kindUris: [self::REQUESTER]));
	}//end testWithoutTheAuditARevealOnlyIdentifierIsNotRead()
}//end class
