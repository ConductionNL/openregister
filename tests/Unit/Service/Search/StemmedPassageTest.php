<?php

/**
 * A match only the stemmer finds is quoted through ts_headline; a substring match keeps the window.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Service\Search\ContentSnippetSource;
use OCA\OpenRegister\Service\Search\SnippetCopyState;
use OCA\OpenRegister\Service\Search\SnippetBuilder;
use OCA\OpenRegister\Service\Search\StemmedHeadline;
use OCP\DB\IResult;
use OCP\IDBConnection;
use OCA\OpenRegister\Service\Search\TextSearchConfiguration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(SnippetBuilder::class)]
#[CoversClass(StemmedHeadline::class)]
#[UsesClass(ContentSnippetSource::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Search\SnippetCopyState::class)]
class StemmedPassageTest extends TestCase {

	private const S = StemmedHeadline::START;
	private const E = StemmedHeadline::STOP;

	/**
	 * A headline that answers $answer, recording what it was asked.
	 */
	private function headline(?string $answer): StemmedHeadline {
		$headline = $this->getMockBuilder(StemmedHeadline::class)->disableOriginalConstructor()->onlyMethods(['marked'])->getMock();
		$headline->method('marked')->willReturn($answer);
		return $headline;
	}

	/**
	 * The real headline over a database double answering $answer, under configuration $active.
	 */
	private function realHeadline(?string $active, mixed $answer, bool $fails = false): StemmedHeadline {
		$config = $this->getMockBuilder(TextSearchConfiguration::class)->disableOriginalConstructor()->onlyMethods(['active'])->getMock();
		$config->method('active')->willReturn($active);
		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturn($answer);
		$db = $this->createMock(IDBConnection::class);
		if ($fails === true) {
			$db->method('executeQuery')->willThrowException(new RuntimeException('no ts_headline here'));
		} elseif ($active === null || $active === 'simple') {
			$db->expects($this->never())->method('executeQuery');
		} else {
			$db->expects($this->once())->method('executeQuery')
				->with($this->stringContains('ts_headline'), $this->callback(fn (array $p): bool => $p[0] === $active && $p[3] === 'omgevingsvergunningen'))
				->willReturn($result);
		}

		return new StemmedHeadline(db: $db, config: $config, logger: $this->createMock(LoggerInterface::class));
	}

	public function testAStemOnlyMatchIsMarkedByTheHeadline(): void {
		$builder = new SnippetBuilder(headline: $this->headline('De aanvraag voor de ' . self::S . 'omgevingsvergunning' . self::E . ' is afgewezen'));

		$this->assertSame(
			['source' => 'property', 'property' => 'toelichting', 'text' => 'De aanvraag voor de <mark>omgevingsvergunning</mark> is afgewezen'],
			$builder->forProperty(search: 'omgevingsvergunningen', object: ['toelichting' => 'De aanvraag voor de omgevingsvergunning is afgewezen'], properties: ['toelichting' => ['type' => 'string']])
		);
	}

	public function testASubstringMatchKeepsTheWindowAndNeverAsksTheHeadline(): void {
		$headline = $this->getMockBuilder(StemmedHeadline::class)->disableOriginalConstructor()->onlyMethods(['marked'])->getMock();
		$headline->expects($this->never())->method('marked');

		$snippet = (new SnippetBuilder(headline: $headline))->forProperty(search: 'vergunning', object: ['t' => 'De omgevingsvergunning'], properties: ['t' => ['type' => 'string']]);

		$this->assertSame('De omgevings<mark>vergunning</mark>', $snippet['text']);
	}

	public function testWithoutAHeadlineAStemOnlyMatchHasNoSnippet(): void {
		$this->assertNull((new SnippetBuilder())->forProperty(search: 'omgevingsvergunningen', object: ['t' => 'De omgevingsvergunning'], properties: ['t' => ['type' => 'string']]));
	}

	public function testTheHeadlineTextIsEscapedExceptTheMarks(): void {
		$builder = new SnippetBuilder(headline: $this->headline('<b>kap</b> & ' . self::S . 'bomen' . self::E));

		$snippet = $builder->forContent(search: 'boom', source: new ContentSnippetSource(fileId: 3, text: '<b>kap</b> & bomen', copy: new SnippetCopyState(anonymisedCopy: true, verdict: 'clean', published: true), readableByCaller: true));

		$this->assertSame('&lt;b&gt;kap&lt;/b&gt; &amp; <mark>bomen</mark>', $snippet['text']);
	}

	public function testALongHeadlineIsCutAroundItsFirstMarkWithinTheBound(): void {
		$long = str_repeat('voorwoord ', 60) . self::S . 'omgevingsvergunning' . self::E . ' ' . str_repeat('nawoord ', 60);
		$builder = new SnippetBuilder(headline: $this->headline($long));

		$text = $builder->forProperty(search: 'omgevingsvergunningen', object: ['t' => strtr($long, [self::S => '', self::E => ''])], properties: ['t' => ['type' => 'string']])['text'];

		$this->assertStringContainsString('<mark>omgevingsvergunning</mark>', $text);
		$this->assertStringStartsWith('…', $text);
		$this->assertStringEndsWith('…', $text);
		$this->assertLessThanOrEqual(SnippetBuilder::MAX_LENGTH, mb_strlen(strip_tags($text)));
	}

	public function testAMarkCutByTheWindowIsClosed(): void {
		// The first mark sits early, a second one straddles the window's end.
		$long = 'begin ' . self::S . 'vergunning' . self::E . ' ' . str_repeat('x', 300) . ' ' . self::S . 'vergunningen' . self::E;
		$builder = new SnippetBuilder(headline: $this->headline($long));

		$text = $builder->forProperty(search: 'vergunningsaanvraag', object: ['t' => 'onbelangrijk'], properties: ['t' => ['type' => 'string']])['text'];

		$this->assertSame(substr_count($text, '<mark>'), substr_count($text, '</mark>'));
	}

	public function testTheHeadlineAsksPostgresWithTheSavedConfiguration(): void {
		$answer = 'de ' . self::S . 'omgevingsvergunning' . self::E;

		$this->assertSame($answer, $this->realHeadline(active: 'dutch', answer: $answer)->marked(text: 'de omgevingsvergunning', search: 'omgevingsvergunningen'));
	}

	public function testNoStemmingDatabaseAndTheSimpleConfigurationAskNothing(): void {
		$this->assertNull($this->realHeadline(active: null, answer: null)->marked(text: 'de omgevingsvergunning', search: 'omgevingsvergunningen'));
		$this->assertNull($this->realHeadline(active: 'simple', answer: null)->marked(text: 'de omgevingsvergunning', search: 'omgevingsvergunningen'));
	}

	public function testAnAnswerWithoutAMatchOrAFailedQueryIsNull(): void {
		$this->assertNull($this->realHeadline(active: 'dutch', answer: 'de omgevingsvergunning')->marked(text: 'de omgevingsvergunning', search: 'omgevingsvergunningen'));
		$this->assertNull($this->realHeadline(active: 'dutch', answer: false)->marked(text: 'de omgevingsvergunning', search: 'omgevingsvergunningen'));
		$this->assertNull($this->realHeadline(active: 'dutch', answer: null, fails: true)->marked(text: 'de omgevingsvergunning', search: 'omgevingsvergunningen'));
	}
}
