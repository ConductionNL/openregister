<?php

/**
 * ExampleSetAccessLinksRefusalTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks}'s
 * row refusals and its dry-run placeholders, which no test called directly.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetAccessLinks;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * What an example set may write as an access link, and the stand-ins a dry run shows.
 */
final class ExampleSetAccessLinksRefusalTest extends TestCase {

	private ExampleSetAccessLinks $links;

	/**
	 * Build the part; the container is never reached by these calls.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$this->links = new ExampleSetAccessLinks($container);
	}//end setUp()

	/**
	 * The part names itself for messages and the record.
	 *
	 * @return void
	 */
	public function testNames(): void {
		$this->assertSame('access link', $this->links->noun());
		$this->assertSame('accessLinks', $this->links->part());
	}//end testNames()

	/**
	 * Rows a set may not write, with the reason it gives.
	 *
	 * @return array<string, array{array<string, mixed>, string}> Row, refusal.
	 */
	public static function refusedRows(): array {
		$row = ['object' => 'o-1', 'createdBy' => 'anna', 'expiresAt' => '+7 days', 'capabilities' => ['read'], 'label' => 'Voor de buren'];

		return [
			'a valid row' => [$row, ''],
			'an unknown field' => [$row + ['token' => 'x', 'owner' => 'y'], 'field "token", "owner" is not an access link field a set may write'],
			'a creator the set has not' => [['createdBy' => 'piet'] + $row, 'createdBy "piet" is no account the set creates or adopts'],
			'no creator' => [array_diff_key($row, ['createdBy' => true]), 'createdBy null is no account the set creates or adopts'],
			'a label that is no text' => [['label' => 7] + $row, 'label is not text'],
			'capabilities not a list' => [['capabilities' => 'read'] + $row, 'capabilities is not a list'],
			'an unknown capability' => [['capabilities' => ['read', 'delete']] + $row, 'capability "delete" is not one of read, comment, upload, edit'],
			'no capabilities' => [array_diff_key($row, ['capabilities' => true]), ''],
		];
	}//end refusedRows()

	/**
	 * Refusal answers the first reason a row may not be written, or '' for a valid row.
	 *
	 * @param array<string, mixed> $row      The row.
	 * @param string               $expected The refusal.
	 *
	 * @return void
	 */
	#[DataProvider('refusedRows')]
	public function testRefusal(array $row, string $expected): void {
		$this->assertSame($expected, $this->links->refusal(data: $row, users: ['anna', 'bart']));
	}//end testRefusal()

	/**
	 * A dry run gives every declared link a stable stand-in id, uuid and an invalid-domain url.
	 *
	 * @return void
	 */
	public function testDryRunPlaceholdersAreStableStandIns(): void {
		$fragment = ['app' => 'pipelinq', 'accessLinks' => [['key' => 'buren'], ['key' => 'pers kit']]];

		$links = $this->links->placeholders(fragment: $fragment, record: null);

		$this->assertSame(['buren', 'pers kit'], array_keys($links));
		$this->assertSame($links, $this->links->placeholders(fragment: $fragment, record: null), 'the same set gives the same stand-ins');
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-8[0-9a-f]{3}-[0-9a-f]{12}$/', $links['buren']['uuid']);
		$this->assertGreaterThan(0, $links['buren']['id']);
		$this->assertNotSame($links['buren']['uuid'], $links['pers kit']['uuid']);
		$this->assertSame('https://example-set.invalid/access-link/pers%20kit', $links['pers kit']['url']);

		$other = $this->links->placeholders(fragment: ['app' => 'dossiq'] + $fragment, record: null);
		$this->assertNotSame($links['buren']['uuid'], $other['buren']['uuid'], 'the app is part of the stand-in');
	}//end testDryRunPlaceholdersAreStableStandIns()

	/**
	 * After an install, a link the record does not hold is left out.
	 *
	 * @return void
	 */
	public function testInstalledPlaceholdersSkipUnrecordedLinks(): void {
		$fragment = ['app' => 'pipelinq', 'accessLinks' => [['key' => 'buren']]];

		$this->assertSame([], $this->links->placeholders(fragment: $fragment, record: ['accessLinks' => []]));
		$this->assertSame([], $this->links->placeholders(fragment: ['app' => 'pipelinq'], record: null), 'no links declared');
	}//end testInstalledPlaceholdersSkipUnrecordedLinks()
}//end class
