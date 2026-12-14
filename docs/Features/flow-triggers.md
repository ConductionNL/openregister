# Starting a flow from a date or from another system

Besides the object-change trigger, a flow can start in two more ways:

- **From a date** (`openregister.trigger-calendar`): a run starts when a date on a record comes due, optionally shifted by an offset.
- **From another system** (`openregister.trigger-webhook`): a run starts when another system posts a signed call to the flow's own address.

Both are entry nodes in the flow editor. Neither runs as the person who built the flow: each names the account its runs act as in `runAs`.

## Starting a flow from a date

| Setting | Meaning |
| --- | --- |
| `register`, `schema` | The records to watch. |
| `dateProperty` | A property of the schema with format `date` or `date-time`. |
| `offset` | An ISO 8601 duration from that date: `-P30D` is thirty days before, `P1W` a week after, `P0D` the date itself. |
| `workingCalendar` | Optional. When set, the offset is counted in that calendar's working time, so weekends and holidays are skipped. |
| `runAs` | The account the runs act as. |

How it behaves:

- Every record of the schema gets a due moment: its date plus the offset. Changing the date moves the moment; clearing the date or deleting the record removes it.
- A background job checks every five minutes and starts one run for each moment that has come due. A record starts at most one run per date value, also when the job runs on more than one server.
- When a trigger is switched on, moments that already lie in the past are skipped, not fired all at once. The number skipped is counted on the flow.

## Starting a flow from another system

Saving a flow with an incoming-webhook trigger gives the trigger:

- an **address**: `POST /index.php/apps/openregister/api/flows/hooks/{token}`, where `{token}` is random;
- a **signing secret**, stored encrypted outside the flow.

The save answer carries both **once**, under `webhookSecrets`, keyed by the node id:

```json
{
  "webhookSecrets": {
    "start": {
      "address": "/index.php/apps/openregister/api/flows/hooks/3f9c...e1",
      "secret": "c2b7...9a"
    }
  }
}
```

No later read of the flow returns the secret. Copy it into the calling system straight away. To replace it, tick **Rotate the signing secret on save** and save the flow: the new secret is shown once and calls signed with the old one are refused from then on.

### Calling the address

The caller sends a JSON body and signs the raw body bytes with HMAC-SHA256 using the secret:

| Header | Value |
| --- | --- |
| `Content-Type` | `application/json` |
| `X-OpenRegister-Signature` | The hex HMAC-SHA256 of the raw body, optionally prefixed `sha256=`. |
| `X-Delivery-Id` | Optional. A unique id per delivery; a repeat within 24 hours answers with the first run and starts nothing new. |

Answers:

| Status | When |
| --- | --- |
| `202` with `{"runId": "..."}` | The run is queued; the body is the run's input. |
| `400` | The body is not JSON. |
| `401` | The trigger asks for the shared secret and the call did not send the right one. |
| `404` | Anything else refused: an unknown address, a bad signature, an unknown authentication method, a disabled flow or a run that could not start. The answer is the same in every case, so a caller cannot probe which one applied. |
| `413` | The body is larger than 1 MB. |

The size limit is checked first, then the caller's proof, and only then is the body parsed. A refused call starts no run. The address is rate limited for anonymous callers.

### How the caller proves itself

The trigger's **How the caller proves itself** setting (`authentication` in the node config):

| Value | The caller sends |
| --- | --- |
| `signature` (also when left empty) | `X-OpenRegister-Signature`: the HMAC-SHA256 of the body with the trigger's secret. |
| `secret` | `X-OpenRegister-Secret`: the trigger's secret itself. Use it only over HTTPS, for callers that cannot sign. |
| `none` | Nothing. Anyone who knows the address can start a run. Only when you choose it. |

Any other value is refused when the flow is saved, and a stored one refuses every call. A trigger never falls back to `none`.

### What the flow sees of the call

The run context carries the call under `request`:

| Key | Holds |
| --- | --- |
| `request.method` | `POST`. |
| `request.path` | What follows the token in the address: a call to `.../hooks/<token>/orders/A-1042` gives `orders/A-1042`. |
| `request.segments` | The path split on `/`: `["orders", "A-1042"]`. |
| `request.query` | The query parameters. |
| `request.headers` | The headers, lower-cased. `Authorization`, `Cookie` and the two proof headers are left out. |
| `request.body` | The decoded JSON body (also the run's input, as before). |

A condition or template reads them like any context value, for example `{"var": "context.request.segments.1"}` for the id in the path. A run started by hand with the same `context.request` walks the same way: nothing in a flow reads the HTTP request any other way.

### Answering the caller

By default a call is queued and answered `202` with the run id. To answer with a result instead, give the trigger a `response` and set the flow's execution mode to `sync` (a flow that declares a response and runs asynchronously is refused when you save it):

```json
{
  "authentication": "signature",
  "response": {
    "status": 200,
    "headers": { "X-Order": "A-1042" },
    "body": { "var": "json" }
  }
}
```

The run then executes inside the call. `body` is a JSONLogic expression over `json` (the first item where the run ended), `items` (every item) and `context`; left out, the body is the first item. `status` is 200 to 599, and `Content-Length`, `Transfer-Encoding`, `Connection` and `Set-Cookie` cannot be set. A run that fails or does not finish answers `500` with `{"error", "runId", "status"}`, never a success with an empty body.

### Signing example

```bash
SECRET='c2b7...9a'
URL='https://cloud.example.com/index.php/apps/openregister/api/flows/hooks/3f9c...e1'
BODY='{"case":"2026-0042","status":"received"}'

SIG=$(printf '%s' "$BODY" | openssl dgst -sha256 -hmac "$SECRET" -hex | sed 's/^.* //')

curl -sS -X POST "$URL" \
  -H 'Content-Type: application/json' \
  -H "X-OpenRegister-Signature: sha256=$SIG" \
  -H 'X-Delivery-Id: 2026-0042-received' \
  --data-binary "$BODY"
```

The same in PHP:

```php
$body      = json_encode(['case' => '2026-0042', 'status' => 'received']);
$signature = 'sha256=' . hash_hmac('sha256', $body, $secret);
```

Sign exactly the bytes you send: re-encoding the JSON after signing (spacing, key order) breaks the signature.
