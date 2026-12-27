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
use OCA\OpenRegister\Service\Shacl\ShapeAttachment;
use OCA\OpenRegister\Service\Shacl\ShapesAttachRequest;
use OCA\OpenRegister\Service\Shacl\ShapesDocument;
use OCA\OpenRegister\Service\Shacl\ShapesSource;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * A shapes document of up to 1 MiB is attached in the request, a larger one
 * is queued with a "preparing" state (shacl-validation design 7).
 *
 * @covers \OCA\OpenRegister\Service\Shacl\ShapesAttachRequest
 * @covers \OCA\OpenRegister\Service\Shacl\ShaclAttachPending
 * @uses \OCA\OpenRegister\Service\Shacl\ShapesDocument
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
class ShapesAttachRequestTest extends TestCase
{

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
	 * The pending store over an in-memory app config.
	 *
	 * @return ShaclAttachPending The store.
	 */
	private function pending(): ShaclAttachPending {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value, bool $lazy=false): bool {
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
		$time = $this->createMock(ITimeFactory::class);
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
		$sources = $this->createMock(ShapesSource::class);
		$sources->method('fromUrl')->willReturn(new ShapesDocument(body: str_repeat('#', $bytes), format: 'turtle', source: ['kind' => 'url', 'url' => 'https://example.org/s.ttl']));
		$jobList = $this->createMock(IJobList::class);
		$jobList->method('add')->willReturnCallback(
			function (string $job, mixed $argument): void {
				$this->jobs[] = [$job, $argument];
			}
		);

		return new ShapesAttachRequest(sources: $sources, attachment: $attachment, pending: $this->pending(), jobList: $jobList);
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
	 * A document of 1 MiB is attached in the request.
	 *
	 * @return void
	 */
	public function testASmallDocumentIsAttachedInline(): void {
		$updated    = self::schema();
		$attachment = $this->createMock(ShapeAttachment::class);
		$attachment->expects($this->once())->method('attach')
			->with($this->anything(), $this->isInstanceOf(ShapesDocument::class), 'admin', 'warn')
			->willReturn($updated);

		$result = $this->request(bytes: ShapesAttachRequest::INLINE_LIMIT_BYTES, attachment: $attachment)
			->attachUrl(schema: self::schema(), url: 'https://example.org/s.ttl', options: ['userId' => 'admin', 'mode' => 'warn']);

		$this->assertFalse($result['queued']);
		$this->assertSame($updated, $result['schema']);
		$this->assertSame([], $this->jobs);
		$this->assertSame([], $this->config);
	}//end testASmallDocumentIsAttachedInline()

	/**
	 * A larger document is queued with its options, and the schema reads as preparing.
	 *
	 * @return void
	 */
	public function testALargeDocumentIsQueuedAsPreparing(): void {
		$attachment = $this->createMock(ShapeAttachment::class);
		$attachment->expects($this->never())->method('attach');

		$result = $this->request(bytes: (ShapesAttachRequest::INLINE_LIMIT_BYTES + 1), attachment: $attachment)
			->attachUrl(schema: self::schema(), url: 'https://example.org/s.ttl', options: ['provider' => 'ggm', 'userId' => 'admin', 'other' => 'x']);

		$this->assertTrue($result['queued']);
		$this->assertSame(
			[[ShaclAttachJob::class, ['schemaId' => 7, 'url' => 'https://example.org/s.ttl', 'provider' => 'ggm', 'userId' => 'admin']]],
			$this->jobs
		);
		$this->assertSame(['state' => 'preparing', 'url' => 'https://example.org/s.ttl', 'since' => 1798416000], $this->pending()->of(schemaId: 7));
	}//end testALargeDocumentIsQueuedAsPreparing()

	/**
	 * A failure keeps the URL and adds the refusal; clearing forgets it.
	 *
	 * @return void
	 */
	public function testThePendingStateRecordsAFailureAndClears(): void {
		$pending = $this->pending();
		$pending->preparing(schemaId: 7, url: 'https://example.org/s.ttl');

		$pending->failed(schemaId: 7, code: 'shapes_no_target', message: 'No shape targets it.', detail: ['classIri' => 'https://example.org/P']);
		$record = $pending->of(schemaId: 7);
		$this->assertSame('failed', $record['state']);
		$this->assertSame('shapes_no_target', $record['error']);
		$this->assertSame(['classIri' => 'https://example.org/P'], $record['detail']);
		$this->assertSame('https://example.org/s.ttl', $record['url']);

		$pending->clear(schemaId: 7);
		$this->assertNull($pending->of(schemaId: 7));
	}//end testThePendingStateRecordsAFailureAndClears()
}//end class
