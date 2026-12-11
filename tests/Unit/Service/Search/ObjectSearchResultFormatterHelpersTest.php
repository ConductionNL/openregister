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
	 * Invoke a private method.
	 *
	 * @param string $method The method
	 * @param array  $args   The arguments
	 *
	 * @return mixed
	 */
	private function call(string $method, array $args): mixed {
		return (new \ReflectionMethod(ObjectSearchResultFormatter::class, $method))->invokeArgs($this->formatter(), $args);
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
}//end class
