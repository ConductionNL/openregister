"""Call-level module fan-in for estimator-fit (PHP, lib/ only).

usage: python3 estimator_fanin.py <snapshot checkout> [props|declared|magic] [--const]

The external scan's fan-in of a module counts incoming invocations, not the
files that import it: on c14c238 it lists ObjectRef.php with fan-in 179 (179
`new ObjectRef(` sites in 69 files) and AbstractTool.php with 59 (the `$this->`
and `parent::` calls of its five subclasses into its methods). This counts, per
target file, every call site in another file:
  new X(...), X::method(...), X::CONST (--const), parent::m(), $this->m() into an
  inherited method, and $var->m() / $this->prop->m() where the type of $var or
  prop is a declared class:
    props     only typed properties and promoted constructor parameters,
    declared  also typed parameters and `$x = new X` locals,
    magic     as declared, and calls to undeclared (magic) methods count too.
Prints the fan-in of the four modules the scan names, the coupling profile
(share of module lines with fan-in above 10 / 20 / 50) and the rating."""
import collections
import importlib.util
import os
import re
import sys

HERE = os.path.dirname(os.path.abspath(__file__))


def strip(src):
    """PHP source without comments and string contents."""
    src = re.sub(r"/\*.*?\*/", "", src, flags=re.S)
    src = re.sub(r"(?m)(^|[^:])//[^\n]*", r"\1", src)
    src = re.sub(r"(?m)^\s*#(?!\[)[^\n]*", "", src)
    src = re.sub(r"'(?:\\.|[^'\\])*'", "''", src)
    return re.sub(r'"(?:\\.|[^"\\])*"', '""', src)


def fan_in(app, mode="declared", consts=False):
    files = [os.path.relpath(os.path.join(r, f), app) for r, _, fs in os.walk(os.path.join(app, "lib"))
             for f in fs if f.endswith(".php")]
    src = {f: strip(open(os.path.join(app, f), errors="ignore").read()) for f in files}
    cls = collections.defaultdict(list)
    for f in files:
        cls[os.path.basename(f)[:-4]].append(f)
    unique = {c: fs[0] for c, fs in cls.items() if len(fs) == 1}
    own = {f: {m.lower() for m in re.findall(r"function\s+&?(\w+)\s*\(", s)} for f, s in src.items()}
    parent = {}
    for f, s in src.items():
        m = re.search(r"\bclass\s+\w+\s+extends\s+\\?(?:[\w\\]*\\)?(\w+)", s)
        if m and m.group(1) in unique:
            parent[f] = unique[m.group(1)]

    def declaring(f, m):
        for _ in range(10):
            if not f:
                return None
            if m in own.get(f, ()):
                return f
            f = parent.get(f)
        return None

    inc = collections.Counter()
    pattern = r"\$this->(\w+)\??->(\w+)\s*\(" if mode == "props" else r"\$(?:this->)?(\w+)\??->(\w+)\s*\("
    for f, s in src.items():
        def hit(t):
            if t and t != f:
                inc[t] += 1
        typed = {v: unique[t] for t, v in re.findall(r"\\?(?:[\w\\]*\\)?([A-Z]\w*)\s+\$(\w+)", s) if t in unique}
        if mode != "props":
            typed.update({v: unique[t] for v, t in re.findall(r"\$(\w+)\s*=\s*new\s+\\?(?:[\w\\]*\\)?([A-Z]\w*)", s)
                          if t in unique})
        for c in re.findall(r"\bnew\s+\\?(?:[\w\\]*\\)?([A-Z]\w*)\b", s):
            hit(unique.get(c))
        for c, m in re.findall(r"\b([A-Z]\w*)::(\w+)\s*\(", s):
            if c in unique:
                hit(declaring(unique[c], m.lower()) or unique[c])
        if consts:
            for c in re.findall(r"\b([A-Z]\w*)::(?!class\b)[A-Z_][A-Z0-9_]*\b(?!\s*\()", s):
                hit(unique.get(c))
        for m in re.findall(r"\bparent::(\w+)\s*\(", s):
            hit(declaring(parent.get(f), m.lower()))
        for m in re.findall(r"\$this->(\w+)\s*\(", s):
            if m.lower() not in own[f]:
                hit(declaring(parent.get(f), m.lower()))
        for v, m in re.findall(pattern, s):
            if v != "this" and v in typed:
                t = typed[v]
                hit(declaring(t, m.lower()) or (t if mode == "magic" else None))
    return files, inc


if __name__ == "__main__":
    app = sys.argv[1]
    mode = next((a for a in sys.argv[2:] if a in ("props", "declared", "magic")), "declared")
    spec = importlib.util.spec_from_file_location("sig", os.path.join(HERE, "check_sig_maintainability.py"))
    sig = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(sig)
    files, inc = fan_in(app, mode, "--const" in sys.argv)
    for n in ("lib/Db/ObjectEntity.php", "lib/Mcp/Tool/AbstractTool.php",
              "lib/Service/Case/CasePlanTree.php", "lib/Kernel/Contracts/ObjectRef.php"):
        print(n, inc[n])
    loc = {m: len(sig.code_lines(open(os.path.join(app, m), errors="ignore").read(), "php")) for m in files}
    total = sum(loc.values()) or 1
    shares = [sum(loc[m] for m in files if inc[m] > b) / total for b in (10, 20, 50)]
    rating = min(sig.interpolate(v, sig.rating_caps("module_coupling", i)) for i, v in enumerate(shares))
    print("shares", [round(x, 4) for x in shares], "rating", round(rating, 2))
