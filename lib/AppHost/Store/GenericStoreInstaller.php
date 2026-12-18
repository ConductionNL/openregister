<?php

/**
 * OpenRegister AppHost — Generic Store Installer
 *
 * Writes the components a resolved store item declares into the calling app's
 * register, refusing every schema its manifest does not allow.
 *
 * WHY THIS IS GENERIC AT ALL, GIVEN ADR-080 DECISION 3.
 * ------------------------------------------------------
 * That decision said install "does not generalise and SHALL NOT be pushed into
 * AppHost", because cloning an application template, enabling a connector
 * adapter and instantiating an agent template are different operations. Its
 * three worked examples of what went wrong are all about a cross-app
 * controller BASE CLASS: `extends` is resolved by the autoloader rather than
 * the container, so an absent OpenRegister 500s every route in the consuming
 * app, leaf tests cannot load the subclass, and phpstan refuses "extends
 * unknown class".
 *
 * None of that applies here. This is a service the engine owns, reached
 * through a route the leaf app ALIASES (the same mechanism GenericHealth and
 * GenericMetrics already use), with no inheritance anywhere.
 *
 * The other half of D3 — that the semantics genuinely differ — is answered by
 * making them DATA. What actually differs between apps is which schemas an
 * install may write; the operation itself was identical in every
 * implementation: refuse what the allowlist does not name, strip the remote
 * identity so the write CREATES, save, and report per component.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Store
 * @package  OCA\OpenRegister\AppHost\Store
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Store;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\BundleObjectStamp;

/**
 * Declarative install of a store item's components.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-an-install-must-refuse-every-schema-the-manifest-does-not-allow
 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-an-install-must-create-a-new-object-never-replace-one
 */
class GenericStoreInstaller {
	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface   $objectService The OpenRegister write path.
	 * @param IAppConfig      $appConfig     The declaring app's config store.
	 * @param LoggerInterface $logger        PSR logger, server-side detail only.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Install every allowed component and report every refused one.
	 *
	 * A refusal does NOT abort the install. The remaining components still
	 * arrive and the report names what did not: an item that is half
	 * configuration and half records is the registry's mistake, not a reason to
	 * deny an administrator the half they may have.
	 *
	 * @param StoreManifest        $store  The calling app's declared store config.
	 * @param array<string, mixed> $item   The resolved remote item.
	 * @param string               $target The chosen install target, '' for none.
	 *
	 * @return array{success: bool, components: array<int, array<string, string>>}
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-an-install-must-refuse-every-schema-the-manifest-does-not-allow
	 * @spec openspec/changes/store-install-target/specs/apphost-store-plane/spec.md#requirement-an-install-can-go-into-a-target-the-app-declares
	 */
	public function install(StoreManifest $store, array $item, string $target=''): array {
		$stamp  = $store->installTarget->stampFor(target: $target);
		$report = [];
		foreach ($this->components(item: $item) as $component) {
			$report[] = $this->installComponent(store: $store, component: self::stamped(stamp: $stamp, component: $component));
		}

		$failed = array_filter($report, static fn (array $row): bool => $row['status'] !== 'installed');

		return ['success' => ($failed === [] && $report !== []), 'components' => $report];
	}//end install()

	/**
	 * Apply the install target's stamp to a component's object, when it has one.
	 *
	 * @param BundleObjectStamp    $stamp     The stamp of the chosen install target.
	 * @param array<string, mixed> $component One component of the item.
	 *
	 * @return array<string, mixed> The component, its object stamped.
	 */
	private static function stamped(BundleObjectStamp $stamp, array $component): array {
		if (is_array($component['object'] ?? null) === true) {
			$component['object'] = $stamp->applyToObject(schema: (string)($component['schema'] ?? ''), object: $component['object']);
		}

		return $component;
	}//end stamped()

