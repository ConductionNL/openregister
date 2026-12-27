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
	 * A matched member without its archive is named alone; with it, after the archive.
	 *
	 * @return void
	 */
	public function testAMatchedMemberWithoutArchiveIsNamedAlone(): void {
		$this->assertSame('notulen.pdf', $this->call('matchedMemberOf', [['@self' => ['matchedMember' => 'notulen.pdf']]]));
		$this->assertSame('stukken.zip › notulen.pdf', $this->call('matchedMemberOf', [['@self' => ['matchedMember' => 'notulen.pdf', 'matchedFile' => 'stukken.zip']]]));
	}//end testAMatchedMemberWithoutArchiveIsNamedAlone()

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
