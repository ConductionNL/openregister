# openregister-client

Python client for the Open Register API. Library major N speaks contract version N and sends `API-Version: N` on every call.

```python
from openregister_client import OpenRegisterClient

with OpenRegisterClient("https://cloud.example.org", username="me", password=APP_PASSWORD) as client:
    page = client.objects.list("zaken", "zaak", {"_limit": 10})
```

Typed models: `pip install "openregister-client[generate]"`, then `openregister-client generate --url https://cloud.example.org --register zaken --out or_models.py` with `OPENREGISTER_USER` and `OPENREGISTER_PASSWORD` (or `OPENREGISTER_TOKEN`) set.

The client warns once with `DeprecationWarning` about a deprecated contract, raises `ContractWithdrawn` on a 410 and `UnsupportedContractVersion` when the instance does not serve its version. Credentials are never logged or put in errors.