	/**
	 * Install one component, whatever operation it declares.
	 *
	 * An unrecognised `op` is refused for THAT component only. A component
	 * whose operation this server does not understand is the registry's
	 * mistake, not a reason to deny an administrator the components it does
	 * understand.
	 *
	 * @param StoreManifest        $store     The declared store block.
	 * @param array<string, mixed> $component One component of the item.
	 *
	 * @return array<string, string> The per-component report row.
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-a-component-must-declare-its-install-operation-defaulting-to-writing-an-object
	 */
	private function installComponent(StoreManifest $store, array $component): array {
		$op = (string)($component['op'] ?? StoreManifest::DEFAULT_INSTALL_OP);

		if ($op === 'setAppConfig') {
			return $this->setAppConfig(store: $store, component: $component);
		}

		if ($op !== StoreManifest::DEFAULT_INSTALL_OP) {
			return self::refused(
				name: (string)($component['schema'] ?? ''),
				message: 'This server does not understand that install operation.'
			);
		}

		return $this->writeObject(store: $store, component: $component);
	}//end installComponent()

	/**
	 * Write a component's object into an allowed schema.
	 *
	 * @param StoreManifest        $store     The declared store block.
	 * @param array<string, mixed> $component One component of the item.
	 *
	 * @return array<string, string>
	 */
	private function writeObject(StoreManifest $store, array $component): array {
		$slug    = (string)($component['schema'] ?? '');
		$refusal = self::objectRefusal(store: $store, component: $component);
		if ($refusal !== null) {
			return self::refused(name: $slug, message: $refusal);
		}

		return $this->saveNew(store: $store, component: $component);
	}//end writeObject()

