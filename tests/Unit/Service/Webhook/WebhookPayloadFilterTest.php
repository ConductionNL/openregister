<?php

/**
 * Unit tests for WebhookPayloadFilter.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Webhook
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-event-filtering-must-support-register-schema-and-property-level-conditions
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Webhook;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Service\Webhook\WebhookPayloadFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A payload passes when every filter matches; a disabled webhook or a failed filter is a skip with its reason.
 */
#[CoversClass(WebhookPayloadFilter::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
final class WebhookPayloadFilterTest extends TestCase {

	/**
	 * An enabled webhook with the given filters.
	 *
	 * @param array $filters The filters.
	 * @param bool  $enabled Whether the webhook is enabled.
	 *
	 * @return Webhook
	 */
	private static function webhook(array $filters, bool $enabled = true): Webhook {
		$webhook = new Webhook();
		$webhook->setEnabled($enabled);
		$webhook->setFilters(json_encode($filters));

		return $webhook;
	}

	/**
	 * Filters against the payload `{action: create, object: {schema: 7, tags: null}}`.
	 *
	 * @return array<string, array{0: array, 1: bool}>
	 */
	public static function cases(): array {
		return [
			'no filters'                 => [[], true],
			'a matching value'           => [['action' => 'create'], true],
			'another value'              => [['action' => 'delete'], false],
			'a nested key'               => [['object.schema' => 7], true],
			'a nested key, strict type'  => [['object.schema' => '7'], false],
			'one of a list'              => [['action' => ['update', 'create']], true],
			'none of a list'             => [['action' => ['update', 'delete']], false],
			'a missing key'              => [['object.register' => 1], false],
			'a key into a scalar'        => [['action.length' => 6], false],
			'every filter must match'    => [['action' => 'create', 'object.schema' => 8], false],
		];
	}

	/**
	 * Each filter shape decides whether the payload passes.
	 *
	 * @param array $filters  The filters.
	 * @param bool  $expected Whether the payload passes.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testFiltersDecideWhetherThePayloadPasses(array $filters, bool $expected): void {
		$payload = ['action' => 'create', 'object' => ['schema' => 7, 'tags' => null]];

		$this->assertSame($expected, (new WebhookPayloadFilter())->passes(webhook: self::webhook($filters), payload: $payload));
	}

	/**
	 * A disabled webhook is skipped before its filters are read; a failed filter is its own skip.
	 *
	 * @return void
	 */
	public function testTheSkipReasonNamesWhyADeliveryIsSkipped(): void {
		$filter = new WebhookPayloadFilter();

		$this->assertSame(
			'[WebhookService] Webhook is disabled, skipping delivery',
			$filter->skipReason(webhook: self::webhook(['action' => 'create'], enabled: false), payload: ['action' => 'create'])
		);
		$this->assertSame(
			'[WebhookService] Webhook filters did not match, skipping delivery',
			$filter->skipReason(webhook: self::webhook(['action' => 'delete']), payload: ['action' => 'create'])
		);
		$this->assertNull($filter->skipReason(webhook: self::webhook(['action' => 'create']), payload: ['action' => 'create']));
	}
}
