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
import importlib.util
import os
import sys

HERE = os.path.dirname(os.path.abspath(__file__))


def load_tool():
    spec = importlib.util.spec_from_file_location("sig", os.path.join(HERE, "check_sig_maintainability.py"))
    sig = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(sig)
    return sig


def fan_in(app, mode="declared", consts=False):
    """(files, {file: fan-in}) for PHP under lib/, via the tool's php_call_fan_in."""
    files = [os.path.relpath(os.path.join(r, f), app) for r, _, fs in os.walk(os.path.join(app, "lib"))
             for f in fs if f.endswith(".php")]
    return files, load_tool().php_call_fan_in(app, files, mode, consts)


if __name__ == "__main__":
    app = sys.argv[1]
    mode = next((a for a in sys.argv[2:] if a in ("props", "declared", "magic")), "declared")
    sig = load_tool()
    files, inc = fan_in(app, mode, "--const" in sys.argv)
    for n in ("lib/Db/ObjectEntity.php", "lib/Mcp/Tool/AbstractTool.php",
              "lib/Service/Case/CasePlanTree.php", "lib/Kernel/Contracts/ObjectRef.php"):
        print(n, inc[n])
    loc = {m: len(sig.code_lines(open(os.path.join(app, m), errors="ignore").read(), "php")) for m in files}
    total = sum(loc.values()) or 1
    shares = [sum(loc[m] for m in files if inc[m] > b) / total for b in (10, 20, 50)]
    rating = min(sig.interpolate(v, sig.rating_caps("module_coupling", i)) for i, v in enumerate(shares))
    print("shares", [round(x, 4) for x in shares], "rating", round(rating, 2))
