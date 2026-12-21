<?php

/**
 * ObjectSearchResultFormatter helpers: an all-empty localised title, a member outside an archive, a long description.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Service\Search\ObjectSearchResultFormatter;
use OCA\OpenRegister\Service\Search\SearchHitExcerpt;
use OCA\OpenRegister\Service\Search\SearchHitTitle;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Search\ObjectSearchResultFormatter
 */
final class ObjectSearchResultFormatterHelpersTest extends TestCase {

	/**
	 * The formatter, its collaborators mocked.
	 *
	 * @return ObjectSearchResultFormatter
	 */
	private function formatter(): ObjectSearchResultFormatter {
		$args = [];
		foreach ((new \ReflectionClass(ObjectSearchResultFormatter::class))->getConstructor()->getParameters() as $parameter) {
			if ($parameter->isOptional() === true) {
				break;
			}

			$args[] = $this->createMock((string)$parameter->getType());
		}

		return new ObjectSearchResultFormatter(...$args);
	}//end formatter()

	/**
	 * Invoke a private method on the formatter or on the collaborator it moved to.
	 *
	 * @param string $method The method
	 * @param array  $args   The arguments
	 *
	 * @return mixed
	 */
	private function call(string $method, array $args): mixed {
		$owner = match ($method) {
			'localised', 'fromLanguageMap' => new SearchHitTitle(),
			'fallbackExcerpt', 'termExcerpt' => new SearchHitExcerpt(),
			default => $this->formatter(),
		};

		return (new \ReflectionMethod($owner, $method))->invokeArgs($owner, $args);
	}//end call()

	/**
	 * A language map without any usable label has no title.
	 *
	 * @return void
	 */
	public function testALanguageMapWithoutLabelsHasNoTitle(): void {
		$this->assertNull($this->call('localised', [['nl' => '', 'de' => 3]]));
	}//end testALanguageMapWithoutLabelsHasNoTitle()

	/**
	 * A matched member without its archive is named alone; with it, after the archive.
	 *
	 * @return void
	 */
	public function testAMatchedMemberWithoutArchiveIsNamedAlone(): void {
		$this->assertSame('notulen.pdf', $this->call('matchedMemberOf', [['@self' => ['matchedMember' => 'notulen.pdf']]]));
		$this->assertSame('stukken.zip › notulen.pdf', $this->call('matchedMemberOf', [['@self' => ['matchedMember' => 'notulen.pdf', 'matchedFile' => 'stukken.zip']]]));
	}//end testAMatchedMemberWithoutArchiveIsNamedAlone()

	/**
	 * A short description is the excerpt as it is; a long one is cut at 100 characters.
	 *
	 * @return void
	 */
	public function testTheDescriptionFallbackExcerpt(): void {
		$this->assertSame('Kort.', $this->call('fallbackExcerpt', [['description' => 'Kort.']]));
		$this->assertSame(str_repeat('a', 100) . '…', $this->call('fallbackExcerpt', [['description' => str_repeat('a', 150)]]));
	}//end testTheDescriptionFallbackExcerpt()
	/**
	 * Only an own, non-empty scalar property reaches a link, URL-encoded.
	 *
	 * @return void
	 */
	public function testOnlyOwnScalarPropertiesReachALink(): void {
		$this->assertSame(
			['name' => '..%2Fsettings', 'n' => '5', '0' => 'x'],
			$this->call('ownLinkProperties', [['@self' => ['id' => 1], '_chunk' => 'y', 'name' => '../settings', 'n' => 5, 'flag' => true, 'blank' => ' ', 'list' => [1], 0 => 'x']])
		);
	}//end testOnlyOwnScalarPropertiesReachALink()

	/**
	 * A term excerpt reads only the object's own string values.
	 *
	 * @return void
	 */
	public function testATermExcerptReadsOnlyOwnStringValues(): void {
		$this->assertNull($this->call('termExcerpt', [['_text' => 'jansen', '@self' => 'jansen', 'n' => 7], 'jansen']));
		$this->assertSame('Piet Jansen', $this->call('termExcerpt', [['_text' => 'jansen', 'name' => 'Piet Jansen'], 'jansen']));
	}//end testATermExcerptReadsOnlyOwnStringValues()

	/**
	 * An empty or missing member, or a non-array `@self`, names no member; an empty archive is left out.
	 *
	 * @return void
	 */
	public function testAMatchedMemberNeedsANonEmptyName(): void {
		$this->assertNull($this->call('matchedMemberOf', [['@self' => 'x']]));
		$this->assertNull($this->call('matchedMemberOf', [['@self' => ['matchedMember' => '']]]));
		$this->assertNull($this->call('matchedMemberOf', [[]]));
		$this->assertSame('a.pdf', $this->call('matchedMemberOf', [['@self' => ['matchedMember' => 'a.pdf', 'matchedFile' => '']]]));
	}//end testAMatchedMemberNeedsANonEmptyName()

	/**
	 * The summary wins over the description; with neither, or only empty ones, the excerpt is empty.
	 *
	 * @return void
	 */
	public function testTheSummaryWinsAndEmptyValuesGiveNoExcerpt(): void {
		$this->assertSame('Sum', $this->call('fallbackExcerpt', [['summary' => 'Sum', 'description' => 'Desc']]));
		$this->assertSame('Desc', $this->call('fallbackExcerpt', [['summary' => '', 'description' => 'Desc']]));
		$this->assertSame('', $this->call('fallbackExcerpt', [['summary' => 3, 'description' => '']]));
		$this->assertSame(str_repeat('a', 100), $this->call('fallbackExcerpt', [['description' => str_repeat('a', 100)]]));
	}//end testTheSummaryWinsAndEmptyValuesGiveNoExcerpt()

	/**
	 * Without a language factory a map answers `en`, else its first non-empty string entry.
	 *
	 * @return void
	 */
	public function testALanguageMapFallsBackToEnglishThenTheFirstEntry(): void {
		$this->assertSame('Hello', $this->call('fromLanguageMap', [['nl' => 'Hallo', 'en' => 'Hello']]));
		$this->assertSame('Hallo', $this->call('fromLanguageMap', [['de' => '', 'x' => 4, 'nl' => 'Hallo', 'fr' => 'Bonjour']]));
		$this->assertNull($this->call('fromLanguageMap', [['en' => '', 'nl' => null]]));
	}//end testALanguageMapFallsBackToEnglishThenTheFirstEntry()
}//end class
