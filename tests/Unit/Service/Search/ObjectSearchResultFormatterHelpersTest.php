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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Search\ObjectSearchResultFormatter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchHitExcerpt::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchHitLinks::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Search\SearchHitLanguage::class)]
final class ObjectSearchResultFormatterHelpersTest extends TestCase {

	/**
	 * The formatter, its collaborators mocked.
	 *
	 * @return ObjectSearchResultFormatter
	 */
	private function formatter(): ObjectSearchResultFormatter {
		return new ObjectSearchResultFormatter(
			new \OCA\OpenRegister\Service\Search\SearchHitLinks(
				$this->createMock(\OCP\IURLGenerator::class),
				$this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface::class),
				new \OCA\OpenRegister\Service\Search\SearchHitExcerpt()
			),
			$this->createMock(\OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaLabelsInterface::class)
		);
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
	 * A matched member without its archive is named alone; with it, after the archive.
	 *
	 * @return void
	 */
	public function testAMatchedMemberWithoutArchiveIsNamedAlone(): void {
		$this->assertSame('notulen.pdf', $this->call('matchedMemberOf', [['@self' => ['matchedMember' => 'notulen.pdf']]]));
		$this->assertSame('stukken.zip › notulen.pdf', $this->call('matchedMemberOf', [['@self' => ['matchedMember' => 'notulen.pdf', 'matchedFile' => 'stukken.zip']]]));
	}//end testAMatchedMemberWithoutArchiveIsNamedAlone()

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

}//end class
