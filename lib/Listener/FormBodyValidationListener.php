<?php

/**
 * FormBodyValidationListener: refuse a form object whose config the manifest validator rejects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Service\Form\FormBodyValidator;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Throwable;

/**
 * A `form` object's `config` is a manifest-v2 form page config, judged on write
 * by {@see FormBodyValidator} (the schema validateManifestV2() compiles). A
 * config the validator rejects is refused with its findings; a form without a
 * config is left alone, because a draft form may not have fields yet.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
 */
class FormBodyValidationListener implements IEventListener {

	/**
	 * The register a form lives in.
	 *
	 * @var string
	 */
	public const REGISTER = 'forms';

	/**
	 * The schema slug of a form.
	 *
	 * @var string
	 */
	public const SCHEMA = 'form';

	/**
	 * The error code a refused save carries.
	 *
	 * @var string
	 */
	public const ERROR_CODE = 'form-config-invalid';

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface   $schemas   Reads the written object's schema.
	 * @param RegisterMapperInterface $registers Reads the written object's register.
	 * @param FormBodyValidator       $validator Judges the config.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly RegisterMapperInterface $registers,
		private readonly FormBodyValidator $validator,
	) {
	}//end __construct()

	/**
	 * Judge a form on create and on update.
	 *
	 * @param Event $event The object event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
	 */
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			$this->validate(event: $event, object: $event->getObject());
			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			$this->validate(event: $event, object: $event->getNewObject());
		}
	}//end handle()

	/**
	 * Refuse the save when the object is a form whose config does not validate.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The event to refuse.
	 * @param ObjectEntity                            $object The written object.
	 *
	 * @return void
	 */
	protected function validate(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $object): void {
		$data   = $object->getObject();
		$config = ($data['config'] ?? null);
		if (is_array($config) === false) {
			return;
		}

		$schema = $this->slugOf(
			find: fn (string $ref) => $this->schemas->find($ref, _rbac: false, _multitenancy: false),
			reference: (string)$object->getSchema()
		);
		if ($schema !== null && $schema !== self::SCHEMA) {
			return;
		}

		$register = $this->slugOf(
			find: fn (string $ref) => $this->registers->find($ref, _rbac: false, _multitenancy: false),
			reference: (string)$object->getRegister()
		);
		if ($register !== null && $register !== self::REGISTER) {
			return;
		}

		if ($schema === null || $register === null) {
			$this->refuse(
				event: $event,
				message: 'The object could not be checked against the form rules, so it was not saved: its schema or register could not be read.',
				findings: []
			);
			return;
		}

		$findings = self::withoutEmptyObjects(findings: $this->validator->validate(config: $config), config: $config);
		if ($findings === []) {
			return;
		}

		$this->refuse(
			event: $event,
			message: 'The form cannot be saved: ' . implode('; ', array_column($findings, 'message')),
			findings: $findings
		);
	}//end validate()

	/**
	 * Drop the type findings on a value stored as an empty array.
	 *
	 * A stored object reads back as PHP arrays, so an empty `{}` the author
	 * wrote arrives as `[]` and would fail a "must be object" rule it never broke.
	 *
	 * @param list<array{path: string, keyword: string, message: string}> $findings The validator's findings.
	 * @param array<mixed>                                                $config   The config as stored.
	 *
	 * @return list<array{path: string, keyword: string, message: string}> The findings that stand.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-form-body-must-validate-through-the-canonical-manifest-validator
	 */
	public static function withoutEmptyObjects(array $findings, array $config): array {
		$kept = [];
		foreach ($findings as $finding) {
			if ($finding['keyword'] === 'type' && self::valueAt(config: $config, path: $finding['path']) === []) {
				continue;
			}

			$kept[] = $finding;
		}

		return $kept;
	}//end withoutEmptyObjects()

	/**
	 * The value at a finding's path (`config/fields/0/validation`), or null.
	 *
	 * @param array<mixed> $config The config.
	 * @param string       $path   The path from `config`.
	 *
	 * @return mixed The value, or null when the path does not resolve.
	 */
	private static function valueAt(array $config, string $path): mixed {
		$segments = explode('/', $path);
		array_shift($segments);
		$value = $config;
		foreach ($segments as $segment) {
			if (is_array($value) === false || array_key_exists($segment, $value) === false) {
				return null;
			}

			$value = $value[$segment];
		}

		return $value;
	}//end valueAt()

	/**
	 * Stop the save with the reason and the findings.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent                       $event    The event.
	 * @param string                                                        $message  The reason.
	 * @param list<array{path: string, keyword: string, message: string}> $findings The findings.
	 *
	 * @return void
	 */
	private function refuse(ObjectCreatingEvent|ObjectUpdatingEvent $event, string $message, array $findings): void {
		$event->setErrors(['code' => self::ERROR_CODE, 'message' => $message, 'findings' => $findings]);
		$event->stopPropagation();
	}//end refuse()

	/**
	 * The slug of a schema or register reference.
	 *
	 * @param callable $find      Finds the entity by reference.
	 * @param string   $reference The id, uuid or slug.
	 *
	 * @return string|null The slug, '' when it does not exist, null when it could not be read.
	 */
	private function slugOf(callable $find, string $reference): ?string {
		if ($reference === '') {
			return '';
		}

		try {
			return (string)$find($reference)->getSlug();
		} catch (DoesNotExistException) {
			return '';
		} catch (Throwable) {
			return null;
		}
	}//end slugOf()
}//end class
