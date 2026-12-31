<?php

/**
 * Unit tests for FlowEntityReadRequest.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowEntityReadRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An entity read is asked for only with a resolved reference, on behalf of the run's actor.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowEntityReadRequest::class)]
class FlowEntityReadRequestTest extends TestCase {

	public function testTheTemplateIsRenderedTrimmedAndReadAsTheRunAsUser(): void {
		$request = FlowEntityReadRequest::forItem(
			entityType: 'user',
			template: ' {{owner.id}} ',
			json: ['owner' => ['id' => 'alice']],
			context: ['runAs' => ' bob ', 'triggeredBy' => 'carol']
		);

		$this->assertNotNull($request);
		$this->assertSame('user', $request->entityType);
		$this->assertSame('alice', $request->reference);
		$this->assertSame('bob', $request->actor);
	}

	public function testWithoutRunAsTheTriggeringUserIsTheActor(): void {
		$request = FlowEntityReadRequest::forItem(entityType: 'group', template: 'admins', json: [], context: ['runAs' => '  ', 'triggeredBy' => 'carol']);

		$this->assertSame('carol', $request?->actor);
		$this->assertSame('admins', $request?->reference);
	}

	public function testWithNoActorAtAllTheActorIsEmpty(): void {
		$request = FlowEntityReadRequest::forItem(entityType: 'group', template: 'admins', json: [], context: []);

		$this->assertSame('', $request?->actor);
	}

	public function testAnUnresolvedPlaceholderGivesNoRequest(): void {
		$this->assertNull(FlowEntityReadRequest::forItem(entityType: 'user', template: '{{missing.path}}', json: [], context: ['runAs' => 'bob']));
	}

	public function testAnEmptyReferenceGivesNoRequest(): void {
		$this->assertNull(FlowEntityReadRequest::forItem(entityType: 'user', template: '{{name}}', json: ['name' => '   '], context: ['runAs' => 'bob']));
	}

	public function testANonScalarReferenceGivesNoRequest(): void {
		$json = ['owner' => ['id' => 'alice']];

		$this->assertNull(FlowEntityReadRequest::forItem(entityType: 'user', template: '{{owner}}', json: $json, context: ['runAs' => 'bob']));
	}
}//end class
