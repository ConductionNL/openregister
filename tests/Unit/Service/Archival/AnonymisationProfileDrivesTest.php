<?php

/**
 * The archival anonymisation treats the properties the schema's profile declares, never the ones a request names.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\AnonymisationProfile;
use OCA\OpenRegister\Service\Archival\AnonymisationProfileSource;
use OCA\OpenRegister\Service\Archival\AnonymisationRecord;
use OCA\OpenRegister\Service\Archival\AnonymisationRun;
use OCA\OpenRegister\Service\Archival\AnonymisationSubject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * A run plans from the subject's profile annotation; nothing the caller passes can widen it.
 */
final class AnonymisationProfileDrivesTest extends TestCase {

	/**
	 * A request that names properties outside the profile still gets only the profile's properties treated.
	 *
	 * The request's own property list rides along in the annotation and the payload, the two places a caller
	 * could put it; the plan ignores both and treats exactly the profile's `naam` and `postcode`.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#scenario-the-profile-drives-it-not-the-request
	 *
	 * @return void
	 */
	public function testOnlyTheProfilesPropertiesAreTreated(): void {
		$payload = [
			'naam'       => 'Fatima El-Amrani',
			'postcode'   => '1012 AB',
			'bsn'        => '123456782',
			'zaaknummer' => 'ZK-2026-0041',
			'properties' => ['bsn', 'zaaknummer'],
		];
		$annotation = [
			AnonymisationProfile::ANNOTATION_KEY => [
				'naam'     => ['treatment' => AnonymisationProfile::REMOVE],
				'postcode' => ['treatment' => AnonymisationProfile::FIXED, 'value' => 'onbekend'],
			],
			'properties' => ['bsn', 'zaaknummer'],
		];

		$plan = (new AnonymisationRun())->plan(
			subject: new AnonymisationSubject(
				record: new AnonymisationRecord(objectUuid: 'obj-1', payload: $payload),
				profile: new AnonymisationProfileSource(annotation: $annotation, profileName: 'zaak-statistiek')
			),
			salt: 'instance-salt'
		);

		$changed = $plan->changedProperties;
		sort($changed);
		$this->assertSame(['naam', 'postcode'], $changed);
		$this->assertSame(['bsn', 'properties', 'zaaknummer'], $plan->keptProperties);
		$this->assertArrayNotHasKey('naam', $plan->after);
		$this->assertSame('onbekend', $plan->after['postcode']);
		$this->assertSame('123456782', $plan->after['bsn']);
		$this->assertSame('ZK-2026-0041', $plan->after['zaaknummer']);
	}//end testOnlyTheProfilesPropertiesAreTreated()

	/**
	 * The plan's entry point takes the subject and the salt only: there is no parameter a request could name properties in.
	 *
	 * @spec openspec/specs/gdpr-data-subject-rights/spec.md#scenario-the-profile-drives-it-not-the-request
	 *
	 * @return void
	 */
	public function testThePlanTakesNoPropertyListFromTheCaller(): void {
		$parameters = array_map(
			static fn (\ReflectionParameter $parameter): string => $parameter->getName(),
			(new ReflectionClass(AnonymisationRun::class))->getMethod('plan')->getParameters()
		);
		$this->assertSame(['subject', 'salt'], $parameters);

		$names = static fn (string $class): array => array_map(
			static fn (\ReflectionProperty $property): string => $property->getName(),
			(new ReflectionClass($class))->getProperties()
		);
		$this->assertSame(['record', 'profile'], $names(AnonymisationSubject::class));
		$this->assertSame(['objectUuid', 'payload'], $names(AnonymisationRecord::class));
		$this->assertSame(['annotation', 'profileName'], $names(AnonymisationProfileSource::class));
	}//end testThePlanTakesNoPropertyListFromTheCaller()
}//end class
