<?php

/**
 * OriginalCustodyStatementTest
 *
 * OriginalCustodyService::statement for a file with a custody row: the row's
 * original, copy, retention, deletion date, status and reason are stated.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use DateTime;
use OCA\OpenRegister\Db\OriginalCustody;
use OCA\OpenRegister\Db\OriginalCustodyMapper;
use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;
use OCA\OpenRegister\Service\Anonymisation\OriginalCustodyFiles;
use OCA\OpenRegister\Service\Anonymisation\OriginalCustodyService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The custody statement of a file reads its latest custody row.
 */
class OriginalCustodyStatementTest extends TestCase {

	/**
	 * A file with a custody row is stated from that row; a file id the root no longer finds is null.
	 *
	 * @return void
	 */
	public function testAFileWithACustodyRowIsStatedFromTheRow(): void {
		$row = new OriginalCustody();
		$row->setOriginalFileId(11);
		$row->setCopyFileId(12);
		$row->setRetention('P30D');
		$row->setDeleteAfter(new DateTime('2026-12-14 12:00:00'));
		$row->setStatus(OriginalCustody::STATUS_SCHEDULED);

		$custody = $this->createMock(OriginalCustodyMapper::class);
		$custody->method('findLatestForFile')->with(12)->willReturn($row);

		$copy = $this->createMock(File::class);
		$copy->method('getId')->willReturn(12);
		$copy->method('getPath')->willReturn('/alice/files/report-geanonimiseerd.pdf');

		$root = $this->createMock(IRootFolder::class);
		$root->method('getById')->willReturnCallback(static fn (int $id): array => ($id === 12 ? [$copy] : []));

		$service = new OriginalCustodyService(
			$custody,
			$this->createMock(RedactionSettingsInterface::class),
			new OriginalCustodyFiles($root, new NullLogger()),
			$this->createMock(ITimeFactory::class)
		);

		$this->assertSame(
			[
				'original' => null,
				'redactedCopy' => ['fileId' => 12, 'path' => '/alice/files/report-geanonimiseerd.pdf'],
				'retention' => 'P30D',
				'deletionDate' => '2026-12-14',
				'status' => OriginalCustody::STATUS_SCHEDULED,
				'heldBecause' => null,
			],
			$service->statement($copy)
		);
	}//end testAFileWithACustodyRowIsStatedFromTheRow()
}//end class
