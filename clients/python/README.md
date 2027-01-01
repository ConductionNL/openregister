# openregister-client

The official OpenRegister client for Python. List, read, create, update and delete objects, search across schemas, work with an object's files, and read its audit log, without writing HTTP calls by hand.

```python
from openregister_client import OpenRegisterClient

with OpenRegisterClient("https://cloud.example.nl", user="me", password=app_password) as client:
    page = client.objects.list("zaken", "zaak", {"_limit": 10})
    print(page["total"])
```

Library major 1 speaks OpenRegister API contract 1 and sends `API-Version: 1` on every call. It refuses an instance that does not serve contract 1 (`UnsupportedContractVersion`), warns once per process with a `DeprecationWarning` when the contract is deprecated, and raises `ContractWithdrawn` with `successor_version` when it is withdrawn. Credentials are an app password or a bearer `token`; the client never stores one and never puts it in an error.

Run the tests with `pip install -e '.[test]' && pytest`. The library lives in the OpenRegister repository under `clients/python` and publishes from here (decision on ConductionNL/openregister#16992, 26 Dec 2026).

## Contract suite

Run the contract suite against an instance with an administrator app password; it creates and removes its own register and schema:

    openregister-client contract-test --base-url https://cloud.example.nl --user admin --password <app password>
