<?php

/**
 * Direct calls of lib/Service public methods no test called by name: ObjectSlugBatch::decide and ActingAgentContext::active.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeZone;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Audit\ActingAgentContext;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugBatch;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugScope;
use OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject\BuildsObjectSlugHandler;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The batch is asked directly, not through ObjectSlugHandler::decideBatch; the agent context's static
 * read is asked outside, inside and after nested frames.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
final class ServiceTailDirectTest extends TestCase {
	use BuildsObjectSlugHandler;

	private const UUID_A = '00000000-0000-0000-0000-00000000000a';

	private const UUID_B = '00000000-0000-0000-0000-00000000000b';

	private const UUID_C = '00000000-0000-0000-0000-00000000000c';

	/**
	 * The slug state double.
	 *
	 * @var MagicMapper&MockObject
	 */
	private MagicMapper&MockObject $magicMapper;

	/**
	 * Warnings logged during the test.
	 *
	 * @var list<string>
	 */
	private array $warnings = [];

	/**
	 * The batch under test, over a real ObjectSlugHandler.
	 *
	 * @var ObjectSlugBatch
	 */
	private ObjectSlugBatch $batch;

	/**
	 * Register 7 and schema `convenanten` with slugs from `title`.
	 *
	 * @var ObjectSlugScope
	 */
	private ObjectSlugScope $scope;

	/**
	 * Build the batch over a real handler whose database and logger are doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->magicMapper = $this->createMock(MagicMapper::class);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function ($message): void {
				$this->warnings[] = (string) $message;
			}
		);

		$register = new Register();
		$register->setId(7);
		$register->setSlug('woo');
		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('find')->willReturn($register);

		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('now')->willReturn(new DateTimeImmutable('2026-10-22 12:00:00', new DateTimeZone('UTC')));

		$handler = $this->buildSlugHandler(
			magicMapper: $this->magicMapper,
			hydrator: new MetadataHydrationHandler(
				logger: $this->createMock(LoggerInterface::class),
				cacheHandler: $this->createMock(CacheHandler::class)
			),
			registerMapper: $registerMapper,
			logger: $logger,
			timeFactory: $clock
		);
		$this->batch = new ObjectSlugBatch(handler: $handler);

		$schema = new Schema();
		$schema->setId(11);
		$schema->setSlug('convenanten');
		$schema->setProperties(['title' => ['type' => 'string']]);
		$schema->setConfiguration(['objectSlugField' => 'title']);
		$this->scope = new ObjectSlugScope(register: $register, schema: $schema);
	}//end setUp()

	/**
	 * In batch order: a stored slug stays, a free one is taken, a second row wanting it gets none.
	 *
	 * @return void
	 */
	public function testDecideKeepsStoredSlugsAndGivesAFreeSlugToTheFirstRowOnly(): void {
		$this->magicMapper->method('findSlugState')->willReturn(
			['holders' => [], 'stored' => [self::UUID_A => 'kept']]
		);

		$decisions = $this->batch->decide(
			rows: [
				'a' => ['uuid' => self::UUID_A, 'clientSlug' => null, 'data' => ['title' => 'Renamed']],
				'b' => ['uuid' => self::UUID_B, 'clientSlug' => null, 'data' => ['title' => 'Bulk Item']],
				'c' => ['uuid' => self::UUID_C, 'clientSlug' => null, 'data' => ['title' => 'Bulk Item']],
			],
			scope: $this->scope
		);

		$this->assertSame(['a' => 'kept', 'b' => 'bulk-item', 'c' => null], $decisions);
		$this->assertCount(1, $this->warnings, 'only the losing row is logged');
		$this->assertStringContainsString(self::UUID_C, $this->warnings[0]);
	}//end testDecideKeepsStoredSlugsAndGivesAFreeSlugToTheFirstRowOnly()

	/**
	 * A row with no candidate (empty source field, no client slug) and no stored slug decides nothing.
	 *
	 * @return void
	 */
	public function testDecideLeavesARowWithoutACandidateWithoutSlug(): void {
		$this->magicMapper->method('findSlugState')->willReturn(['holders' => [], 'stored' => []]);

		$decisions = $this->batch->decide(
			rows: [0 => ['uuid' => '', 'clientSlug' => null, 'data' => ['title' => '']]],
			scope: $this->scope
		);

		$this->assertSame([0 => null], $decisions);
		$this->assertSame([], $this->warnings);
	}//end testDecideLeavesARowWithoutACandidateWithoutSlug()

	/**
	 * fold() is the case- and space-insensitive key the batch compares slugs by.
	 *
	 * @return void
	 */
	public function testFoldLowersAndTrims(): void {
		$this->assertSame('bulk-item', $this->batch->fold(slug: '  Bulk-ITEM '));
	}//end testFoldLowersAndTrims()

	/**
	 * active() is null outside a frame, the innermost agent inside nested frames, and unwinds after.
	 *
	 * @return void
	 */
	public function testActiveNamesTheInnermostAgentAndUnwinds(): void {
		$context = new ActingAgentContext();
		$this->assertNull(ActingAgentContext::active());

		$seen = $context->run(
			agentId: 'outer',
			operation: function () use ($context): array {
				$inner = $context->run(agentId: ' inner ', operation: static fn (): ?string => ActingAgentContext::active());
				return [$inner, ActingAgentContext::active()];
			}
		);

		$this->assertSame(['inner', 'outer'], $seen);
		$this->assertNull(ActingAgentContext::active());
	}//end testActiveNamesTheInnermostAgentAndUnwinds()

	/**
	 * A failing operation still closes its frame.
	 *
	 * @return void
	 */
	public function testActiveUnwindsAfterAFailingOperation(): void {
		$context = new ActingAgentContext();
		try {
			$context->run(
				agentId: 'agent-1',
				operation: static function (): void {
					throw new RuntimeException('refused');
				}
			);
			$this->fail('the operation threw');
		} catch (RuntimeException $e) {
			$this->assertSame('refused', $e->getMessage());
		}

		$this->assertNull(ActingAgentContext::active());
	}//end testActiveUnwindsAfterAFailingOperation()
}//end class
