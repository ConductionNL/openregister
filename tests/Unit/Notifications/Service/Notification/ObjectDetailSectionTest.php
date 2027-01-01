<?php

/**
 * Tests for ObjectDetailSection and the section on an object-detail link.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/notification-link-section/specs/notificatie-engine/spec.md#requirement-an-object-detail-link-can-open-on-a-section
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Service\Notification\ActionTargetContext;
use OCA\OpenRegister\Notifications\Service\Notification\AppRouteBase;
use OCA\OpenRegister\Notifications\Service\Notification\ObjectDetailLinks;
use OCA\OpenRegister\Notifications\Service\Notification\ObjectDetailSection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The section an object-detail action link opens on.
 */
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\ObjectDetailSection::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\ObjectDetailLinks::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\ActionTargetContext::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\AppRouteBase::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class ObjectDetailSectionTest extends TestCase {

	/**
	 * Links and the link each becomes with the section `pub-tables`.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function links(): array {
		return [
			'history route' => ['/apps/opencatalogi/publications/abc', '/apps/opencatalogi/publications/abc?section=pub-tables'],
			'history route with query' => ['/apps/opencatalogi/publications/abc?tab=x', '/apps/opencatalogi/publications/abc?tab=x&section=pub-tables'],
			'hash route' => ['/apps/opencatalogi/#/publications/abc', '/apps/opencatalogi/#/publications/abc?section=pub-tables'],
			'hash route with query' => ['/apps/opencatalogi/#/publications/abc?tab=x', '/apps/opencatalogi/#/publications/abc?tab=x&section=pub-tables'],
			'query before the hash' => ['/index.php?x=1#/publications/abc', '/index.php?x=1#/publications/abc?section=pub-tables'],
		];
	}//end links()

	/**
	 * The section goes into the part of the link the page's router reads.
	 *
	 * @param string $url      The object page link.
	 * @param string $expected The link with the section.
	 *
	 * @return void
	 */
	#[DataProvider('links')]
	public function testTheSectionGoesWhereTheRouterReadsIt(string $url, string $expected): void {
		$this->assertSame(expected: $expected, actual: (new ObjectDetailSection())->addTo(url: $url, target: ['kind' => 'object-detail', 'section' => 'pub-tables']));
	}//end testTheSectionGoesWhereTheRouterReadsIt()

	/**
	 * A target without a valid section leaves the link as it is.
	 *
	 * @return void
	 */
	public function testNoValidSectionLeavesTheLinkAlone(): void {
		$section = new ObjectDetailSection();
		$url     = '/apps/opencatalogi/publications/abc';

		$this->assertSame(expected: $url, actual: $section->addTo(url: $url, target: ['kind' => 'object-detail']));
		$this->assertSame(expected: $url, actual: $section->addTo(url: $url, target: ['kind' => 'object-detail', 'section' => 'a&b=c']));
		$this->assertSame(expected: $url, actual: $section->addTo(url: $url, target: ['kind' => 'object-detail', 'section' => '']));
		$this->assertSame(expected: $url, actual: $section->addTo(url: $url, target: ['kind' => 'object-detail', 'section' => "tables\n"]));
		$this->assertFalse(condition: $section->accepts(section: str_repeat('a', 65)));
		$this->assertTrue(condition: $section->accepts(section: str_repeat('a', 64)));
	}//end testNoValidSectionLeavesTheLinkAlone()

	/**
	 * Only an object-detail target that names an invalid section is refused.
	 *
	 * @return void
	 */
	public function testOnlyAnInvalidObjectDetailSectionIsRefused(): void {
		$section = new ObjectDetailSection();

		$this->assertTrue(condition: $section->refuses(target: ['kind' => 'object-detail', 'section' => 'Tables']));
		$this->assertTrue(condition: $section->refuses(target: ['kind' => 'object-detail', 'section' => null]));
		$this->assertTrue(condition: $section->refuses(target: ['kind' => 'object-detail', 'section' => "tables\n"]));
		$this->assertFalse(condition: $section->refuses(target: ['kind' => 'object-detail', 'section' => 'pub-tables']));
		$this->assertFalse(condition: $section->refuses(target: ['kind' => 'object-detail']));
		$this->assertFalse(condition: $section->refuses(target: ['kind' => 'route', 'section' => 'Tables']));
	}//end testOnlyAnInvalidObjectDetailSectionIsRefused()

	/**
	 * The dispatcher's object-detail link carries the section the target names.
	 *
	 * @return void
	 */
	public function testTheObjectDetailLinkOpensOnTheSection(): void {
		$object = new ObjectEntity();
		$object->setRegister('3');
		$object->setSchema('9');
		$object->setUuid('abc-123');
		$links   = new ObjectDetailLinks(logger: $this->createMock(type: LoggerInterface::class), routes: new AppRouteBase());
		$context = new ActionTargetContext(object: $object, data: [], originApp: 'opencatalogi');

		$this->assertSame(
			expected: '/index.php/apps/openregister/objects/3/9/abc-123?section=pub-tables',
			actual: $links->url(target: ['kind' => 'object-detail', 'section' => 'pub-tables'], context: $context)
		);
		$this->assertSame(
			expected: '/index.php/apps/openregister/objects/3/9/abc-123',
			actual: $links->url(target: ['kind' => 'object-detail'], context: $context)
		);
	}//end testTheObjectDetailLinkOpensOnTheSection()

	/**
	 * A relation target opens the related object on the section.
	 *
	 * @return void
	 */
	public function testARelationLinkOpensOnTheSection(): void {
		$related = new ObjectEntity();
		$related->setRegister('5');
		$related->setSchema('11');
		$related->setUuid('pub-1');
		$links = new ObjectDetailLinks(
			logger: $this->createMock(type: LoggerInterface::class),
			routes: new AppRouteBase(),
			readObject: static fn (string $lookup): ?ObjectEntity => $lookup === 'pub-1' ? $related : null
		);
		$context = new ActionTargetContext(object: new ObjectEntity(), data: ['publication' => 'pub-1'], originApp: 'opencatalogi');
		$target  = ['kind' => 'object-detail', 'object' => ['kind' => 'relation', 'field' => 'publication'], 'section' => 'pub-tables'];

		$this->assertSame(expected: '/index.php/apps/openregister/objects/5/11/pub-1?section=pub-tables', actual: $links->url(target: $target, context: $context));

		$unreadable = ['kind' => 'object-detail', 'object' => ['kind' => 'relation', 'field' => 'missing'], 'section' => 'pub-tables'];
		$this->assertNull(actual: $links->url(target: $unreadable, context: $context));
	}//end testARelationLinkOpensOnTheSection()
}//end class
