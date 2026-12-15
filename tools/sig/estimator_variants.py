"""Counting variants for estimator-fit, run against a snapshot.
usage: python3 variants.py <tool.py> <app> <out.json>"""
import importlib.util, json, sys, os, pickle
spec = importlib.util.spec_from_file_location("sig", sys.argv[1]); sig = importlib.util.module_from_spec(spec); spec.loader.exec_module(sig)
app, out = sys.argv[2], sys.argv[3]
liz, why = sig.load_lizard()
cache_path = out + ".cache.pkl"
try:
    cache = pickle.load(open(cache_path, "rb"))
except Exception:
    cache = {}

class Caching(sig.UnitReader):
    def units(self, rel, lang, code):
        if rel not in cache:
            base = super().units(rel, lang, code)
            nloc = sig.code_lines(code, lang) if lang != "vue" else None
            cache[rel] = (base, nloc)
        return cache[rel][0]

class FileLevel(Caching):
    """VARIANT file_unit: code outside every function becomes one more unit (McCabe 1, 0 params)."""
    def __init__(self, lizard, langs, only_functionless=False):
        super().__init__(lizard); self.langs = langs; self.only = only_functionless
    def units(self, rel, lang, code):
        super().units(rel, lang, code)
        base, nloc = cache[rel]
        base = list(base)
        if lang in self.langs and nloc:
            n = nloc if isinstance(nloc, int) else len(nloc)
            rest = n - sum(u["nloc"] for u in base)
            if rest > 0 and (not self.only or not base):
                base.append({"file": rel, "lang": lang, "name": "<file>", "start": 1, "end": 1, "nloc": rest, "ccn": 1, "params": 0})
        return base

class SpanLines(Caching):
    """VARIANT span_lines: a unit's size is every line from signature to closing brace."""
    def units(self, rel, lang, code):
        base = super().units(rel, lang, code)
        return [dict(u, nloc=u["end"] - u["start"] + 1) if u["lang"] in self.langs else u for u in base]
    def __init__(self, lizard, langs):
        super().__init__(lizard); self.langs = langs

class SpanAndFile(FileLevel):
    """span_lines plus file-level units."""
    def units(self, rel, lang, code):
        base = super().units(rel, lang, code)
        return [dict(u, nloc=u["end"] - u["start"] + 1) if u["lang"] in self.langs and u["name"] != "<file>" else u for u in base]

variants = {
    "baseline": Caching(liz),
    "file_unit_php": FileLevel(liz, {"php"}),
    "file_unit_php_functionless": FileLevel(liz, {"php"}, True),
    "file_unit_php_js": FileLevel(liz, {"php", "javascript", "typescript"}),
    "span_lines_php": SpanLines(liz, {"php"}),
    "span_lines_all": SpanLines(liz, {"php", "javascript", "typescript", "vue"}),
    "span_lines_and_file_unit_php": SpanAndFile(liz, {"php"}),
}
only = set(os.environ.get("VARIANTS", "").split(",")) - {""}
if only:
    variants = {k: v for k, v in variants.items() if k in only}
res = {}
for name, reader in variants.items():
    r = sig.build_report(app, liz, None, reader=reader)
    rt = r["rating"]["properties"]
    res[name] = {p: rt[p]["rating"] for p in ("unit_size", "unit_complexity", "unit_interfacing")}
    res[name]["overall"] = r["rating"]["overall"]["range"]
    res[name]["php_unit_size_profile"] = [ (b["above"], b["share"]) for b in r["languages"]["php"]["unit_size"]]
    print(name, json.dumps(res[name]), flush=True)
    pickle.dump(cache, open(cache_path, "wb"))
json.dump(res, open(out, "w"), indent=1)
