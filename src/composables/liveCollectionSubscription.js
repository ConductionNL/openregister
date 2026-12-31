/*!
 * The live collection subscription of a register+schema view
 * (adopt-live-updates-ui, dashboard-live-updates): the methods that follow
 * one or-collection-{register}-{schema} scope through the package object
 * store's liveUpdatesPlugin — notify_push when available, visibility-gated
 * polling otherwise. Events are refetch hints only.
 *
 * Spread into a component's `methods`; the component keeps the state in its
 * own data: liveHandle, liveType, livePendingType (an in-flight subscribe,
 * so a concurrent same-scope call does not double-subscribe) and liveEpoch
 * (invalidates in-flight resolutions after a release: scope change or
 * destroy).
 *
 * @spec openspec/specs/realtime-updates/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { ensureTypeWithSlugs, slugsOfPair } from '../store/objectTypeSlugs.js'
import { objectStore, registerStore, schemaStore } from '../store/store.js'

/**
 * Give a type another view registered the register and schema slugs the
 * stores hold, so subscribe() does not read them again.
 *
 * @spec openspec/changes/archive/2026-12-11-object-page-shares-its-context-reads/tasks.md
 * @param {string} type The collection type
 * @param {object} known Its registry entry: { register, schema, ... }
 * @return {void}
 */
function fillKnownTypeSlugs(type, known) {
	const slugs = slugsOfPair(
		{ register: registerStore.registerItem, schema: schemaStore.schemaItem },
		known,
	)
	ensureTypeWithSlugs(objectStore, {
		type,
		register: known.register,
		schema: known.schema,
		slugs,
	})
}

/**
 * Register the type for the register and schema in scope, with their slugs
 * too, so subscribe() does not read the register and schema again to learn
 * them.
 *
 * @spec openspec/specs/realtime-updates/spec.md
 * @param {string} type The collection type
 * @return {boolean} False when the register or schema is not in scope
 */
function registerCurrentPairType(type) {
	const registerId = registerStore.registerItem?.id
	const schemaId = schemaStore.schemaItem?.id
	if (!registerId || !schemaId) {
		return false
	}
	objectStore.registerObjectType(type, schemaId, registerId, {
		registerSlug: registerStore.registerItem?.slug || null,
		schemaSlug: schemaStore.schemaItem?.slug || null,
	})
	return true
}

/**
 * Build the live collection methods.
 *
 * @spec openspec/specs/realtime-updates/spec.md
 * @param {object} options How the view differs
 * @param {string} options.tag Log prefix of the view, e.g. '[ObjectsList]'
 * @param {function(object): string} options.currentType (vm) => the collection type to follow, '' for none
 * @param {function(object): void} [options.onRelease] (vm) => extra cleanup when the subscription is released
 * @return {object} Methods: syncLiveSubscription, releaseLiveSubscription and their helpers
 */
