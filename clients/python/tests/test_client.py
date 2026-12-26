# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2

import base64
import json
import warnings

import httpx
import pytest

import openregister_client as orc
from openregister_client import (
    ContractWithdrawn,
    OpenRegisterClient,
    OpenRegisterError,
    UnsupportedContractVersion,
)

VERSIONS = {"versions": [{"version": "1", "status": "supported"}]}


def make(answers, seen, versions=VERSIONS, **kw):
    def handler(request: httpx.Request) -> httpx.Response:
        seen.append(request)
        if request.url.path.endswith("/api/versions"):
            return httpx.Response(200, json=versions)
        status, body, headers = answers.pop(0) if answers else (200, {}, {})
        return httpx.Response(status, content=json.dumps(body).encode(), headers=headers)

    return OpenRegisterClient("https://cloud.example.nl/", transport=httpx.MockTransport(handler), **kw)


@pytest.fixture(autouse=True)
def fresh():
    orc.reset_deprecation_notice()


def test_lists_objects_with_the_contract_header_on_every_call():
    seen = []
    client = make([(200, {"results": [{"id": "a"}], "total": 1, "page": 1, "pages": 1}, {})], seen, user="dev", password="app-pass")
    page = client.objects.list("zaken", "zaak", {"_limit": 10})
    assert page == {"results": [{"id": "a"}], "total": 1, "page": 1, "pages": 1}
    assert str(seen[-1].url) == "https://cloud.example.nl/index.php/apps/openregister/api/objects/zaken/zaak?_limit=10"
    for request in seen:
        assert request.headers["API-Version"] == "1"
        assert request.headers["User-Agent"].startswith("openregister-client-python/")
        assert request.headers["Authorization"] == "Basic " + base64.b64encode(b"dev:app-pass").decode()


def test_audit_is_read_on_its_route_and_offers_no_write():
    seen = []
    client = make([(200, [], {})], seen, token="t")
    client.audit.for_object("zaken", "zaak", "00000000-0000-0000-0000-000000000000")
    assert seen[-1].url.path == "/index.php/apps/openregister/api/objects/zaken/zaak/00000000-0000-0000-0000-000000000000/audit-trails"
    assert seen[-1].headers["Authorization"] == "Bearer t"
    public = [name for name in dir(client.audit) if not name.startswith("_")]
    assert public == ["for_object"]


def test_three_calls_on_a_deprecated_contract_warn_once():
    headers = {"Deprecation": "true", "Sunset": "2027-06-30", "Link": '</api/versions/2>; rel="successor-version"'}
    client = make([(200, {}, headers)] * 3, [])
    with warnings.catch_warnings(record=True) as caught:
        warnings.simplefilter("always")
        for _ in range(3):
            client.objects.get("zaken", "zaak", "id")
    deprecations = [w for w in caught if issubclass(w.category, DeprecationWarning)]
    assert len(deprecations) == 1
    assert "2027-06-30" in str(deprecations[0].message)
    assert "contract 2" in str(deprecations[0].message)


def test_withdrawn_contract_raises_with_successor():
    client = make([(410, {"successorVersion": 2}, {})], [])
    with pytest.raises(ContractWithdrawn) as raised:
        client.objects.get("zaken", "zaak", "id")
    assert raised.value.successor_version == "2"


def test_an_unserved_contract_is_refused_before_the_call():
    seen = []
    client = make([], seen, versions={"versions": [{"version": "2", "status": "supported"}, {"version": "1", "status": "withdrawn"}]})
    with pytest.raises(UnsupportedContractVersion) as raised:
        client.objects.list("zaken", "zaak")
    assert raised.value.served == ["2", "1"]
    assert len(seen) == 1


def test_an_error_never_carries_the_credential():
    client = make([(403, {"message": "no"}, {})], [], user="u", password="secret-pass")
    with pytest.raises(OpenRegisterError) as raised:
        client.objects.delete("zaken", "zaak", "id")
    assert raised.value.status == 403
    assert "secret-pass" not in repr(raised.value.__dict__) + str(raised.value)


def test_create_sends_json_and_search_drops_empty_parameters():
    seen = []
    client = make([(200, {"id": "n"}, {}), (200, {"results": []}, {})], seen)
    assert client.objects.create("zaken", "zaak", {"omschrijving": "a"}) == {"id": "n"}
    assert json.loads(seen[-1].content) == {"omschrijving": "a"}
    client.objects.search({"_search": "boom", "skip": None})
    assert str(seen[-1].url) == "https://cloud.example.nl/index.php/apps/openregister/api/objects?_search=boom"
    assert client.graphql_url() == "https://cloud.example.nl/index.php/apps/openregister/api/graphql"


def test_successor_from_link_reads_only_the_successor():
    assert orc.successor_from_link('</v/3>; rel="alternate", </api/versions/2>; rel="successor-version"') == "2"
    assert orc.successor_from_link('</api/versions/3>; rel="alternate"') is None
    assert orc.successor_from_link(None) is None
