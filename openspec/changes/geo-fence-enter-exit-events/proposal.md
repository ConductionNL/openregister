# A geo-fence fires an event when an object enters or leaves it

## Why

An app builder whose objects move, such as vehicles, has no way to react to a vehicle driving into a zone. Geo-fences already fire an event when an object is created inside one (geo-fence-create-events). The second half of REQ-GEO-010 is the move: entering and leaving on update.

## What changes

- When an object is updated and a geo-fence that lists `enter` holds the new location but not the old one, OpenRegister fires `ObjectEnteredGeoFenceEvent`.
- When a geo-fence that lists `exit` held the old location but not the new one, OpenRegister fires `ObjectExitedGeoFenceEvent`.
- Both carry the object, the geo-fence name and boundary id, and the time of the update. Webhooks can subscribe to them like to any other object event, so n8n and flows can react.
- Moving inside a geo-fence fires nothing, and neither does an update that leaves the location outside it. A quiet write fires nothing, as for webhooks.

## Impact

- `lib/Event/`: the two events.
- `lib/Search/Listener/GeoFenceMoveListener.php`: compares the old and the new location against each geo-fence on the object-updated path.
- Webhook delivery and the event catalogue name the two events.
- Tracking story: ConductionNL/openregister#17335.