export function liveCollectionMethods({ tag, currentType, onRelease }) {
	return {
		/**
		 * Follow the current scope: idempotent per type, releases the previous
		 * subscription when the scope changes, no-op without a scope.
		 *
		 * @spec openspec/specs/realtime-updates/spec.md
		 * @return {Promise<void>}
		 */
		async syncLiveSubscription() {
			if (typeof objectStore.subscribe !== 'function') {
				return
			}
			const type = currentType(this)
			if (!type) {
				this.releaseLiveSubscription()
				return
			}
			if (this.isLiveFor(type)) {
				return
			}
			await this.resubscribeLiveCollection(type)
		},

		/**
		 * Drop the current subscription and subscribe to the type; a failed
		 * subscribe is reported.
		 *
		 * @param {string} type The object type
		 * @return {Promise<void>}
		 */
		async resubscribeLiveCollection(type) {
			this.releaseLiveSubscription()
			try {
				await this.subscribeLive(type)
			} catch (e) {
				this.liveFailed(type, e)
			}
		},

		/**
		 * Whether this scope is already followed, or a subscribe for it is in
		 * flight (re-subscribing would leak the first handle).
		 *
		 * @spec openspec/specs/realtime-updates/spec.md
		 * @param {string} type The collection type
		 * @return {boolean} Whether to leave the subscription as it is
		 */
		isLiveFor(type) {
			return (
				Boolean(this.liveHandle && this.liveType === type)
				|| this.livePendingType === type
			)
		},

		/**
		 * Register the collection type with the store when it is not known
		 * yet, so the subscription does not depend on another view's timing.
		 * A type another view registered without the register and schema
		 * slugs (the record page, for its object subscription) gets the slugs
		 * the stores hold, so subscribe() does not read them again.
		 *
		 * @spec openspec/specs/realtime-updates/spec.md
		 * @spec openspec/changes/archive/2026-12-11-object-page-shares-its-context-reads/tasks.md
		 * @param {string} type The collection type
		 * @return {boolean} False when the register or schema is not in scope
		 */
		ensureLiveObjectType(type) {
			const known = objectStore.objectTypeRegistry?.[type]
			if (known) {
				fillKnownTypeSlugs(type, known)
				return true
			}
			return (
				objectStore.objectTypes.includes(type)
				|| registerCurrentPairType(type)
			)
		},

		/**
		 * Subscribe to the collection type and keep the handle, unless the
		 * type cannot be registered, or the subscription was released while it
		 * was in flight: then the stale handle is dropped instead of leaked.
		 *
		 * @spec openspec/specs/realtime-updates/spec.md
		 * @param {string} type The collection type
		 * @return {Promise<void>}
		 */
		async subscribeLive(type) {
			if (!this.ensureLiveObjectType(type)) {
				return
			}
			const epoch = this.liveEpoch
			this.livePendingType = type
			this.liveType = type
			const handle = await objectStore.subscribe(type)
			this.clearLivePending(type)
			if (this.liveEpoch !== epoch) {
				objectStore.unsubscribe(handle)
				return
			}
			this.liveHandle = handle
		},

		/**
		 * Forget the pending subscribe for a type, unless a newer one replaced it.
		 *
		 * @spec openspec/specs/realtime-updates/spec.md
		 * @param {string} type The collection type
		 * @return {void}
		 */
		clearLivePending(type) {
			if (this.livePendingType === type) {
				this.livePendingType = ''
			}
		},

		/**
		 * Reset the live state after a subscribe that threw.
		 *
		 * @spec openspec/specs/realtime-updates/spec.md
		 * @param {string} type The collection type
		 * @param {Error|string|null} e What was thrown
		 * @return {void}
		 */
		liveFailed(type, e) {
			this.clearLivePending(type)
			this.liveHandle = null
			this.liveType = ''
			// eslint-disable-next-line no-console -- the views logged this warning before the extraction
			console.warn(`${tag} live subscription failed:`, e?.message ?? e)
		},

		/**
		 * Release the current subscription, if any, and invalidate any
		 * in-flight subscribe (its resolution unsubscribes itself via the
		 * epoch check).
		 *
		 * @spec openspec/specs/realtime-updates/spec.md
		 * @return {void}
		 */
		releaseLiveSubscription() {
			this.liveEpoch += 1
			this.livePendingType = ''
			if (onRelease) {
				onRelease(this)
			}
			if (this.liveHandle && typeof objectStore.unsubscribe === 'function') {
				objectStore.unsubscribe(this.liveHandle)
			}
			this.liveHandle = null
			this.liveType = ''
		},
	}
}

/**
 * The lifecycle of the live collection subscription: re-scope when the
 * view's `liveCollectionType` computed changes, release on unmount. The view
 * defines `liveCollectionType` and spreads liveCollectionMethods() into its
 * methods.
 *
 * @spec openspec/specs/realtime-updates/spec.md
 */
export const liveCollectionLifecycle = {
	watch: {
		/**
		 * Re-scope the live collection subscription when the scope changes.
		 *
		 * @spec openspec/specs/realtime-updates/spec.md
		 */
		liveCollectionType() {
			this.syncLiveSubscription()
		},
	},

	/**
	 * Lifecycle hook: release the live collection subscription on unmount.
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 * @return {void}
	 */
	beforeUnmount() {
		this.releaseLiveSubscription()
	},
}
