<?php

/**
 * SearchHitLinks: a hit's deep link or own object page, and its file link.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface;
use OCA\OpenRegister\Service\Search\ObjectSearchHit;
use OCA\OpenRegister\Service\Search\SearchHitExcerpt;
use OCA\OpenRegister\Service\Search\SearchHitLinks;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Search\SearchHitLinks::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchHitExcerpt::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\ObjectSearchHit::class)]
final class SearchHitLinksTest extends TestCase {

	/**
	 * The object data the deep link registry was asked to fill.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $filledWith = null;

	/**
	 * Links over a deep link registry that answers the given links.
	 *
	 * @param string|null $objectLink What resolveUrl answers.
	 * @param mixed       $fileLink   What resolveFileUrl answers, or a Throwable it throws.
	 *
	 * @return SearchHitLinks
	 */
	private function links(?string $objectLink, mixed $fileLink = null): SearchHitLinks {
		$registry = $this->createMock(AppDeepLinksInterface::class);
		$registry->method('resolveUrl')->willReturnCallback(
			function (int $registerId, int $schemaId, array $objectData) use ($objectLink): ?string {
				$this->filledWith = $objectData;
				return $objectLink;
			}
		);
		if ($fileLink instanceof \Throwable) {
			$registry->method('resolveFileUrl')->willThrowException($fileLink);
		} else {
			$registry->method('resolveFileUrl')->willReturn($fileLink);
		}

		$router = $this->createMock(IURLGenerator::class);
		$router->method('linkToRoute')->willReturnCallback(
			fn (string $route, array $parameters): string => '/own/' . $parameters['register'] . '/' . $parameters['schema'] . '/' . $parameters['id']
		);

		return new SearchHitLinks($router, $registry);
	}//end links()

	/**
	 * A hit on a register and schema.
	 *
	 * @param array<string, mixed> $object Extra object fields.
	 *
	 * @return ObjectSearchHit
	 */
	private function hit(array $object = []): ObjectSearchHit {
		return new ObjectSearchHit(object: array_merge(['@self' => ['id' => 'u-1', 'register' => 2, 'schema' => 3]], $object));
	}//end hit()

	/**
	 * A filled deep link is the hit's link, and only own, non-empty scalar properties reach it, URL-encoded.
	 *
	 * @return void
	 */
	public function testAFilledDeepLinkWinsAndOnlyOwnScalarsFillIt(): void {
		$links = $this->links('https://app/case/1');

		$url = $links->objectUrl($this->hit(['_chunk' => 'y', 'name' => '../settings', 'n' => 5, 'flag' => true, 'blank' => ' ', 'list' => [1]]));

		$this->assertSame('https://app/case/1', $url);
		$this->assertSame('..%2Fsettings', $this->filledWith['name']);
		$this->assertSame('5', $this->filledWith['n']);
		foreach (['_chunk', 'flag', 'blank', 'list'] as $key) {
			$this->assertArrayNotHasKey($key, $this->filledWith);
		}
	}//end testAFilledDeepLinkWinsAndOnlyOwnScalarsFillIt()

	/**
	 * A deep link with an unfilled placeholder, or none at all, opens OpenRegister's own page.
	 *
	 * @return void
	 */
	public function testAnUnfilledOrMissingDeepLinkOpensTheOwnPage(): void {
		$this->assertSame('/own/2/3/u-1', $this->links('https://app/{case}')->objectUrl($this->hit()));
		$this->assertSame('/own/2/3/u-1', $this->links(null)->objectUrl($this->hit()));
	}//end testAnUnfilledOrMissingDeepLinkOpensTheOwnPage()

	/**
	 * A file link needs a file, a register and a schema, a filled link, and a registry that does not throw.
	 *
	 * @return void
	 */
	public function testAFileLinkNeedsCoordinatesAndAFilledLink(): void {
		$ids = ['register' => 2, 'schema' => 3, 'uuid' => 'u-1'];

		$this->assertSame('https://app/file/9', $this->links(null, 'https://app/file/9')->fileUrl($ids, 9));
		$this->assertNull($this->links(null, 'https://app/file/9')->fileUrl($ids, 0));
		$this->assertNull($this->links(null, 'https://app/file/9')->fileUrl(['register' => 0, 'schema' => 3, 'uuid' => 'u-1'], 9));
		$this->assertNull($this->links(null, 'https://app/{file}')->fileUrl($ids, 9));
		$this->assertNull($this->links(null, '')->fileUrl($ids, 9));
		$this->assertNull($this->links(null, new RuntimeException('no app'))->fileUrl($ids, 9));
	}//end testAFileLinkNeedsCoordinatesAndAFilledLink()
}//end class
