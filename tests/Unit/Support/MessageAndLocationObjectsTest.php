<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: GitHubFileLocation (repo path,
 * encoded path, raw URL with empty segments skipped and `..` or control
 * characters refused), GitHubIssueSubmission (slug, issues URL),
 * ObjectStateMarker (archived, frozen and preserved sentences, unknown user
 * and date when the marker lacks them) and SizeTally.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Exception\ObjectStateMarker;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation;
use OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSubmission;
use OCA\OpenRegister\Search\Service\SizeTally;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Value\GitHubFileLocation::class)]
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Value\GitHubIssueSubmission::class)]
#[CoversClass(\OCA\OpenRegister\Exception\ObjectStateMarker::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\SizeTally::class)]
final class MessageAndLocationObjectsTest extends TestCase {

	public function testGitHubFileLocation(): void {
		$location = new GitHubFileLocation('ConductionNL', 'open register', 'config/my file#1.json', 'feature/x');

		$this->assertSame('ConductionNL/open register', $location->repoPath());
		$this->assertSame('config/my%20file%231.json', $location->encodedPath());
		$this->assertSame(
			'https://raw.githubusercontent.com/ConductionNL/open%20register/feature/x/config/my%20file%231.json',
			$location->rawUrl()
		);
		$this->assertSame(
			'https://raw.githubusercontent.com/o/r/main/a/b.json',
			(new GitHubFileLocation('o', 'r', '/a//b.json', 'main'))->rawUrl()
		);
	}

	public function testRawUrlRefusesTraversalAndControlCharacters(): void {
		$refused = [['o', 'r', '../secrets', 'main'], ['o', 'r', 'a.json', 'main/../x'], ['o', "r\n", 'a.json', 'main'], ['o', 'r', "a\x7f", 'main']];
		foreach ($refused as $parts) {
			try {
				(new GitHubFileLocation(...$parts))->rawUrl();
				$this->fail(var_export($parts, true).' should be refused');
			} catch (InvalidArgumentException $e) {
				$this->assertSame('Invalid path segment.', $e->getMessage());
			}
		}

		$this->assertSame('https://raw.githubusercontent.com/o/r/main/a..b', (new GitHubFileLocation('o', 'r', 'a..b', 'main'))->rawUrl());
	}

	public function testGitHubIssueSubmission(): void {
		$submission = new GitHubIssueSubmission('Conduction NL', 'open/register', 'sanne', null);

		$this->assertSame('Conduction NL/open/register', $submission->repoSlug());
		$this->assertSame(
			'https://api.github.com/repos/Conduction%20NL/open%2Fregister/issues',
			$submission->issuesUrl('https://api.github.com')
		);
	}

	public function testStateMessagesNameWhoAndWhen(): void {
		$marker = new ObjectStateMarker(['by' => 'sanne', 'at' => '2026-12-01', 'state' => 'Besloten']);

		$this->assertSame(
			'Cannot write to this object: it was archived by sanne on 2026-12-01. Restore it from the archive before changing it.',
			$marker->archivedMessage()
		);
		$this->assertSame(
			'Cannot write to this object: it was frozen by sanne on 2026-12-01 on entering the state "Besloten". Unfreeze it before changing it.',
			$marker->frozenMessage()
		);
		$this->assertStringStartsWith("Cannot write to this object's content: it is in the preservation (statisch) regime.", $marker->preservedMessage());
	}

	public function testStateMessagesWithoutAMarker(): void {
		$marker = new ObjectStateMarker(['by' => '', 'at' => 20261201, 'state' => '']);

		$this->assertSame(
			'Cannot write to this object: it was frozen by an unknown user on an unrecorded date. Unfreeze it before changing it.',
			$marker->frozenMessage()
		);
		$this->assertNull($marker->field('by'));
		$this->assertNull($marker->field('missing'));
	}

	public function testSizeTally(): void {
		$tally = new SizeTally();
		$this->assertSame(['processed' => 0, 'failed' => 0], $tally->toArray());

		$tally->addProcessed();
		$tally->addProcessed();
		$tally->addFailed();
		$this->assertSame(['processed' => 2, 'failed' => 1], $tally->toArray());
	}
}
