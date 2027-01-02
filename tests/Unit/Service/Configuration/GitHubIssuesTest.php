<?php

/**
 * GitHubIssues unit tests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSelection;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSubmission;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueText;
use OCA\OpenRegister\Service\Configuration\GitHubIssueCreator;
use OCA\OpenRegister\Service\Configuration\GitHubIssueReader;
use OCA\OpenRegister\Service\Configuration\GitHubIssues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Listing goes to the reader and filing goes to the creator, each with the
 * values it was given and returning what that part returned.
 */
#[CoversClass(GitHubIssues::class)]
#[UsesClass(GitHubIssueSelection::class)]
#[UsesClass(GitHubIssueSubmission::class)]
#[UsesClass(GitHubIssueText::class)]
final class GitHubIssuesTest extends TestCase {

	/**
	 * Listing asks the reader with the same selection and never the creator.
	 *
	 * @return void
	 */
	public function testListingIsTheReadersAnswer(): void {
		$selection = new GitHubIssueSelection(owner: 'ConductionNL', repo: 'openregister', state: 'closed');
		$reader    = $this->createMock(GitHubIssueReader::class);
		$creator   = $this->createMock(GitHubIssueCreator::class);
		$reader->expects($this->once())->method('listIssues')->with($selection)->willReturn(['items' => [['number' => 7]]]);
		$creator->expects($this->never())->method('createIssue');

		$issues = new GitHubIssues(reader: $reader, creator: $creator);

		$this->assertSame(['items' => [['number' => 7]]], $issues->listIssues(selection: $selection));
	}//end testListingIsTheReadersAnswer()

	/**
	 * Filing asks the creator with the same submission and text and never the reader.
	 *
	 * @return void
	 */
	public function testFilingIsTheCreatorsAnswer(): void {
		$submission = new GitHubIssueSubmission(owner: 'ConductionNL', repo: 'openregister', userId: 'alice', specRef: null);
		$text       = new GitHubIssueText(title: 'A title', body: 'A body');
		$created    = ['number' => 12, 'html_url' => 'https://github.com/ConductionNL/openregister/issues/12', 'state' => 'open', 'used_server_pat' => false];
		$reader     = $this->createMock(GitHubIssueReader::class);
		$creator    = $this->createMock(GitHubIssueCreator::class);
		$reader->expects($this->never())->method('listIssues');
		$creator->expects($this->once())->method('createIssue')->with($submission, $text)->willReturn($created);

		$issues = new GitHubIssues(reader: $reader, creator: $creator);

		$this->assertSame($created, $issues->createIssue(submission: $submission, text: $text));
	}//end testFilingIsTheCreatorsAnswer()
}//end class
