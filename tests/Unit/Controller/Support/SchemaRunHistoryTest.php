<?php

/**
 * SchemaRunHistory unit tests
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\RequestIntParam;
use OCA\OpenRegister\Controller\Support\RetentionPlatform;
use OCA\OpenRegister\Controller\Support\SchemaMigrationDomain;
use OCA\OpenRegister\Controller\Support\SchemaMigrationMappers;
use OCA\OpenRegister\Controller\Support\SchemaMigrationRuns;
use OCA\OpenRegister\Controller\Support\SchemaRunHistory;
use OCA\OpenRegister\Db\SchemaChangelogMapper;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Db\SchemaRunEntryMapper;
use OCA\OpenRegister\Db\SchemaRunMapper;
use OCA\OpenRegister\Service\Schema\SchemaMigrationService;
use OCA\OpenRegister\Service\Schema\SchemaObjectReader;
use OCA\OpenRegister\Service\Schema\SchemaRevalidationService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\BackgroundJob\IJobList;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(SchemaRunHistory::class)]
#[UsesClass(RequestIntParam::class)]
#[UsesClass(RetentionPlatform::class)]
#[UsesClass(SchemaMigrationDomain::class)]
#[UsesClass(SchemaMigrationMappers::class)]
#[UsesClass(SchemaMigrationRuns::class)]
#[UsesClass(\OCA\OpenRegister\Db\OutcomeFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\QueryPage::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class SchemaRunHistoryTest extends TestCase {

	private SchemaChangelogMapper&MockObject $changelog;

	private SchemaRunMapper&MockObject $runMapper;

	private SchemaRunHistory $history;

	protected function setUp(): void {
		$this->changelog = $this->createMock(SchemaChangelogMapper::class);
		$this->runMapper = $this->createMock(SchemaRunMapper::class);

		$mappers = new SchemaMigrationMappers($this->createMock(SchemaMapperInterface::class), $this->changelog, $this->runMapper, $this->createMock(SchemaRunEntryMapper::class));
		$runs    = new SchemaMigrationRuns(
			mappers: $mappers,
			domain: new SchemaMigrationDomain($this->createMock(SchemaRevalidationService::class), $this->createMock(SchemaMigrationService::class), $this->createMock(SchemaObjectReader::class), null),
			platform: new RetentionPlatform(jobList: $this->createMock(IJobList::class), userSession: $this->createMock(IUserSession::class), logger: new NullLogger())
		);

		$this->history = new SchemaRunHistory(mappers: $mappers, runs: $runs);
	}//end setUp()

	public function testTheChangelogIsListedUnderResults(): void {
		$entry = new class () {
			public function jsonSerialize(): array {
				return ['id' => 1];
			}
		};
		$this->changelog->expects($this->once())->method('findBySchema')->with(3)->willReturn([$entry]);

		$result = $this->history->changelog(id: 3, request: $this->createMock(IRequest::class));

		$this->assertSame(['results' => [['id' => 1]]], $result->getData());
	}//end testTheChangelogIsListedUnderResults()

	public function testTheRunsOfASchemaAreListedUnderResults(): void {
		$this->runMapper->expects($this->once())->method('findBySchema')->with(3)->willReturn([]);

		$result = $this->history->runs(id: 3, request: $this->createMock(IRequest::class));

		$this->assertSame(['results' => []], $result->getData());
	}//end testTheRunsOfASchemaAreListedUnderResults()

	public function testAMissingRunIsRefusedBeforeAnyEntryIsRead(): void {
		$this->runMapper->method('find')->willThrowException(new DoesNotExistException('gone'));
		$request = $this->createMock(IRequest::class);
		$request->expects($this->never())->method('getParam');

		$result = $this->history->run(id: 3, run: 9, request: $request);

		$this->assertSame(404, $result->getStatus());
		$this->assertSame(['error' => 'Run not found'], $result->getData());
	}//end testAMissingRunIsRefusedBeforeAnyEntryIsRead()
}//end class
