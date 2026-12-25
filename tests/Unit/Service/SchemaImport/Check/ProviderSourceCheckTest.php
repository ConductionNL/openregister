<?php

/**
 * Unit test for the nightly check of one schema provider (L1.10).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check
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

namespace OCA\OpenRegister\Tests\Unit\Service\SchemaImport\Check;

use OCA\OpenRegister\Exception\SchemaImportException;
use OCA\OpenRegister\Service\SchemaImport\Check\LastCheck;
use OCA\OpenRegister\Service\SchemaImport\Check\ProviderCheckRun;
use OCA\OpenRegister\Service\SchemaImport\Check\ProviderSourceCheck;
use OCA\OpenRegister\Service\SchemaImport\Fetch\SchemaFetchException;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProvider;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\ProviderImportService;
use OCA\OpenRegister\Service\SchemaImport\ProviderPreview;
use OCA\OpenRegister\Service\SchemaImport\SourceReference;
use OCA\OpenRegister\Service\SchemaImport\UpstreamVersion;
use PHPUnit\Framework\TestCase;

/**
 * One provider per run: an unchanged tree costs one request, a changed document marks its
 * schema, the budget carries the rest over, an unreachable provider is not retried, and a
 * reference shared by several schemas is fetched once. Nothing is applied.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
class ProviderSourceCheckTest extends TestCase {

	/**
	 * The run time.
	 */
	private const AT = '2026-12-23T03:00:00+00:00';

	/**
	 * Requests the fake importers answered.
	 *
	 * @var integer
	 */
	private int $requests = 0;

	/**
	 * A single-URL provider with a budget.
	 *
	 * @param int $budget The request budget.
	 *
	 * @return SchemaProvider The provider.
	 */
	private function singleUrlProvider(int $budget = 30): SchemaProvider {
		return new SchemaProvider(
			[
				'id' => 'docs',
				'preset' => null,
				'kind' => 'json-schema-url',
				'dialect' => 'json-schema',
				'title' => 'Docs',
				'enabled' => true,
				'config' => ['url' => 'https://example.org/schemas/a.json', 'checkBudget' => $budget],
				'license' => [],
			]
		);
	}//end singleUrlProvider()

	/**
	 * The check over a counting fake: upstreamVersion() answers \$version, draft() answers \$properties.
	 *
	 * @param UpstreamVersion|null           $version    The provider version, or null when it must not be asked.
	 * @param array<string, mixed>|\Throwable $properties The fresh properties, or what draft() throws.
	 *
	 * @return ProviderSourceCheck The check.
	 */
	private function check(?UpstreamVersion $version, array|\Throwable $properties): ProviderSourceCheck {
		$imports = $this->createMock(ProviderImportService::class);
		$imports->method('upstreamVersion')->willReturnCallback(function () use ($version): UpstreamVersion {
			$this->requests++;
			if ($version === null) {
				$this->fail('The provider version was read for a provider without one.');
			}

			return $version;
		});

		$preview = $this->createMock(ProviderPreview::class);
		$preview->method('draft')->willReturnCallback(function (SourceReference $source) use ($properties): array {
			$this->requests++;
			if ($properties instanceof \Throwable) {
				throw $properties;
			}

			return ['properties' => $properties, 'upstream' => ['version' => 'etag-2']];
		});

		return new ProviderSourceCheck($imports, $preview);
	}//end check()

	/**
	 * An imported block.
	 *
	 * @param string               $reference The reference.
	 * @param array<string, mixed> $upstream  The stored upstream.
	 *
	 * @return array<string, mixed> The importSource block.
	 */
	private function source(string $reference, array $upstream = ['version' => 'etag-1']): array {
		return ['provider' => 'docs', 'reference' => $reference, 'upstream' => $upstream, 'baseline' => ['name' => ['type' => 'string']]];
	}//end source()

	/**
	 * GIVEN eight DON schemas at commit 9b2c4e1 and the repository still at 9b2c4e1,
	 * WHEN the job runs, THEN exactly one request is made and no schema is marked.
	 *
	 * @return void
	 */
	public function testAnUnchangedTreeCostsOneRequest(): void {
		$sources = array_fill(0, 8, ['provider' => 'don', 'reference' => 'x', 'upstream' => ['commit' => '9b2c4e1'], 'baseline' => []]);
		$check   = $this->check(new UpstreamVersion(['version' => '2026-12-16', 'commit' => '9b2c4e1']), []);
		$run     = new ProviderCheckRun((new SchemaProviderPresets())->get('don'), new LastCheck(self::AT));

		$blocks = $check->check($run, $sources);

		$this->assertSame(1, $this->requests);
		$this->assertCount(8, $blocks);
		foreach ($blocks as $block) {
			$this->assertSame(['at' => self::AT, 'upstreamVersion' => '2026-12-16', 'updateAvailable' => false], $block);
		}
	}//end testAnUnchangedTreeCostsOneRequest()

	/**
	 * A changed tree commit maps the schema fresh and keeps it unmarked when the mapping is equal.
	 *
	 * @return void
	 */
	public function testAChangedCommitWithAnEqualMappingStaysUnmarked(): void {
		$check = $this->check(new UpstreamVersion(['version' => '2026-12-20', 'commit' => 'aaaaaaa']), ['name' => ['type' => 'string']]);
		$run   = new ProviderCheckRun((new SchemaProviderPresets())->get('don'), new LastCheck(self::AT));

		$blocks = $check->check($run, [$this->source('api', ['commit' => '9b2c4e1'])]);

		$this->assertSame(2, $this->requests);
		$this->assertFalse($blocks[0]['updateAvailable']);
	}//end testAChangedCommitWithAnEqualMappingStaysUnmarked()

	/**
	 * GIVEN a single-URL document with a changed property, WHEN the job runs, THEN updateAvailable is true.
	 *
	 * @return void
	 */
	public function testAChangedDocumentMarksTheSchema(): void {
		$check = $this->check(null, ['name' => ['type' => 'string'], 'email' => ['type' => 'string']]);
		$run   = new ProviderCheckRun($this->singleUrlProvider(), new LastCheck(self::AT));

		$blocks = $check->check($run, [$this->source('https://example.org/schemas/a.json')]);

		$this->assertSame(['at' => self::AT, 'upstreamVersion' => 'etag-2', 'updateAvailable' => true], $blocks[0]);
	}//end testAChangedDocumentMarksTheSchema()

	/**
	 * GIVEN forty distinct documents and a budget of 30, WHEN the job runs,
	 * THEN thirty are checked and ten carry skipped budget.
	 *
	 * @return void
	 */
	public function testTheBudgetCarriesOver(): void {
		$sources = [];
		for ($i = 0; $i < 40; $i++) {
			$sources[] = $this->source('https://example.org/schemas/'.$i.'.json');
		}

		$check  = $this->check(null, ['name' => ['type' => 'string']]);
		$blocks = $check->check(new ProviderCheckRun($this->singleUrlProvider(), new LastCheck(self::AT)), $sources);

		$this->assertSame(30, $this->requests);
		$skipped = array_filter($blocks, static fn (array $block): bool => ($block['skipped'] ?? null) === 'budget');
		$this->assertCount(10, $skipped);
		$this->assertSame(range(30, 39), array_keys($skipped));
	}//end testTheBudgetCarriesOver()

	/**
	 * An unreachable provider is asked once and every schema carries the error.
	 *
	 * @return void
	 */
	public function testAnUnreachableProviderIsNotRetried(): void {
		$error  = new SchemaFetchException(['errorCode' => 'provider_unreachable', 'httpStatus' => 502, 'message' => 'The schema provider could not be reached.']);
		$check  = $this->check(null, $error);
		$blocks = $check->check(new ProviderCheckRun($this->singleUrlProvider(), new LastCheck(self::AT)), [$this->source('a'), $this->source('b'), $this->source('c')]);

		$this->assertSame(1, $this->requests);
		foreach ($blocks as $block) {
			$this->assertSame('provider_unreachable', $block['error']);
		}
	}//end testAnUnreachableProviderIsNotRetried()

	/**
	 * A reference that is gone fails that schema only; the provider keeps answering.
	 *
	 * @return void
	 */
	public function testAMissingReferenceFailsOnlyItsSchema(): void {
		$check  = $this->check(null, new SchemaImportException('Not in the provider.', 404));
		$blocks = $check->check(new ProviderCheckRun($this->singleUrlProvider(), new LastCheck(self::AT)), [$this->source('a'), $this->source('b')]);

		$this->assertSame(2, $this->requests);
		$this->assertSame('reference_not_found', $blocks[1]['error']);
	}//end testAMissingReferenceFailsOnlyItsSchema()

	/**
	 * Two schemas of one reference cost one request.
	 *
	 * @return void
	 */
	public function testASharedReferenceIsFetchedOnce(): void {
		$check  = $this->check(null, ['name' => ['type' => 'string']]);
		$blocks = $check->check(new ProviderCheckRun($this->singleUrlProvider(), new LastCheck(self::AT)), [$this->source('a'), $this->source('a')]);

		$this->assertSame(1, $this->requests);
		$this->assertFalse($blocks[1]['updateAvailable']);
	}//end testASharedReferenceIsFetchedOnce()
}//end class