	/**
	 * Save an allowed component's object as a NEW object in the app's register.
	 *
	 * @param StoreManifest        $store     The declared store block.
	 * @param array<string, mixed> $component A component objectRefusal() let through.
	 *
	 * @return array<string, string>
	 */
	private function saveNew(StoreManifest $store, array $component): array {
		$slug = (string)($component['schema'] ?? '');
		try {
			$this->objectService->saveObject(
				object: $this->asNewObject(object: $component['object']),
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $store->localRegister, schema: $slug))
			);
			return self::installed(name: $slug);
		} catch (Throwable $e) {
			$this->logFailure(what: sprintf('installing %s for %s', $slug, $store->appId), error: $e);
			return self::errored(name: $slug, message: 'The component could not be written.');
		}
	}//end saveNew()

	/**
	 * Why an object component may not be written; null when it may.
	 *
	 * @param StoreManifest        $store     The calling app's store manifest.
	 * @param array<string, mixed> $component The object-writing component.
	 *
	 * @return string|null The refusal message.
	 */
	private static function objectRefusal(StoreManifest $store, array $component): ?string {
		if ($store->isInstallable(slug: (string)($component['schema'] ?? '')) === false) {
			return 'This app does not allow the store to write into that schema.';
		}

		if (is_array($component['object'] ?? null) === false) {
			return 'The component declares no object to install.';
		}

		return null;
	}//end objectRefusal()

	/**
	 * Write an allowlisted config key into the DECLARING app's namespace.
	 *
	 * 🔴 The app id comes from the manifest, never from the component. A
	 * registry naming another app's namespace would otherwise be writing into
	 * an app that never opted into a store at all.
	 *
	 * @param StoreManifest        $store     The declared store block.
	 * @param array<string, mixed> $component One component of the item.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md#requirement-a-config-write-must-be-allowlisted-by-key-and-scoped-to-the-declaring-app
	 */
	private function setAppConfig(StoreManifest $store, array $component): array {
		$key     = (string)($component['key'] ?? '');
		$refusal = self::configRefusal(store: $store, component: $component);
		if ($refusal !== null) {
			return self::refused(name: $key, message: $refusal);
		}

		if ($this->writeConfig(store: $store, component: $component) === false) {
			return self::errored(name: $key, message: 'The setting could not be written.');
		}

		return self::installed(name: $key);
	}//end setAppConfig()

	/**
	 * Why a setting component may not be written; null when it may.
	 *
	 * @param StoreManifest        $store     The calling app's store manifest.
	 * @param array<string, mixed> $component The `setAppConfig` component.
	 *
	 * @return string|null The refusal message.
	 */
	private static function configRefusal(StoreManifest $store, array $component): ?string {
		if ($store->isConfigurable(key: (string)($component['key'] ?? '')) === false) {
			return 'This app does not allow the store to write that setting.';
		}

		if (is_scalar(($component['value'] ?? null)) === false) {
			// Config is a flat key-value store. Serialising a structure into it
			// produces a value the app later reads back as a string it never
			// wrote.
			return 'A setting must be a boolean, string or number.';
		}

		return null;
	}//end configRefusal()

	/**
	 * Write an allowed setting into the app's config.
	 *
	 * @param StoreManifest        $store     The calling app's store manifest.
	 * @param array<string, mixed> $component The `setAppConfig` component.
	 *
	 * @return bool Whether it was written; a failure is logged.
	 */
	private function writeConfig(StoreManifest $store, array $component): bool {
		$key = (string)($component['key'] ?? '');
		try {
			$this->appConfig->setValueString($store->appId, $key, (string)($component['value'] ?? null));
			return true;
		} catch (Throwable $e) {
			$this->logFailure(what: sprintf('setting %s for %s', $key, $store->appId), error: $e);
			return false;
		}
	}//end writeConfig()

	/**
	 * Log a failed write server-side; the report row never carries the detail.
	 *
	 * @param string    $what  What was being written, and for which app.
	 * @param Throwable $error The failure.
	 *
	 * @return void
	 */
	private function logFailure(string $what, Throwable $error): void {
		$this->logger->error(
			message: sprintf('[AppHost\\Store] %s failed: %s', $what, $error->getMessage()),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end logFailure()

	/**
	 * The report row of a component that was written.
	 *
	 * @param string $name The schema slug or config key.
	 *
	 * @return array<string, string>
	 */
	private static function installed(string $name): array {
		return ['schema' => $name, 'status' => 'installed', 'message' => ''];
	}//end installed()

	/**
	 * The report row of a component the manifest or the server refused.
	 *
	 * @param string $name    The schema slug or config key.
	 * @param string $message Why it was refused.
	 *
	 * @return array<string, string>
	 */
	private static function refused(string $name, string $message): array {
		return ['schema' => $name, 'status' => 'refused', 'message' => $message];
	}//end refused()

	/**
	 * The report row of a component whose write failed.
	 *
	 * @param string $name    The schema slug or config key.
	 * @param string $message The generic failure message.
	 *
	 * @return array<string, string>
	 */
	private static function errored(string $name, string $message): array {
		return ['schema' => $name, 'status' => 'error', 'message' => $message];
	}//end errored()

	/**
	 * Read the components a resolved item declares.
	 *
	 * A registry may ship the list as a JSON string rather than an array, the
	 * same way a workflow template stores its steps.
	 *
	 * @param array<string, mixed> $item The resolved remote object.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function components(array $item): array {
		$components = ($item['components'] ?? null);
		if (is_string($components) === true) {
			$components = json_decode($components, associative: true);
		}

		if (is_array($components) === false) {
			return [];
		}

		return array_values(array_filter($components, static fn ($c): bool => is_array($c) === true));
	}//end components()

	/**
	 * Strip every identity the remote payload carries, so an install CREATES.
	 *
	 * 🔴 WITHOUT THIS, "INSTALL" IS AN OVERWRITE PRIMITIVE.
	 *
	 * `ObjectService::saveObject()` resolves the object it is writing FROM the
	 * payload: `extractUuidAndNormalizeObject()` reads
	 * `$object['@self']['id'] ?? $object['id']` and treats a match as the uuid
	 * to UPDATE. So a store item whose component carried the uuid of this
	 * instance's live configuration would replace it rather than add one, and
	 * the write is PUT-semantic, so keys the payload omits are nulled rather
	 * than left alone. The object would not merely change, it would be gutted.
	 *
	 * The schema allowlist does not cover this. It governs WHICH schema a
	 * component may write, never whether the write creates or replaces, so an
	 * entirely legitimate component is the attack.
	 *
	 * Identity is not a remote registry's to supply. An installed item is a NEW
	 * local object, and if install ever needs to be idempotent it must key on
	 * something the app controls rather than on a remote id.
	 *
	 * @param array<string, mixed> $object The component's object.
	 *
	 * @return array<string, mixed> The object with every identity key removed.
	 */
	private function asNewObject(array $object): array {
		unset($object['id'], $object['uuid'], $object['@self']);

		return $object;
	}//end asNewObject()
}//end class
