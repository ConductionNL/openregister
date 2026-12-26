import warnings

import httpx
import pytest

from openregister_client import (
    ApiError,
    ContractWithdrawn,
    OpenRegisterClient,
    UnsupportedContractVersion,
)

VERSIONS = {"versions": [{"version": "1", "status": "supported"}]}


def make(
    handler: "httpx.MockTransport | None" = None, answer: httpx.Response | None = None
) -> tuple[OpenRegisterClient, list[httpx.Request]]:
    seen: list[httpx.Request] = []

    def respond(request: httpx.Request) -> httpx.Response:
        seen.append(request)
        if request.url.path.endswith("/api/versions"):
            return httpx.Response(200, json=VERSIONS)
        return answer or httpx.Response(200, json={"results": [], "total": 0, "page": 1, "pages": 1})

    client = OpenRegisterClient(
        "https://cloud.example.org/", username="u", password="secret", transport=httpx.MockTransport(respond)
    )
    return client, seen


def test_list_sends_version_header_and_user_agent() -> None:
    client, seen = make()
    client.objects.list("zaken", "zaak", {"_limit": 10})
    call = seen[-1]
    assert call.url.path == "/index.php/apps/openregister/api/objects/zaken/zaak"
    assert call.url.query == b"_limit=10"
    assert call.headers["API-Version"] == "1"
    assert call.headers["User-Agent"].startswith("openregister-client-python/1.0.0")


def test_audit_is_read_only() -> None:
    client, seen = make()
    client.audit.for_object("zaken", "zaak", "00000000-0000-0000-0000-000000000000")
    assert seen[-1].url.path.endswith("/objects/zaken/zaak/00000000-0000-0000-0000-000000000000/audit-trails")
    assert [n for n in dir(client.audit) if not n.startswith("_")] == ["for_object"]


def test_deprecation_warns_once() -> None:
    answer = httpx.Response(
        200,
        json={"results": []},
        headers={
            "Deprecation": "true",
            "Sunset": "Wed, 30 Jun 2027 00:00:00 GMT",
            "Link": '</apps/openregister/api/versions/2/oas>; rel="successor-version"',
        },
    )
    client, _ = make(answer=answer)
    with warnings.catch_warnings(record=True) as caught:
        warnings.simplefilter("always")
        for _ in range(3):
            client.objects.list("a", "b")
    messages = [str(w.message) for w in caught if issubclass(w.category, DeprecationWarning)]
    assert len(messages) == 1
    assert "30 Jun 2027" in messages[0] and "version 2" in messages[0]


def test_withdrawn_names_successor() -> None:
    client, _ = make(answer=httpx.Response(410, json={"successorVersion": "2"}))
    with pytest.raises(ContractWithdrawn) as info:
        client.objects.get("zaken", "zaak", "x")
    assert info.value.successor_version == "2"


def test_unsupported_contract() -> None:
    transport = httpx.MockTransport(
        lambda r: httpx.Response(200, json={"versions": [{"version": "2", "status": "supported"}]})
    )
    client = OpenRegisterClient("https://x", token="t", transport=transport)
    with pytest.raises(UnsupportedContractVersion):
        client.objects.list("a", "b")


def test_error_never_carries_credentials() -> None:
    client, _ = make(answer=httpx.Response(403, json={"message": "nope"}))
    with pytest.raises(ApiError) as info:
        client.objects.get("a", "b", "c")
    assert info.value.status == 403
    assert "secret" not in str(info.value) and "secret" not in repr(info.value.body)


def test_requires_credentials() -> None:
    with pytest.raises(ValueError):
        OpenRegisterClient("https://x")
