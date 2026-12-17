"""Run identical HTTP fixtures against two or more committed framework trees."""
import argparse
import gzip
import hashlib
import json
from pathlib import Path
from statistics import median
import subprocess
import tempfile


def output(*args):
    return subprocess.check_output(args, text=True).strip()


def summary(samples):
    center = median(samples)
    return [center, median(abs(x - center) for x in samples)]


def harness_hashes():
    files = [Path("benchmarks") / name for name in (
        "compare.py", "http.php", "median.php", "PayloadController.php",
    )]
    for root in (Path("benchmarks/site"), Path("demos/app")):
        files.extend(path for path in root.rglob("*") if path.is_file())
    return {path.as_posix(): hashlib.sha256(path.read_bytes()).hexdigest() for path in sorted(files)}


def compare(options, work):
    refs = [output("git", "rev-parse", "--verify", ref + "^{commit}") for ref in options.refs]
    for ref in refs:
        target = work / ref
        target.mkdir()
        archive = subprocess.check_output(["git", "archive", ref, "src"])
        subprocess.run(["tar", "-xf", "-", "-C", target], input=archive, check=True)

    packages = json.loads(Path("vendor/composer/installed.json").read_text())["packages"]
    report = {
        "harness": harness_hashes(),
        "packages": {p["name"]: p["version"] for p in packages},
        "autoload": hashlib.sha256(Path("vendor/composer/autoload_static.php").read_bytes()).hexdigest(),
        "revisions": refs, "units": "ns", "runs": [],
    }
    php = ["php", "-d", "zend.assertions=-1", "-d", "opcache.enable_cli=1",
           "-d", "opcache.jit=disable", "benchmarks/http.php"]
    for case in options.cases:
        fingerprint = None
        series = {ref: {key: [] for key in ("boot", "cold", "handler", "sapi")} for ref in refs}
        for mode in ("handler", "sapi"):
            for i in range(options.runs):
                offset = i % len(refs)
                for ref in refs[offset:] + refs[:offset]:
                    data = json.loads(output(*php, case, str(options.requests), mode, work / ref / "src"))
                    runtime = data.pop("runtime")
                    if report.setdefault("runtime", runtime) != runtime:
                        raise ValueError("Runtime configuration changed")
                    fingerprint = fingerprint or data["response"]
                    if fingerprint != data["response"]:
                        raise ValueError(f"Different response for {case} at {ref}")
                    report["runs"].append(dict(case=case, mode=mode, revision=ref, **data))
                    for key in ("boot", "cold"):
                        series[ref][key].append(data[key])
                    series[ref][mode].append(median(data["samples"]))
        for ref, values in series.items():
            stats = {key: summary(v) for key, v in values.items()}
            report.setdefault("median_mad", {}).setdefault(case, {})[ref] = stats
            print(case, ref[:8], *(f"{k}={m/1000:.2f}±{d/1000:.2f}" for k, (m, d) in stats.items()), flush=True)
    if report["harness"] != harness_hashes():
        raise ValueError("Benchmark scripts or fixtures changed during the comparison")
    with gzip.open(options.output, "wt") as stream:
        json.dump(report, stream, separators=(",", ":"))


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("refs", nargs="+")
    parser.add_argument("--runs", type=int, default=7)
    parser.add_argument("--requests", type=int, default=501)
    parser.add_argument("--output", default="http.json.gz")
    parser.add_argument("--cases", nargs="+", default="text json html head missing files mixed owned explicit form links".split())
    with tempfile.TemporaryDirectory() as directory:
        compare(parser.parse_args(), Path(directory))
