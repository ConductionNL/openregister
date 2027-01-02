<?php

/**
 * ShapesAttachRequestTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Shacl
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Shacl;

use OCA\OpenRegister\BackgroundJob\ShaclAttachJob;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Shacl\ShaclAttachPending;
use OCA\OpenRegister\Service\Shacl\ShaclAttachQueue;
use OCA\OpenRegister\Service\Shacl\ShapeAttachment;
use OCA\OpenRegister\Service\Shacl\ShapesAttachRequest;
use OCA\OpenRegister\Service\Shacl\ShapesAttachRoute;
use OCA\OpenRegister\Service\Shacl\ShapesDocument;
use OCA\OpenRegister\Service\Shacl\ShapesSource;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A shapes document of up to 1 MiB is attached in the request, a larger one
 * is queued with a "preparing" state (shacl-validation design 7).
 *
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Shacl\ShapesAttachRequest::class)]
#[CoversClass(\OCA\OpenRegister\Service\Shacl\ShapesAttachRoute::class)]
#[CoversClass(\OCA\OpenRegister\Service\Shacl\ShaclAttachQueue::class)]
#[CoversClass(\OCA\OpenRegister\Service\Shacl\ShaclAttachPending::class)]
#[CoversClass(\OCA\OpenRegister\Service\Shacl\ShapesDocument::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class ShapesAttachRequestTest extends TestCase
{

	private const URL = 'https://example.org/s.ttl';

	/**
	 * The app config values written, by key.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * The jobs queued.
	 *
	 * @var list<array{0: string, 1: mixed}>
	 */
	private array $jobs = [];

	/**
	 * What the source was asked for.
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $fetched = [];

	/**
	 * The pending store over an in-memory app config.
	 *
	 * @return ShaclAttachPending The store.
	 */
	private function pending(): ShaclAttachPending {
		$appConfig = $this->createMock(type: IAppConfig::class);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
		$appConfig->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default=''): string => ($this->config[$key] ?? $default));
		$appConfig->method('deleteKey')->willReturnCallback(
			function (string $app, string $key): void {
				unset($this->config[$key]);
			}
		);
		$time = $this->createMock(type: ITimeFactory::class);
		$time->method('getTime')->willReturn(1798416000);

		return new ShaclAttachPending(appConfig: $appConfig, time: $time);
	}//end pending()

	/**
	 * The request over a source answering a body of a given size.
	 *
	 * @param int             $bytes      The body size.
	 * @param ShapeAttachment $attachment The attachment.
	 *
	 * @return ShapesAttachRequest The subject.
	 */
	private function request(int $bytes, ShapeAttachment $attachment): ShapesAttachRequest {
		$sources = $this->createMock(type: ShapesSource::class);
		$sources->method('fromUrl')->willReturnCallback(
			function (string $url, array $via) use ($bytes): ShapesDocument {
				$this->fetched[] = [$url, $via];
				$source = ['kind' => 'provider', 'provider' => ($via['provider'] ?? null), 'url' => $url];
				return new ShapesDocument(body: str_repeat('#', $bytes), about: ['format' => 'turtle', 'source' => array_filter($source)]);
			}
		);
		$jobList = $this->createMock(type: IJobList::class);
		$jobList->method('add')->willReturnCallback(
			function (string $job, mixed $argument): void {
				$this->jobs[] = [$job, $argument];
			}
		);

		$route = new ShapesAttachRoute(attachment: $attachment, queue: new ShaclAttachQueue(pending: $this->pending(), jobList: $jobList));

		return new ShapesAttachRequest(sources: $sources, route: $route);
	}//end request()

	/**
	 * A schema with an id.
	 *
	 * @return Schema The schema.
	 */
	private static function schema(): Schema {
		$schema = new Schema();
		$schema->setId(7);

		return $schema;
	}//end schema()

	/**
	 * A document of 1 MiB is attached in the request, with who attaches it and the mode.
	 *
	 * @return void
	 */
	public function testASmallDocumentIsAttachedInline(): void {
		$updated    = self::schema();
		$attachment = $this->createMock(type: ShapeAttachment::class);
		$attachment->expects($this->once())->method('attach')
			->with(
				$this->anything(),
				$this->callback(callback: static fn (ShapesDocument $document): bool => $document->userId === 'admin' && $document->mode === 'warn')
			)
			->willReturn($updated);

		$result = $this->request(bytes: ShapesAttachRoute::INLINE_LIMIT_BYTES, attachment: $attachment)
			->attachUrl(schema: self::schema(), request: ['url' => self::URL, 'provider' => 'ggm', 'userId' => 'admin', 'mode' => 'warn']);

		$this->assertFalse(condition: $result['queued']);
		$this->assertSame(expected: $updated, actual: $result['schema']);
		$this->assertSame(expected: [[self::URL, ['provider' => 'ggm']]], actual: $this->fetched, message: 'fetched through the named provider');
		$this->assertSame(expected: [], actual: $this->jobs);
		$this->assertSame(expected: [], actual: $this->config);
	}//end testASmallDocumentIsAttachedInline()

	/**
	 * A larger document is queued with how it is attached, and the schema reads as preparing.
	 *
	 * @return void
	 */
	public function testALargeDocumentIsQueuedAsPreparing(): void {
		$attachment = $this->createMock(type: ShapeAttachment::class);
		$attachment->expects($this->never())->method('attach');

		$result = $this->request(bytes: (ShapesAttachRoute::INLINE_LIMIT_BYTES + 1), attachment: $attachment)
			->attachUrl(schema: self::schema(), request: ['url' => self::URL, 'provider' => 'ggm', 'userId' => 'admin', 'other' => 'x']);

		$this->assertTrue(condition: $result['queued']);
		$this->assertSame(
			expected: [[ShaclAttachJob::class, ['schemaId' => 7, 'url' => self::URL, 'provider' => 'ggm', 'userId' => 'admin']]],
			actual: $this->jobs
		);
		$this->assertSame(expected: ['state' => 'preparing', 'url' => self::URL, 'since' => 1798416000], actual: $this->pending()->of(schemaId: 7));
	}//end testALargeDocumentIsQueuedAsPreparing()

	/**
	 * The job's own call attaches a large document now instead of queueing it again.
	 *
	 * @return void
	 */
	public function testAnInlineRequestIsNeverQueued(): void {
		$attachment = $this->createMock(type: ShapeAttachment::class);
		$attachment->expects($this->once())->method('attach')->willReturn(self::schema());

		$result = $this->request(bytes: (ShapesAttachRoute::INLINE_LIMIT_BYTES + 1), attachment: $attachment)
			->attachUrl(schema: self::schema(), request: ['url' => self::URL, 'inline' => true]);

		$this->assertFalse(condition: $result['queued']);
		$this->assertSame(expected: [], actual: $this->jobs);
	}//end testAnInlineRequestIsNeverQueued()

	/**
	 * A failure keeps the URL and adds the refusal; clearing forgets it.
	 *
	 * @return void
	 */
	public function testThePendingStateRecordsAFailureAndClears(): void {
		$pending = $this->pending();
		$pending->preparing(schemaId: 7, url: self::URL);

		$pending->failed(schemaId: 7, refusal: ['error' => 'shapes_no_target', 'message' => 'No shape targets it.', 'detail' => ['classIri' => 'https://example.org/P']]);
		$record = $pending->of(schemaId: 7);
		$this->assertSame(expected: 'failed', actual: $record['state']);
		$this->assertSame(expected: 'shapes_no_target', actual: $record['error']);
		$this->assertSame(expected: ['classIri' => 'https://example.org/P'], actual: $record['detail']);
		$this->assertSame(expected: self::URL, actual: $record['url']);

		$pending->clear(schemaId: 7);
		$this->assertNull(actual: $pending->of(schemaId: 7));
	}//end testThePendingStateRecordsAFailureAndClears()

	/**
	 * A document says where it came from, and `with()` keeps what it is not told to change.
	 *
	 * @return void
	 */
	public function testADocumentKnowsItsUrlAndKeepsItsFacts(): void {
		$document = new ShapesDocument(body: '# shapes', about: ['format' => 'turtle', 'source' => ['kind' => 'url', 'url' => self::URL]]);

		$changed = $document->with(about: ['mode' => 'warn']);

		$this->assertSame(expected: self::URL, actual: $changed->url());
		$this->assertSame(expected: 'turtle', actual: $changed->format);
		$this->assertSame(expected: 'warn', actual: $changed->mode);
		$this->assertNull(actual: $document->mode, message: 'the original is unchanged');
		$this->assertNull(actual: (new ShapesDocument(body: '#'))->url(), message: 'an upload has no URL');
		$this->assertSame(expected: ['kind' => 'upload'], actual: (new ShapesDocument(body: '#'))->source);
	}//end testADocumentKnowsItsUrlAndKeepsItsFacts()
}//end class
